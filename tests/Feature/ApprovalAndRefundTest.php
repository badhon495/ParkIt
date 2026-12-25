<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ApprovalAndRefundTest extends TestCase
{
    use RefreshDatabase;

    private function paidBooking(int $driver, array $columns = []): int
    {
        return DB::table('bookings')->insertGetId([
            'garage_id' => $this->makeGarage($this->makeUser('owner')), 'user_id' => $driver, 'booked_slots' => '[8,9]', 'total_cost' => 200,
            'trxn' => 'PAID1', 'booking_date' => today()->addDay()->toDateString(), 'created_at' => now(), 'vehicle_type' => 'Car', ...$columns,
        ], 'booking_id');
    }

    /** Signs up and returns the address in the email. */
    private function signUp(): string
    {
        Notification::fake();
        $this->post('/signup', ['name' => 'N', 'phone' => '01711000000', 'email' => 'n@example.test', 'type' => 'user',
            'password' => 'long-enough', 'password_confirmation' => 'long-enough'])->assertRedirect('/signin');
        $url = '';
        Notification::assertSentTo(User::first(), VerifyEmail::class, function ($mail) use (&$url) {
            $url = $mail->toMail(User::first())->actionUrl;

            return true;
        });

        return $url;
    }

    public function test_a_garage_is_hidden_until_an_admin_approves_it(): void
    {
        $owner = $this->makeUser('owner');
        $garage = $this->makeGarage($owner, ['approved' => false]);
        $this->get('/find-parking')->assertViewHas('garages', fn ($garages) => $garages->total() === 0);
        $this->signedInAs($this->makeUser())->get("/booking-details/{$garage}")->assertNotFound();
        $this->signedInAs($owner)->post("/admin/parking/{$garage}/approve")->assertForbidden();
        $this->get('/your-parking')->assertSee('Waiting for approval');

        $this->signedInAs($this->makeUser('admin'))->get("/edit-parking/{$garage}")->assertSee('Approve garage');
        $this->post("/admin/parking/{$garage}/approve")->assertSessionHas('success');
        $this->get('/find-parking')->assertViewHas('garages', fn ($garages) => $garages->total() === 1);
    }

    public function test_cancelling_a_paid_booking_frees_the_hours_and_asks_for_a_refund(): void
    {
        $driver = $this->makeUser();
        $id = $this->paidBooking($driver);
        $garage = DB::table('bookings')->value('garage_id');
        $this->signedInAs($this->makeUser())->post("/cancel/{$id}")->assertNotFound();

        $this->signedInAs($driver)->get("/order-confirmation/{$id}")->assertSee('Cancel booking');
        $this->post("/cancel/{$id}")->assertSessionHas('success');
        $this->get("/order-confirmation/{$id}")->assertSee('Booking cancelled')->assertSee('PAID1')->assertDontSee('Pay ৳');
        $this->post("/order-confirmation/{$id}", ['trxn' => 'AGAIN'])->assertSessionHasErrors('trxn');
        $this->get("/booking-details/{$garage}")->assertViewHas('takenHours', fn ($taken) => $taken->isEmpty());
        $this->post("/cancel/{$id}")->assertSessionHas('error');

        $form = ['driver_name' => 'D', 'driver_phone' => '1', 'owner_name' => 'O', 'vehicle_type' => 'Car', 'seen' => DB::table('bookings')->value('updated_at')];
        $this->signedInAs($this->makeUser('admin'))->post("/admin/bookings/{$id}/edit", ['trxn' => 'X'] + $form)->assertSessionHasErrors('trxn');
        $this->post("/admin/bookings/{$id}/edit", ['refunded' => '1'] + $form)->assertSessionHas('success');
        $this->signedInAs($driver)->get("/order-confirmation/{$id}")->assertSee('Your refund has been sent')->assertDontSee('Transaction ID');
        $this->get('/previous-parking')->assertSee('Refunded')->assertDontSee('Pay now');
    }

    public function test_a_booking_that_has_started_or_is_unpaid_cannot_be_cancelled(): void
    {
        $this->travelTo(today()->setTime(8, 0));
        $driver = $this->makeUser();
        $this->signedInAs($driver);
        foreach ([['booking_date' => today()->toDateString()], ['trxn' => '']] as $columns) {
            $id = $this->paidBooking($driver, $columns);
            $this->get("/order-confirmation/{$id}")->assertDontSee('Cancel booking');
            $this->post("/cancel/{$id}")->assertSessionHas('error');
        }
        $this->assertSame(0, DB::table('bookings')->whereNotNull('refund_ref')->count());
    }

    public function test_a_new_account_works_only_after_the_emailed_link_is_opened(): void
    {
        $url = $this->signUp();
        $this->post('/signin', ['login' => 'n@example.test', 'password' => 'long-enough']);
        $this->get('/previous-parking')->assertRedirect('/verify-email');
        $this->get('/verify-email')->assertSee('n@example.test');
        $this->get('/profile/edit')->assertOk();

        $this->get($url.'0')->assertSessionHas('error');
        $this->get('/previous-parking')->assertRedirect('/verify-email');
        $this->get($url)->assertSessionHas('success');
        $this->get('/previous-parking')->assertOk();
        $this->get('/verify-email')->assertRedirect('/');
    }

    public function test_a_changed_email_needs_confirming_and_the_old_link_does_not_do_it(): void
    {
        $url = $this->signUp();
        $this->get($url);
        $this->post('/signin', ['login' => 'n@example.test', 'password' => 'long-enough']);
        $this->post('/profile/edit', ['name' => 'N2', 'phone' => '01711000000', 'email' => 'n@example.test'])->assertRedirect('/profile/edit');
        $this->post('/profile/edit', ['name' => 'N', 'phone' => '01711000000', 'email' => 'new@example.test'])->assertRedirect('/verify-email');
        $this->get($url)->assertSessionHas('error');
        $this->get('/previous-parking')->assertRedirect('/verify-email');
    }

    public function test_without_a_mail_server_nobody_has_to_confirm(): void
    {
        config(['mail.default' => 'log']);
        $this->signedInAs($this->makeUser('user', ['email_verified_at' => null]))->get('/previous-parking')->assertOk();
    }
}
