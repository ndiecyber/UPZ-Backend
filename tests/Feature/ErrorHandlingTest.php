<?php

namespace Tests\Feature;

use App\Models\Muzakki;
use App\Models\User;
use App\Models\ZakatAgreementRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_api_request_without_json_header_returns_indonesian_401_json(): void
    {
        $response = $this->get('/api/dashboard/stats');

        $response->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);

        $this->assertStringNotContainsString('Unauthenticated', (string) $response->json('message'));
    }

    public function test_missing_model_returns_indonesian_404_without_leaking_model_class(): void
    {
        $admin = User::create([
            'name'     => 'Admin UPZ',
            'email'    => 'admin-404@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'administrator',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/berita/999999');

        $response->assertStatus(404);
        $message = (string) $response->json('message');
        $this->assertStringNotContainsString('App\\Models', $message);
        $this->assertStringNotContainsString('No query results', $message);
    }

    public function test_public_berita_detail_with_nonexistent_slug_returns_404_not_500(): void
    {
        $response = $this->getJson('/api/public/berita/slug-yang-tidak-ada-sama-sekali');

        $response->assertStatus(404)
            ->assertJsonStructure(['message']);
    }

    public function test_validation_error_returns_indonesian_messages(): void
    {
        $response = $this->postJson('/api/donasi', [
            'nominal' => 100,
        ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);

        $json = json_encode($response->json('errors'));
        $this->assertStringNotContainsString('field is required', (string) $json);
    }

    public function test_create_muzakki_account_rejects_duplicate_synthetic_email_and_reports_whatsapp_failure(): void
    {
        Http::fake([
            '*' => Http::response(['success' => false, 'message' => 'WA disconnected'], 503),
        ]);

        $admin = User::create([
            'name'     => 'Admin WA',
            'email'    => 'admin-wa@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'administrator',
        ]);

        Sanctum::actingAs($admin);

        // Pertama: buat akun tanpa email (pakai synthetic email noHp@muzakki.unsil) saat WA gagal
        $first = $this->postJson('/api/muzakki/create-account', [
            'nama'     => 'Muzakki Tanpa Email',
            'nip'      => '199101012020011001',
            'noHp'     => '081234567891',
            'password' => 'Rahasia123',
        ]);

        $first->assertStatus(201)
            ->assertJsonPath('whatsapp_sent', false)
            ->assertJsonPath('user.role', 'muzakki');

        $this->assertStringContainsString('WhatsApp', (string) $first->json('message'));

        // Kedua: coba buat ulang dengan nomor HP sama -> harus 422 (bukan 500 duplicate entry)
        $duplicate = $this->postJson('/api/muzakki/create-account', [
            'nama'     => 'Muzakki Duplikat',
            'nip'      => '199101012020011002',
            'noHp'     => '081234567891',
            'password' => 'Rahasia123',
        ]);

        $duplicate->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_operator_can_manage_own_profile_but_cannot_access_user_management(): void
    {
        $operator = User::create([
            'name'     => 'Operator Pertama',
            'email'    => 'op-profile@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'operator',
        ]);

        Sanctum::actingAs($operator);

        $this->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('email', 'op-profile@unsil.ac.id');

        $this->putJson('/api/auth/profile', [
            'name'  => 'Operator Diperbarui',
            'email' => 'op-profile@unsil.ac.id',
        ])->assertStatus(200)
            ->assertJsonPath('user.name', 'Operator Diperbarui');

        $this->getJson('/api/users')->assertStatus(403);
    }

    public function test_approve_zakat_request_updates_muzakki_atomically_and_rejects_reprocessing(): void
    {
        $admin = User::create([
            'name'     => 'Admin Approval',
            'email'    => 'admin-approve@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'administrator',
        ]);

        $muzakki = Muzakki::create([
            'nama'         => 'Muzakki Aktif',
            'no_hp'        => '081900001111',
            'tipe_muzakki' => 'terdaftar',
        ]);

        $req = ZakatAgreementRequest::create([
            'muzakki_id'         => $muzakki->id,
            'nama_muzakki'       => $muzakki->nama,
            'no_hp'              => $muzakki->no_hp,
            'perubahan_diajukan' => [
                ['jenis' => 'Zakat Penghasilan', 'frekuensi' => 'bulanan', 'nominal' => 250000],
            ],
            'kesepakatan_lama'   => [],
            'status'             => 'pending',
        ]);

        Sanctum::actingAs($admin);

        // Approval pertama berhasil dan memperbarui kesepakatan muzakki
        $this->patchJson("/api/zakat-requests/{$req->id}/approve", [
            'catatan_admin' => 'Disetujui admin',
        ])->assertStatus(200);

        $this->assertDatabaseHas('muzakki', [
            'id'      => $muzakki->id,
            'nominal' => 250000,
        ]);

        // Approval kedua terhadap permohonan yang sudah diproses harus 404 tanpa bocor nama class model
        $second = $this->patchJson("/api/zakat-requests/{$req->id}/approve", [
            'catatan_admin' => 'Coba ulang',
        ]);

        $second->assertStatus(404);
        $this->assertStringNotContainsString('App\\Models', (string) $second->json('message'));
    }

    public function test_public_register_without_email_succeeds_and_reports_failed_credential_delivery(): void
    {
        Http::fake([
            '*' => Http::response(['success' => false], 503),
        ]);

        $response = $this->postJson('/api/public/muzakki/register', [
            'nama'     => 'Muzakki Umum Tanpa Email',
            'nik'      => '3278011204850099',
            'no_hp'    => '081277778888',
            'kategori' => 'Muzakki Umum',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('account_created', true)
            ->assertJsonPath('whatsapp_sent', false)
            ->assertJsonPath('email_sent', false);

        $this->assertStringContainsString('WhatsApp', (string) $response->json('message'));
    }
}
