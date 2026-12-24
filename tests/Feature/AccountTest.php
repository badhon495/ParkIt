<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private array $form = [
        'name' => 'Nadia', 'phone' => '01711000000', 'email' => 'nadia@example.test',
        'password' => 'long-enough', 'password_confirmation' => 'long-enough', 'type' => 'user',
    ];

    public function test_sign_up_then_sign_in(): void
    {
        $this->post('/signup', $this->form)->assertRedirect('/signin');
        $this->post('/signin', ['login' => '01711000000', 'password' => 'long-enough'])->assertRedirect('/find-parking');
        $this->get('/profile')->assertOk()->assertSee('nadia@example.test');
    }

    public function test_nobody_can_sign_up_as_admin(): void
    {
        $this->post('/signup', ['type' => 'admin'] + $this->form)->assertSessionHasErrors('type');
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_old_built_in_admin_password_is_gone(): void
    {
        $this->post('/signin', ['login' => 'admin', 'password' => 'admin123'])->assertSessionHasErrors('login');
    }

    public function test_registering_the_old_admin_email_gives_no_admin_rights(): void
    {
        $this->post('/signup', ['email' => 'admin@gmail.com'] + $this->form);
        $this->post('/signin', ['login' => 'admin@gmail.com', 'password' => 'long-enough']);
        DB::table('users')->update(['email_verified_at' => now()]);
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_seeder_creates_an_admin_who_can_sign_in(): void
    {
        config(['parkit.admin' => ['email' => 'boss@example.test', 'password' => 'a-real-secret']]);
        $this->seed();
        $this->post('/signin', ['login' => 'boss@example.test', 'password' => 'a-real-secret'])->assertRedirect('/admin/bookings');
        $this->get('/admin/bookings')->assertOk();
    }

    public function test_sign_in_attempts_are_limited(): void
    {
        foreach (range(1, 5) as $try) {
            $this->post('/signin', ['login' => 'x', 'password' => 'wrong']);
        }
        $this->post('/signin', ['login' => 'x', 'password' => 'wrong'])->assertSessionHasErrors(['login' => 'Too many attempts. Wait a minute, then try again.']);
    }

    public function test_private_pages_need_the_right_account(): void
    {
        foreach (['/profile', '/previous-parking', '/owner/dashboard', '/your-parking', '/register-parking', '/admin/users'] as $page) {
            $this->get($page)->assertRedirect('/signin');
        }
        $this->signedInAs($this->makeUser('user'));
        $this->get('/admin/users')->assertForbidden();
        $this->get('/register-parking')->assertForbidden();
    }

    public function test_deleted_account_and_changed_role_take_effect_at_once(): void
    {
        $admin = $this->makeUser('admin');
        $this->signedInAs($admin)->get('/admin/users')->assertOk();
        DB::table('users')->where('id', $admin)->update(['type' => 'user']);
        $this->get('/admin/users')->assertForbidden();
        DB::table('users')->where('id', $admin)->delete();
        $this->get('/profile')->assertRedirect('/signin');
    }

    public function test_reset_link_changes_the_password_and_unknown_emails_look_the_same(): void
    {
        Notification::fake();
        $id = $this->makeUser('user', ['email' => 'r@example.test']);
        $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHas('success');
        $this->post('/forgot-password', ['email' => 'r@example.test'])->assertSessionHas('success');
        $this->post('/signin', ['login' => 'r@example.test', 'password' => 'password'])->assertRedirect('/find-parking');

        Notification::assertSentTo(User::find($id), ResetPassword::class, function ($notification) {
            $new = ['password' => 'brand-new-one', 'password_confirmation' => 'brand-new-one', 'email' => 'r@example.test'];
            $this->post('/reset-password', ['token' => 'wrong'] + $new)->assertSessionHasErrors('email');
            $this->post('/reset-password', ['token' => $notification->token] + $new)->assertRedirect('/signin');

            return true;
        });
        $this->post('/signin', ['login' => 'r@example.test', 'password' => 'brand-new-one'])->assertRedirect('/find-parking');
    }

    public function test_profile_rejects_an_email_someone_else_uses(): void
    {
        $this->makeUser('user', ['email' => 'taken@example.test']);
        $this->signedInAs($this->makeUser())
            ->post('/profile/edit', ['name' => 'A', 'phone' => '01900000000', 'email' => 'taken@example.test'])
            ->assertSessionHasErrors('email');
    }
}
