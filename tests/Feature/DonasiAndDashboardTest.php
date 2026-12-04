<?php

namespace Tests\Feature;

use App\Models\ProgramPenyaluran;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DonasiAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_public_donation_does_not_inflate_dashboard_until_verified(): void
    {
        $tahun = (int) date('Y');

        $program = ProgramPenyaluran::create([
            'kode'           => 'PRG-TEST01',
            'nama'           => 'Beasiswa Yatim',
            'deskripsi'      => 'Program bantuan pendidikan',
            'target_nominal' => 10000000,
            'status'         => 'aktif',
            'tahun'          => $tahun,
        ]);

        Transaksi::create([
            'kode'       => 'ZKT-BASE01',
            'jenis'      => 'masuk',
            'kategori'   => 'Zakat Maal',
            'deskripsi'  => 'Penerimaan dasar program beasiswa',
            'nominal'    => 1000000,
            'metode'     => 'Transfer Bank',
            'status'     => 'terverifikasi',
            'tahun'      => $tahun,
            'bulan'      => 1,
            'program_id' => $program->id,
        ]);

        // Publik mengirim donasi baru
        $donasiRes = $this->postJson('/api/donasi', [
            'kategori'     => 'Infaq',
            'nominal'      => 2500000,
            'metode'       => 'transfer-bank',
            'program_id'   => $program->id,
            'nama_donatur' => 'Dermawan',
        ]);

        $donasiRes->assertStatus(201)
            ->assertJsonPath('status', 'menunggu_verifikasi');

        $donasiKode = $donasiRes->json('kode');
        $donasiTrx = Transaksi::where('kode', $donasiKode)->firstOrFail();

        $operator = User::create([
            'name'     => 'Operator',
            'email'    => 'op.donasi@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'operator',
        ]);
        Sanctum::actingAs($operator);

        // Sebelum verifikasi: dashboard, laporan publik, dan progress program tetap 1.000.000
        $this->getJson("/api/dashboard/stats?tahun={$tahun}")
            ->assertStatus(200)
            ->assertJsonPath('totalDanaTerkumpul', 1000000);

        $this->getJson("/api/public/laporan?tahun={$tahun}")
            ->assertStatus(200)
            ->assertJsonPath('total_masuk', 1000000);

        $this->getJson("/api/public/program/{$program->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.nominal_terkumpul', 1000000);

        // Verifikasi oleh operator -> saldo resmi bertambah menjadi 3.500.000
        $this->patchJson("/api/donasi/{$donasiTrx->id}/verify")
            ->assertStatus(200);

        $this->getJson("/api/dashboard/stats?tahun={$tahun}")
            ->assertStatus(200)
            ->assertJsonPath('totalDanaTerkumpul', 3500000);

        $this->getJson("/api/public/laporan?tahun={$tahun}")
            ->assertStatus(200)
            ->assertJsonPath('total_masuk', 3500000);

        $this->getJson("/api/public/program/{$program->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.nominal_terkumpul', 3500000);
    }

    public function test_program_controller_uses_pending_status_matching_database_enum(): void
    {
        $operator = User::create([
            'name'     => 'Operator',
            'email'    => 'op.prog@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'operator',
        ]);
        Sanctum::actingAs($operator);

        $res = $this->postJson('/api/program', [
            'nama'           => 'Program Persiapan Ramadan',
            'target_nominal' => 5000000,
            'status'         => 'pending',
            'tahun'          => (int) date('Y'),
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('status', 'pending');
    }

    public function test_pengaturan_sistem_requires_administrator_role(): void
    {
        // Publik dapat membaca pengaturan sistem beserta default
        $this->getJson('/api/public/pengaturan/sistem')
            ->assertStatus(200)
            ->assertJsonPath('data.zakat.nisabZakatMaalGram', 85);

        $operator = User::create([
            'name'     => 'Operator',
            'email'    => 'op.cfg@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'operator',
        ]);
        Sanctum::actingAs($operator);

        $this->postJson('/api/pengaturan/sistem', [
            'value' => ['zakat' => ['hargaEmasPerGram' => 1500000]],
        ])->assertStatus(403);

        $admin = User::create([
            'name'     => 'Administrator',
            'email'    => 'adm.cfg@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'administrator',
        ]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/pengaturan/sistem', [
            'value' => ['zakat' => ['hargaEmasPerGram' => 1500000]],
        ])->assertStatus(200)
            ->assertJsonPath('data.zakat.hargaEmasPerGram', 1500000);

        $this->postJson('/api/pengaturan/invalid_key', [
            'value' => ['foo' => 'bar'],
        ])->assertStatus(422);
    }

    public function test_berita_store_sanitizes_xss_payloads(): void
    {
        $operator = User::create([
            'name'     => 'Operator',
            'email'    => 'op.news@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'operator',
        ]);
        Sanctum::actingAs($operator);

        $res = $this->postJson('/api/berita', [
            'judul'    => 'Kegiatan Penyaluran Zakat',
            'kategori' => 'Kegiatan',
            'status'   => 'published',
            'konten'   => '<p>Berita resmi</p><script>alert("xss")</script><img src="javascript:alert(1)" onerror="alert(2)">',
        ]);

        $res->assertStatus(201);
        $konten = (string) $res->json('data.konten');
        $this->assertStringContainsString('Berita resmi', $konten);
        $this->assertStringNotContainsString('<script', $konten);
        $this->assertStringNotContainsString('onerror', $konten);
        $this->assertStringNotContainsString('javascript:', $konten);
    }
}
