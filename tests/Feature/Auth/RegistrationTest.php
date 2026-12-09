<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_register_as_inactive_siswa_pending_verification(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'username' => 'testuser',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('login', absolute: false));

        $user = User::where('username', 'testuser')->firstOrFail();
        $this->assertSame('inactive', $user->status);
        $this->assertTrue($user->hasRole('siswa'));
        $this->assertFalse($user->hasAnyRole(['guru', 'proktor', 'kurikulum', 'super_admin']));
    }

    public function test_public_registration_rejects_elevated_roles(): void
    {
        foreach (['guru', 'proktor', 'kurikulum', 'super_admin'] as $elevatedRole) {
            $response = $this->post('/register', [
                'name' => 'Attacker ' . $elevatedRole,
                'username' => 'user_' . $elevatedRole,
                'email' => $elevatedRole . '@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => $elevatedRole,
            ]);

            $response->assertSessionHasErrors('role');
            $this->assertGuest();
            $this->assertDatabaseMissing('users', ['username' => 'user_' . $elevatedRole]);
        }
    }
}
