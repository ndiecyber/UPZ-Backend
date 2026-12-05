<?php

namespace Tests\Feature;

use App\Models\Muzakki;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MuzakkiPrivacyAndRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_muzakki_list_omits_sensitive_pii_fields(): void
    {
        Muzakki::create([
            'nama'           => 'Dr. Ahmad',
            'nik'            => '3278010101800001',
            'nip'            => '198001012008011001',
            'email'          => 'ahmad@unsil.ac.id',
            'no_hp'          => '081234567890',
            'alamat_lengkap' => 'Jl. Rahasia No. 9',
            'tanggal_lahir'  => '1980-01-01',
            'kategori'       => 'Dosen & Staf UNSIL',
            'unit_kerja'     => 'Fakultas Teknik',
            'nominal'        => 750000,
            'tipe_muzakki'   => 'terdaftar',
        ]);

        $response = $this->getJson('/api/public/muzakki');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nama', 'Dr. Ahmad')
            ->assertJsonMissingPath('data.0.nik')
            ->assertJsonMissingPath('data.0.nip')
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.no_hp')
            ->assertJsonMissingPath('data.0.alamat_lengkap')
            ->assertJsonMissingPath('data.0.tanggal_lahir')
            ->assertJsonMissingPath('data.0.nominal');
    }

    public function test_public_muzakki_lookup_returns_only_exact_match_without_contact_pii(): void
    {
        Muzakki::create([
            'nama'              => 'Ibu Siti',
            'nip'               => '198505052010012005',
            'email'             => 'siti@unsil.ac.id',
            'no_hp'             => '081355556666',
            'kategori'          => 'Dosen & Staf UNSIL',
            'unit_kerja'        => 'FKIP',
            'jenis_zakat'       => 'Zakat Penghasilan',
            'frekuensi'         => 'bulanan',
            'nominal'           => 400000,
            'kesepakatan_zakat' => [
                ['komponen' => 'Gaji Pokok', 'nominal' => 16000000, 'zakat' => 400000],
            ],
            'tipe_muzakki'      => 'terdaftar',
        ]);

        $this->postJson('/api/public/muzakki/lookup', [
            'mode'       => 'nip',
            'identifier' => '198505052010012005',
        ])->assertStatus(200)
            ->assertJsonPath('data.nama', 'Ibu Siti')
            ->assertJsonPath('data.nominal', 400000)
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.no_hp')
            ->assertJsonMissingPath('data.nip');

        $this->postJson('/api/public/muzakki/lookup', [
            'mode'       => 'nip',
            'identifier' => '999999999999',
        ])->assertStatus(404);
    }

    public function test_public_register_rejects_duplicate_and_prevents_overwrite(): void
    {
        Http::fake();

        Muzakki::create([
            'nama'         => 'Budi Santoso',
            'nik'          => '3278020202900002',
            'email'        => 'budi@example.com',
            'no_hp'        => '081211110000',
            'kategori'     => 'Muzakki Umum',
            'nominal'      => 250000,
            'tipe_muzakki' => 'terdaftar',
        ]);

        // Nama sama dengan NIK berbeda tetap ditolak / atau NIK duplikat ditolak tanpa menimpa record lama
        $this->postJson('/api/public/muzakki/register', [
            'nama'         => 'Budi Palsu',
            'nik'          => '3278020202900002',
            'email'        => 'lain@example.com',
            'no_hp'        => '081299990000',
            'nominal'      => 1000000,
        ])->assertStatus(422);

        $original = Muzakki::where('nik', '3278020202900002')->firstOrFail();
        $this->assertSame('Budi Santoso', $original->nama);
        $this->assertSame(250000, (int) $original->nominal);
    }

    public function test_zakat_agreement_request_requires_verification_and_approves_component_format(): void
    {
        $muzakki = Muzakki::create([
            'nama'              => 'Prof. Rahmat',
            'nip'               => '197501012000031001',
            'no_hp'             => '081233334444',
            'kategori'          => 'Dosen & Staf UNSIL',
            'nominal'           => 300000,
            'kesepakatan_zakat' => [
                ['komponen' => 'Gaji Pokok', 'nominal' => 12000000, 'zakat' => 300000],
            ],
            'tipe_muzakki'      => 'terdaftar',
        ]);

        // Tanpa verification_identifier ditolak 403
        $this->postJson('/api/public/zakat-request', [
            'muzakki_id' => $muzakki->id,
            'perubahan_diajukan' => [
                ['key' => 'item-0', 'jenis' => 'Gaji Pokok', 'frekuensi' => 'bulanan', 'nominal' => 450000],
            ],
        ])->assertStatus(403);

        // Dengan verification_identifier valid diterima 201
        $createRes = $this->postJson('/api/public/zakat-request', [
            'muzakki_id'              => $muzakki->id,
            'verification_identifier' => '197501012000031001',
            'alasan'                  => 'Kenaikan tunjangan',
            'perubahan_diajukan'      => [
                ['key' => 'item-0', 'jenis' => 'Zakat Penghasilan', 'frekuensi' => 'bulanan', 'nominal' => 450000],
            ],
        ])->assertStatus(201);

        $requestId = $createRes->json('request_id');

        $operator = User::create([
            'name'     => 'Operator',
            'email'    => 'op2@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'operator',
        ]);
        Sanctum::actingAs($operator);

        $this->patchJson("/api/zakat-requests/{$requestId}/approve")
            ->assertStatus(200);

        $this->assertSame(450000, (int) $muzakki->fresh()->nominal);
    }

    public function test_muzakki_dashboard_sums_only_verified_masuk_transactions(): void
    {
        $user = User::create([
            'name'     => 'Siti Muzakki',
            'email'    => 'siti.portal@unsil.ac.id',
            'nip'      => '199102022021012001',
            'password' => Hash::make('secret123'),
            'role'     => 'muzakki',
        ]);

        $muzakki = Muzakki::create([
            'nama'         => 'Siti Muzakki',
            'email'        => 'siti.portal@unsil.ac.id',
            'nip'          => '199102022021012001',
            'no_hp'        => '081344445555',
            'nominal'      => 500000,
            'tipe_muzakki' => 'terdaftar',
        ]);

        $tahun = (int) date('Y');

        Transaksi::create([
            'kode'       => 'ZKT-VER1',
            'jenis'      => 'masuk',
            'kategori'   => 'Zakat Penghasilan',
            'deskripsi'  => 'Pembayaran zakat bulan Maret',
            'nominal'    => 500000,
            'metode'     => 'Potong Gaji',
            'status'     => 'terverifikasi',
            'tahun'      => $tahun,
            'bulan'      => 3,
            'muzakki_id' => $muzakki->id,
        ]);

        Transaksi::create([
            'kode'       => 'DON-PEND1',
            'jenis'      => 'masuk',
            'kategori'   => 'Zakat Maal',
            'deskripsi'  => 'Pembayaran menunggu verifikasi',
            'nominal'    => 900000,
            'metode'     => 'Transfer Bank',
            'status'     => 'menunggu_verifikasi',
            'tahun'      => $tahun,
            'bulan'      => 4,
            'muzakki_id' => $muzakki->id,
        ]);

        Transaksi::create([
            'kode'       => 'DIS-OUT1',
            'jenis'      => 'keluar',
            'kategori'   => 'Fakir Miskin',
            'deskripsi'  => 'Penyaluran bantuan mustahik',
            'nominal'    => 400000,
            'metode'     => 'Transfer Bank',
            'status'     => 'terverifikasi',
            'tahun'      => $tahun,
            'bulan'      => 4,
            'muzakki_id' => $muzakki->id,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/muzakki/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.stats.total_zakat_tahun_ini', 500000)
            ->assertJsonPath('data.stats.jumlah_pembayaran', 1);
    }

    public function test_dosen_staf_can_register_without_nik_and_update_nik_via_profile(): void
    {
        Http::fake();

        // 1. Daftar Dosen/Staf tanpa NIK (nullable karena sudah ada NIP)
        $registerRes = $this->postJson('/api/public/muzakki/register', [
            'nama'              => 'Dr. Hendra Wijaya',
            'nip'               => '198204102009121002',
            'nik'               => null,
            'kategori'          => 'Dosen & Staf UNSIL',
            'unit_kerja'        => 'Fakultas Teknik · Informatika',
            'pekerjaan'         => 'Dosen',
            'jenis_kelamin'     => 'Laki-laki',
            'alamat_lengkap'    => 'Jl. Siliwangi No. 24, Tasikmalaya',
            'email'             => 'hendra@unsil.ac.id',
            'no_hp'             => '081277778888',
            'jenis_zakat'       => 'Zakat Penghasilan',
            'frekuensi'         => 'bulanan',
            'nominal'           => 250000,
            'metode_pembayaran' => 'Potong Gaji',
        ]);

        $registerRes->assertStatus(201)
            ->assertJsonPath('data.nip', '198204102009121002')
            ->assertJsonPath('data.nik', null);

        $muzakki = Muzakki::where('nip', '198204102009121002')->firstOrFail();
        $this->assertNull($muzakki->nik);

        $user = User::where('nip', '198204102009121002')->firstOrFail();
        Sanctum::actingAs($user);

        // 2. Tolak NIK yang bukan 16 digit saat edit profil
        $this->putJson('/api/muzakki/profile', [
            'name'  => 'Dr. Hendra Wijaya',
            'email' => 'hendra@unsil.ac.id',
            'no_hp' => '081277778888',
            'nik'   => '12345',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);

        // 3. Lengkapi NIK 16 digit via edit profil -> sukses tersimpan
        $this->putJson('/api/muzakki/profile', [
            'name'  => 'Dr. Hendra Wijaya',
            'email' => 'hendra@unsil.ac.id',
            'no_hp' => '081277778888',
            'nik'   => '3278041004820001',
        ])->assertStatus(200)
            ->assertJsonPath('muzakki.nik', '3278041004820001');

        $this->assertSame('3278041004820001', $muzakki->fresh()->nik);

        // 4. Edit profil tanpa mengirim field nik tetap mempertahankan NIK tersimpan
        $this->putJson('/api/muzakki/profile', [
            'name'  => 'Dr. Hendra Wijaya, M.T.',
            'email' => 'hendra@unsil.ac.id',
            'no_hp' => '081277778888',
        ])->assertStatus(200)
            ->assertJsonPath('muzakki.nik', '3278041004820001');

        // 5. Tolak duplikat NIK milik muzakki lain
        Muzakki::create([
            'nama'         => 'Muzakki Lain',
            'nik'          => '3278999999990009',
            'email'        => 'lain.nik@unsil.ac.id',
            'no_hp'        => '081200009999',
            'kategori'     => 'Muzakki Umum',
            'tipe_muzakki' => 'terdaftar',
        ]);

        $this->putJson('/api/muzakki/profile', [
            'name'  => 'Dr. Hendra Wijaya, M.T.',
            'email' => 'hendra@unsil.ac.id',
            'no_hp' => '081277778888',
            'nik'   => '3278999999990009',
        ])->assertStatus(422)
            ->assertJsonPath('errors.nik.0', 'NIK 3278999999990009 sudah terdaftar pada muzakki lain.');
    }
}
