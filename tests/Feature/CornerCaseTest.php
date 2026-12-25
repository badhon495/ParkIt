<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CornerCaseTest extends TestCase
{
    use RefreshDatabase;

    private function bookingRow(int $garage, int $user, array $columns = []): int
    {
        return DB::table('bookings')->insertGetId([
            'garage_id' => $garage, 'user_id' => $user, 'booked_slots' => '[8,9]', 'total_cost' => 200, 'trxn' => '',
            'booking_date' => today()->addDay()->toDateString(), 'created_at' => now(), 'vehicle_type' => 'Car', ...$columns,
        ], 'booking_id');
    }

    public function test_lists_sent_where_text_is_expected_do_not_crash(): void
    {
        $this->post('/signin', ['login' => ['x'], 'password' => 'y'])->assertRedirect();
        $this->followingRedirects()->from('/signup')->post('/signup', ['name' => ['x']])->assertOk();
        $this->get('/reset-password/token?email[]=x')->assertOk();
        $this->post('/payment/ipn', ['val_id' => ['x']])->assertOk();
        $this->post('/payment/1/return', ['val_id' => ['x']])->assertStatus(303);
    }

    public function test_bad_searches_never_redirect_in_a_loop(): void
    {
        $this->signedInAs($this->makeUser('admin'));
        foreach (['/admin/bookings?search_id=abc', '/admin/users?search_id[]=1', '/admin/parking?search_field=garage_id&search_value=abc', '/admin/parking?search_field=password&search_value=x'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_page_numbers_past_the_end(): void
    {
        $owner = $this->makeUser('owner');
        $this->makeGarage($owner);
        $this->get('/find-parking?page=99')->assertOk()->assertDontSee('No garages match');
        $this->get('/find-parking?page=9223372036854775807')->assertOk();
        $this->signedInAs($owner)->get('/your-parking?page=99')->assertOk()->assertDontSee('You have not listed a garage yet');
    }

    public function test_email_case_and_phone_format_do_not_matter(): void
    {
        $form = ['name' => 'N', 'phone' => '+880 1711-223344', 'email' => 'Nadia@Example.Test', 'password' => 'long-enough', 'password_confirmation' => 'long-enough', 'type' => 'user'];
        $this->post('/signup', $form)->assertRedirect('/signin');
        $this->post('/signup', ['email' => 'other@example.test', 'phone' => '01711223344'] + $form)->assertSessionHasErrors('phone');
        $this->post('/signup', ['email' => 'NADIA@example.test', 'phone' => '01999999999'] + $form)->assertSessionHasErrors('email');
        $this->post('/signup', ['email' => 'x@example.test', 'phone' => 'not a phone'] + $form)->assertSessionHasErrors('phone');
        foreach (['nadia@example.test', '01711223344', '8801711223344'] as $login) {
            $this->flushSession();
            $this->post('/signin', ['login' => $login, 'password' => 'long-enough'])->assertRedirect('/find-parking');
        }
    }

    public function test_new_password_signs_out_other_devices_but_not_this_one(): void
    {
        $id = $this->makeUser('user', ['email' => 'a@example.test', 'phone' => '01711111111']);
        $this->post('/signin', ['login' => 'a@example.test', 'password' => 'password']);
        $elsewhere = session()->all();
        $this->post('/profile/edit', ['name' => 'A', 'phone' => '01711111111', 'email' => 'a@example.test',
            'current_password' => 'password', 'new_password' => 'brand-new-one', 'new_password_confirmation' => 'brand-new-one'])->assertSessionHasNoErrors();
        $this->get('/profile')->assertOk();
        $this->flushSession();
        $this->withSession($elsewhere)->get('/profile')->assertRedirect('/signin');
        $this->assertNotNull(DB::table('users')->find($id));
    }

    public function test_hours_that_are_over_cannot_be_paid_for(): void
    {
        config(['services.sslcommerz' => ['store_id' => 'shop', 'store_password' => 'secret', 'sandbox' => true]]);
        Http::fake(['*' => Http::response(['GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay'])]);
        $driver = $this->makeUser();
        $id = $this->bookingRow($this->makeGarage($this->makeUser('owner')), $driver, [
            'booking_date' => today()->subDay()->toDateString(), 'created_at' => now()->subDays(2),
        ]);
        $this->signedInAs($driver)->post("/payment/{$id}")->assertSessionHas('error');
        $this->get("/order-confirmation/{$id}")->assertOk()->assertDontSee('Pay ৳200</button>', false);
        $this->get('/previous-parking')->assertOk()->assertDontSee('Pay now');
    }

    public function test_payment_notices_are_ignored_when_no_gateway_is_set_up(): void
    {
        Http::fake();
        $this->post('/payment/ipn', ['val_id' => 'x'])->assertOk()->assertSee('Ignored');
        Http::assertNothingSent();
    }

    public function test_owner_cannot_delete_a_garage_or_account_with_paid_bookings_ahead(): void
    {
        $owner = $this->makeUser('owner');
        $garage = $this->makeGarage($owner);
        $id = $this->bookingRow($garage, $this->makeUser(), ['trxn' => 'TX1']);
        $this->signedInAs($owner)->post("/edit-parking/{$garage}/delete")->assertSessionHas('error');
        $this->post('/profile/delete')->assertSessionHas('error');
        $this->assertSame(1, DB::table('bookings')->count());

        DB::table('bookings')->where('booking_id', $id)->update(['booking_date' => today()->subDay()->toDateString()]);
        DB::table('bookings')->update(['paid_out_at' => now()]);
        $this->post("/edit-parking/{$garage}/delete")->assertSessionHas('success');
    }

    public function test_admin_cannot_lock_themselves_out_and_missing_rows_are_404(): void
    {
        $admin = $this->makeUser('admin', ['phone' => '01712345678']);
        $form = ['name' => 'A', 'phone' => '01712345678', 'email' => 'boss@example.test'];
        $this->signedInAs($admin)->post("/admin/users/{$admin}/edit", $form + ['type' => 'user'])->assertSessionHasErrors('type');
        $this->post('/profile/delete')->assertSessionHas('error');
        $this->post('/admin/users/999/edit', ['phone' => '01712345679', 'email' => 'z@example.test', 'type' => 'user'] + $form)->assertNotFound();
        $this->post('/admin/bookings/999/delete')->assertNotFound();
        $this->assertSame('admin', DB::table('users')->where('id', $admin)->value('type'));
    }

    public function test_admin_can_close_a_refund(): void
    {
        $id = $this->bookingRow($this->makeGarage($this->makeUser('owner')), $this->makeUser(), ['refund_ref' => 'BANK9']);
        $this->signedInAs($this->makeUser('admin'))->get("/admin/bookings/{$id}/edit")->assertSee('BANK9');
        $this->post("/admin/bookings/{$id}/edit", ['driver_name' => 'D', 'driver_phone' => '01711111111', 'owner_name' => 'O', 'vehicle_type' => 'Car', 'refunded' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('bookings')->value('refund_ref'));
    }

    public function test_late_evening_opens_on_tomorrow(): void
    {
        $this->travelTo(now()->setTime(22, 0));
        $garage = $this->makeGarage($this->makeUser('owner'));
        $this->signedInAs($this->makeUser())->get("/booking-details/{$garage}")
            ->assertViewHas('firstDate', today()->addDay()->toDateString());
    }

    public function test_far_away_dates_are_refused(): void
    {
        $garage = $this->makeGarage($this->makeUser('owner'));
        $this->signedInAs($this->makeUser())->post("/booking-details/{$garage}", ['booking_date' => '9999-12-31', 'booking_slots' => ['8']])
            ->assertSessionHasErrors('booking_date');
    }

    public function test_broken_mail_server_does_not_reveal_accounts(): void
    {
        $this->makeUser('user', ['email' => 'a@example.test']);
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->post('/forgot-password', ['email' => 'a@example.test'])->assertRedirect()->assertSessionHas('success');
    }

    public function test_wrong_account_and_missing_pages_explain_themselves(): void
    {
        $this->get('/nope')->assertNotFound()->assertSee('Find parking');
        $this->signedInAs($this->makeUser())->get('/register-parking')->assertForbidden()->assertSee('garage owner');
    }

    public function test_https_site_behind_a_proxy_links_to_https(): void
    {
        config(['app.url' => 'https://parkit.example', 'services.google.client_id' => 'x']);
        (new AppServiceProvider($this->app))->boot();
        $this->get('/signin')->assertSee('https://localhost', false);
        $this->assertStringStartsWith('https://', url('/x'));
    }

    public function test_admin_email_with_capitals_can_sign_in(): void
    {
        config(['parkit.admin' => ['email' => 'Boss@Example.Test', 'password' => 'long-enough']]);
        $this->seed();
        $this->seed();
        $this->assertSame(1, DB::table('users')->count());
        $this->post('/signin', ['login' => 'Boss@Example.Test', 'password' => 'long-enough'])->assertRedirect('/admin');
    }

    public function test_a_refunded_payment_cannot_be_claimed_again(): void
    {
        config(['services.sslcommerz' => ['store_id' => 'shop', 'store_password' => 'secret', 'sandbox' => true]]);
        $id = $this->bookingRow($this->makeGarage($this->makeUser('owner')), $this->makeUser(), ['trxn' => 'BANK1', 'refund_ref' => 'BANK2']);
        $signature = substr(hash_hmac('sha256', "booking:{$id}", config('app.key')), 0, 10);
        Http::fake(['*' => Http::response(['status' => 'VALIDATED', 'currency_type' => 'BDT', 'currency_amount' => '200.00', 'tran_id' => "{$id}-abcdef-{$signature}", 'bank_tran_id' => 'BANK2'])]);

        $this->signedInAs($this->makeUser('admin'))->post("/admin/bookings/{$id}/edit", ['driver_name' => 'D', 'driver_phone' => '01711111111', 'owner_name' => 'O', 'vehicle_type' => 'Car', 'trxn' => 'BANK1', 'refunded' => '1']);
        $this->post('/payment/ipn', ['val_id' => 'replayed'])->assertSee('OK');
        $this->assertNull(DB::table('bookings')->value('refund_ref'));
    }

    private function gatewayReports(int $id, string $bankId): void
    {
        config(['services.sslcommerz' => ['store_id' => 'shop', 'store_password' => 'secret', 'sandbox' => true]]);
        $signature = substr(hash_hmac('sha256', "booking:{$id}", config('app.key')), 0, 10);
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['status' => 'VALID', 'currency_type' => 'BDT', 'currency_amount' => '200.00', 'tran_id' => "{$id}-abcdef-{$signature}", 'bank_tran_id' => $bankId])]);
        $this->post('/payment/ipn', ['val_id' => 'x'])->assertSee('OK');
    }

    public function test_every_extra_payment_is_kept_for_refund_and_replays_change_nothing(): void
    {
        $id = $this->bookingRow($this->makeGarage($this->makeUser('owner')), $this->makeUser());
        foreach (['BANK1', 'BANK2', 'BANK3', 'BANK2', 'BANK1'] as $bankId) {
            $this->gatewayReports($id, $bankId);
        }
        $this->assertSame(['BANK1', 'BANK2, BANK3'], [DB::table('bookings')->value('trxn'), DB::table('bookings')->value('refund_ref')]);

        DB::table('bookings')->update(['refund_ref' => null, 'refunded_ref' => 'BANK2, BANK3']);
        $this->gatewayReports($id, 'BANK2');
        $this->assertNull(DB::table('bookings')->value('refund_ref'));
    }

    public function test_an_old_admin_form_cannot_erase_a_payment(): void
    {
        $id = $this->bookingRow($this->makeGarage($this->makeUser('owner')), $this->makeUser(), ['updated_at' => '2026-01-01 10:00:00']);
        $form = ['driver_name' => 'New', 'driver_phone' => '1', 'owner_name' => 'O', 'vehicle_type' => 'Car', 'trxn' => '', 'seen' => '2026-01-01 10:00:00'];
        $this->signedInAs($this->makeUser('admin'))->get("/admin/bookings/{$id}/edit")->assertSee('value="2026-01-01 10:00:00"', false);
        $this->gatewayReports($id, 'BANK1');

        $this->post("/admin/bookings/{$id}/edit", $form)->assertSessionHas('error');
        $this->assertSame('BANK1', DB::table('bookings')->value('trxn'));
    }

    public function test_nothing_is_deleted_while_a_driver_is_paying_or_owed_a_refund(): void
    {
        $owner = $this->makeUser('owner');
        $driver = $this->makeUser();
        $garage = $this->makeGarage($owner);
        $this->bookingRow($garage, $driver);
        $this->signedInAs($owner)->post("/edit-parking/{$garage}/delete")->assertSessionHas('error');
        $this->post('/profile/delete')->assertSessionHas('error');

        DB::table('bookings')->update(['created_at' => now()->subDay(), 'refund_ref' => 'BANK1']);
        $this->post("/edit-parking/{$garage}/delete")->assertSessionHas('error');
        $this->signedInAs($driver)->post('/profile/delete')->assertSessionHas('error');
        $this->assertSame(1, DB::table('bookings')->count());

        DB::table('bookings')->update(['refund_ref' => null]); // An abandoned, unpaid booking blocks nothing.
        $this->signedInAs($owner)->post("/edit-parking/{$garage}/delete")->assertSessionHas('success');
    }

    public function test_broken_text_and_odd_lists_are_refused_without_a_crash(): void
    {
        $this->get('/find-parking?division=%ff')->assertStatus(400);
        $this->post('/signup', ['password' => "abcd\0efgh"])->assertStatus(400);

        $owner = $this->makeUser('owner');
        $garage = $this->makeGarage($owner, ['images' => '["a.png"]']);
        $this->signedInAs($owner)->post("/edit-parking/{$garage}/remove-images", ['images' => [['x']]])->assertSessionHas('error');
    }

    public function test_google_addresses_do_nothing_without_keys(): void
    {
        config(['services.google.client_id' => null]);
        $this->get('/auth/google')->assertNotFound();
        $this->get('/auth/google/callback')->assertNotFound();
    }

    public function test_searching_by_any_looks_in_every_field(): void
    {
        $garage = $this->makeGarage($this->makeUser('owner'));
        $this->signedInAs($this->makeUser('admin'));
        $this->get('/admin/parking?search_field=&search_value=zzz')->assertSee('No garages found');
        $this->get('/admin/parking?search_field=&search_value=BADDA')->assertDontSee('No garages found');
        $this->get("/admin/parking?search_field=&search_value={$garage}")->assertDontSee('No garages found');
    }

    public function test_page_links_stay_on_https_behind_a_proxy(): void
    {
        $owner = $this->makeUser('owner');
        for ($i = 0; $i < 13; $i++) {
            $this->makeGarage($owner);
        }
        $this->withHeader('X-Forwarded-Proto', 'https')->get('/find-parking')->assertSee('/find-parking?page=2"', false)->assertDontSee('"http://', false);
    }

    public function test_zero_is_not_a_transaction_id(): void
    {
        config(['services.sslcommerz' => null]);
        $driver = $this->makeUser();
        $id = $this->bookingRow($this->makeGarage($this->makeUser('owner')), $driver);
        $this->signedInAs($driver)->post("/order-confirmation/{$id}", ['trxn' => '0'])->assertSessionHasErrors('trxn');
    }

    public function test_a_long_email_does_not_block_the_checkout(): void
    {
        config(['services.sslcommerz' => ['store_id' => 'shop', 'store_password' => 'secret', 'sandbox' => true]]);
        Http::fake(['*' => Http::response(['GatewayPageURL' => 'https://pay.example'])]);
        $driver = $this->makeUser('user', ['email' => str_repeat('a', 60).'@example.test']);
        $id = $this->bookingRow($this->makeGarage($this->makeUser('owner')), $driver);
        $this->signedInAs($driver)->post("/payment/{$id}")->assertRedirect('https://pay.example');
        Http::assertSent(fn ($request) => strlen($request['cus_email']) <= 50);
    }

    public function test_a_new_password_keeps_its_spaces(): void
    {
        $user = $this->makeUser();
        $this->signedInAs($user)->post('/profile/edit', [
            'name' => 'N', 'phone' => '01711111111', 'email' => 'n@example.test',
            'current_password' => 'password', 'new_password' => ' spaced out ', 'new_password_confirmation' => ' spaced out ',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check(' spaced out ', DB::table('users')->where('id', $user)->value('password')));
    }

    public function test_admin_cannot_mark_a_booking_paid_once_someone_else_has_the_hours(): void
    {
        $garage = $this->makeGarage($this->makeUser('owner'));
        $late = $this->bookingRow($garage, $this->makeUser(), ['created_at' => now()->subHour()]);
        $form = ['driver_name' => 'D', 'driver_phone' => '1', 'owner_name' => 'O', 'vehicle_type' => 'Car', 'trxn' => 'CASH1'];
        $this->signedInAs($this->makeUser('admin'));

        $other = $this->bookingRow($garage, $this->makeUser(), ['trxn' => 'PAID1']);
        $this->post("/admin/bookings/{$late}/edit", $form)->assertSessionHasErrors('trxn');
        DB::table('bookings')->where('booking_id', $other)->delete();
        $this->post("/admin/bookings/{$late}/edit", $form)->assertSessionHasNoErrors();
        $this->assertSame('CASH1', DB::table('bookings')->value('trxn'));
    }

    public function test_an_ended_hold_cannot_be_paid_once_the_garage_is_closed(): void
    {
        $driver = $this->makeUser();
        $garage = $this->makeGarage($this->makeUser('owner'));
        $id = $this->bookingRow($garage, $driver, ['created_at' => now()->subHour()]);
        $this->signedInAs($driver)->get("/order-confirmation/{$id}")->assertViewHas('lost', false);

        DB::table('parking_details')->update(['slots' => '[20]']);
        $this->get("/order-confirmation/{$id}")->assertViewHas('lost', true);
        DB::table('parking_details')->update(['slots' => json_encode(range(0, 23)), 'usr_id' => null]);
        $this->get("/order-confirmation/{$id}")->assertViewHas('lost', true)->assertDontSee('Book other hours');
        $this->post("/order-confirmation/{$id}", ['trxn' => 'LATE1'])->assertSessionHasErrors('trxn');
    }

    public function test_releasing_a_paid_booking_does_not_claim_the_hours_are_free(): void
    {
        $driver = $this->makeUser();
        $id = $this->bookingRow($this->makeGarage($this->makeUser('owner')), $driver, ['trxn' => 'PAID1']);
        $this->signedInAs($driver)->post("/release/{$id}")->assertSessionHas('error')->assertSessionMissing('success');
    }

    public function test_an_owner_with_garages_cannot_be_made_a_driver(): void
    {
        $owner = $this->makeUser('owner');
        $garage = $this->makeGarage($owner);
        $form = ['name' => 'N', 'phone' => '01711111111', 'email' => 'n@example.test', 'type' => 'user'];
        $this->signedInAs($this->makeUser('admin'))->post("/admin/users/{$owner}/edit", $form)->assertSessionHasErrors('type');
        DB::table('parking_details')->where('garage_id', $garage)->delete();
        $this->post("/admin/users/{$owner}/edit", $form)->assertSessionHasNoErrors();
    }
}
