<?php

namespace Tests\Feature;

use App\Models\Muzakki;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthAndRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_create_muzakki_account(): void
    {
        $response = $this->postJson('/api/muzakki/create-account', [
            'nama'     => 'Tester',
            'nip'      => '199001012020011001',
            'noHp'     => '081234567890',
            'password' => 'secret123',
            'role'     => 'administrator',
        ]);

        $response->assertStatus(401);
    }

    public function test_muzakki_cannot_access_staff_or_admin_endpoints_or_create_accounts(): void
    {
        $muzakkiUser = User::create([
            'name'     => 'Muzakki User',
            'email'    => 'muzakki@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'muzakki',
        ]);

        Sanctum::actingAs($muzakkiUser);

        $this->postJson('/api/muzakki/create-account', [
            'nama'     => 'Elevated',
            'nip'      => '199001012020011002',
            'noHp'     => '081299998888',
            'password' => 'secret123',
        ])->assertStatus(403);

        $this->getJson('/api/muzakki')->assertStatus(403);
        $this->getJson('/api/dashboard/stats')->assertStatus(403);
        $this->getJson('/api/users')->assertStatus(403);
        $this->getJson('/api/jurnal')->assertStatus(403);
        $this->getJson('/api/laporan/ringkasan')->assertStatus(403);
    }

    public function test_operator_create_account_locks_role_to_muzakki_and_hides_temp_password(): void
    {
        Http::fake();

        $operator = User::create([
            'name'     => 'Operator UPZ',
            'email'    => 'operator@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'operator',
        ]);

        Sanctum::actingAs($operator);

        $response = $this->postJson('/api/muzakki/create-account', [
            'nama'     => 'Dosen Baru',
            'nip'      => '198805102019031001',
            'email'    => 'dosen@unsil.ac.id',
            'noHp'     => '081311112222',
            'password' => 'Passw0rd!',
            'role'     => 'administrator', // percobaan privilege escalation
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('user.role', 'muzakki');

        $created = User::where('email', 'dosen@unsil.ac.id')->firstOrFail();
        $this->assertSame('muzakki', $created->role);
        $this->assertNull($created->temp_password);
        $this->assertArrayNotHasKey('temp_password', $created->toArray());

        // Operator tetap boleh akses dashboard, tapi tidak boleh ke menu khusus administrator
        $this->getJson('/api/dashboard/stats')->assertStatus(200);
        $this->getJson('/api/users')->assertStatus(403);
        $this->getJson('/api/jurnal')->assertStatus(403);
        $this->getJson('/api/laporan/ringkasan')->assertStatus(403);
    }

    public function test_administrator_deleting_muzakki_does_not_delete_admin_user_with_same_email(): void
    {
        $admin = User::create([
            'name'     => 'Super Admin',
            'email'    => 'shared@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => 'administrator',
        ]);

        $muzakki = Muzakki::create([
            'nama'         => 'Profil Muzakki Admin',
            'email'        => 'shared@unsil.ac.id',
            'no_hp'        => '081300001111',
            'tipe_muzakki' => 'terdaftar',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/users')->assertStatus(200);
        $this->deleteJson("/api/muzakki/{$muzakki->id}")->assertStatus(200);

        $this->assertDatabaseMissing('muzakki', ['id' => $muzakki->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'administrator']);
    }

    public function test_storage_route_blocks_path_traversal(): void
    {
        $this->get('/api/storage/berita/../../.env')->assertStatus(404);
        $this->get('/storage/berita/../../.env')->assertStatus(404);
    }
}
