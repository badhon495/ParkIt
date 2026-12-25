<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_run_only_our_own_scripts_and_cannot_be_framed(): void
    {
        config(['app.debug' => false]);
        foreach (['/', '/signin', '/no-such-page'] as $page) {
            $policy = $this->get($page)->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("default-src 'self'", $policy);
            $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        }
    }

    public function test_one_visitor_cannot_try_a_password_on_many_accounts(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->post('/signin', ['login' => "someone{$i}@example.test", 'password' => 'password1']);
        }
        $this->post('/signin', ['login' => 'another@example.test', 'password' => 'password1'])
            ->assertSessionHasErrors(['login' => 'Too many attempts. Wait a minute, then try again.']);
    }

    /** A new admin or owner page must not be left open by mistake. */
    public function test_every_private_page_asks_for_the_right_account(): void
    {
        $driver = $this->makeUser();
        foreach (Route::getRoutes() as $route) {
            if (! array_filter($route->gatherMiddleware(), fn ($name) => is_string($name) && str_starts_with($name, 'account'))) {
                $this->assertDoesNotMatchRegularExpression('#^(admin|owner|profile|your-|edit-|cancel|release|storage)#', $route->uri());

                continue;
            }
            $address = preg_replace(['/\{document\}/', '/\{\w+\}/'], ['nid_photo', '1'], $route->uri());
            $this->flushSession();
            $this->call($route->methods()[0], $address)->assertRedirect('/signin');
            if (str_starts_with($route->uri(), 'admin') || str_starts_with($route->uri(), 'owner')) {
                $this->signedInAs($driver)->call($route->methods()[0], $address)->assertForbidden();
            }
        }
    }
}
