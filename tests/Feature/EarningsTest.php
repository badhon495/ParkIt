<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EarningsTest extends TestCase
{
    use RefreshDatabase;

    private int $owner;

    private int $garage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 12:00:00');
        $this->owner = $this->makeUser('owner');
        $this->garage = $this->makeGarage($this->owner);
    }

    private function book(string $date, int $cost, array $columns = []): int
    {
        return DB::table('bookings')->insertGetId([
            'garage_id' => $this->garage, 'user_id' => $columns['user_id'] ?? $this->makeUser(), 'driver_name' => 'D', 'driver_phone' => '01711111111',
            'booked_slots' => '[8]', 'total_cost' => $cost, 'trxn' => 'PAID', 'booking_date' => $date, 'vehicle_type' => 'Car',
            'created_at' => now(), 'updated_at' => now(), ...$columns,
        ], 'booking_id');
    }

    private function pay(int $garage, mixed $amount)
    {
        return $this->signedInAs($this->makeUser('admin'))->post("/admin/payouts/{$garage}", ['reference' => 'BK77', 'amount' => $amount]);
    }

    public function test_sums_and_tabs_put_each_booking_in_one_place(): void
    {
        $other = $this->makeGarage($this->owner, ['location' => 'House 2']);
        $ids = [
            'past' => [$this->book('2026-06-14', 100), $this->book('2026-05-31', 40, ['garage_id' => $other])],
            'upcoming' => [$this->book('2026-06-15', 7), $this->book('2026-06-20', 9, ['trxn' => '']), $this->book('2026-06-14', 3, ['trxn' => ''])],
            'ended' => [
                $this->book('2026-06-20', 11, ['trxn' => '', 'created_at' => now()->subMinutes(30)]),
                $this->book('2026-06-21', 13, ['trxn' => '', 'cancelled_at' => now(), 'refund_ref' => 'R', 'created_at' => now()->subHour()]),
                $this->book('2026-01-01', 17, ['trxn' => null, 'created_at' => null]),
            ],
        ];
        $this->book('2026-06-14', 1000, ['garage_id' => $foreign = $this->makeGarage($this->makeUser('owner'))]);

        $this->signedInAs($this->owner);
        foreach ($ids as $tab => $expected) {
            $this->get("/owner/dashboard?tab={$tab}")->assertOk()
                ->assertViewHas('bookings', fn ($bookings) => $bookings->pluck('booking_id')->sort()->values()->all() === $expected);
        }
        $this->get('/owner/dashboard')->assertViewHas('sums', fn ($sums) => array_map(floatval(...), array_values($sums)) === [100.0, 140.0, 0.0, 7.0, 12.0]);
        $this->get('/owner/dashboard?tab=earnings')->assertSee('June 2026')->assertSee('May 2026')->assertSee('House 2');
        $this->get("/owner/dashboard?tab=earnings&garage={$other}")->assertDontSee('June 2026')->assertSee('May 2026');

        // Someone else's garage, or nonsense, falls back to your own garages.
        foreach (["garage={$foreign}", 'garage[]=1&tab[]=x', 'tab=nope&garage=x', 'garage=99999999999999999999'] as $query) {
            $this->get("/owner/dashboard?{$query}")->assertOk()->assertDontSee('1,000.00');
        }
    }

    public function test_upcoming_bookings_run_in_time_order(): void
    {
        $evening = $this->book('2026-06-16', 1, ['booked_slots' => '[15]']);
        $morning = $this->book('2026-06-16', 1, ['booked_slots' => '["9"]']);
        $today = $this->book('2026-06-15', 1, ['booked_slots' => '[20]']);
        $this->signedInAs($this->owner)->get('/owner/dashboard')
            ->assertViewHas('bookings', fn ($bookings) => $bookings->pluck('booking_id')->all() === [$today, $morning, $evening]);
    }

    public function test_an_owner_without_garages_or_bookings_sees_empty_pages(): void
    {
        $this->signedInAs($this->makeUser('owner'));
        foreach (['upcoming', 'past', 'ended', 'earnings'] as $tab) {
            $this->get("/owner/dashboard?tab={$tab}")->assertOk();
        }
    }

    public function test_an_admin_records_a_payment_once_and_the_owner_sees_it(): void
    {
        $id = $this->book('2026-06-14', 100);
        $risky = $this->book('2026-06-13', 50, ['risky' => true]);
        $this->book('2026-06-15', 30); // Today: not due yet.

        $this->signedInAs($this->owner)->get('/admin/payouts')->assertForbidden();
        $this->post("/admin/payouts/{$this->garage}", ['reference' => 'X', 'amount' => 100])->assertForbidden();
        $this->signedInAs($this->makeUser('admin'))->get('/admin/payouts')->assertSee('100.00')->assertSee("booking {$risky}")->assertDontSee('180.00');

        $this->pay($this->garage, 180)->assertSessionHas('error');
        $this->pay($this->garage, 'abc')->assertSessionHasErrorsIn("garage{$this->garage}", 'amount');
        $this->pay(999, 100)->assertNotFound();
        $this->assertSame(0, DB::table('bookings')->whereNotNull('paid_out_at')->count());

        $this->pay($this->garage, '100.00')->assertSessionHas('success');
        $this->pay($this->garage, '100.00')->assertSessionHas('error');
        $this->pay($this->garage, 0)->assertSessionHas('error');
        $this->assertSame([$id], DB::table('bookings')->whereNotNull('paid_out_at')->pluck('booking_id')->all());
        $this->signedInAs($this->owner)->get('/owner/dashboard?tab=earnings')->assertSee('BK77');
        $this->get('/owner/dashboard?tab=past')->assertSee('Sent to you 15 Jun 2026')->assertSee('Not sent to you yet');
    }

    public function test_a_booking_sent_to_the_owner_stays_paid_unless_the_payment_was_a_mistake(): void
    {
        $id = $this->book('2026-06-14', 100, ['payout_ref' => 'BK1', 'paid_out_at' => now()]);
        $form = ['driver_name' => 'D', 'owner_name' => 'O', 'vehicle_type' => 'Car', 'seen' => DB::table('bookings')->value('updated_at')];
        $this->signedInAs($this->makeUser('admin'))->get("/admin/bookings/{$id}/edit")->assertSee('BK1');
        $this->post("/admin/bookings/{$id}/edit", $form + ['trxn' => ''])->assertSessionHasErrors('trxn');
        $this->post("/admin/bookings/{$id}/edit", $form + ['trxn' => 'PAID', 'not_sent' => '1'])->assertSessionHas('success');
        $this->get('/admin/payouts')->assertSee('100.00');
    }

    public function test_an_owner_cannot_leave_while_money_is_due_to_them(): void
    {
        $this->book('2026-06-14', 100);
        $this->signedInAs($this->owner)->post("/edit-parking/{$this->garage}/delete")->assertSessionHas('error');
        $this->post('/profile/delete')->assertSessionHas('error');
        $this->pay($this->garage, 100);
        $this->signedInAs($this->owner)->post("/edit-parking/{$this->garage}/delete")->assertSessionHas('success');
    }

    public function test_deleting_a_driver_keeps_the_owners_earnings_without_the_drivers_details(): void
    {
        $driver = $this->makeUser();
        $upcoming = $this->book('2026-06-20', 60, ['user_id' => $driver]);
        $this->signedInAs($driver)->post('/profile/delete')->assertSessionHas('error');
        DB::table('bookings')->where('booking_id', $upcoming)->delete();

        $paid = $this->book('2026-06-14', 100, ['user_id' => $driver, 'vehicle_details' => 'Red']);
        $this->book('2026-06-20', 20, ['user_id' => $driver, 'trxn' => '', 'created_at' => now()->subHour()]);
        $this->post('/profile/delete')->assertRedirect('/')->assertSessionHas('success');
        $booking = DB::table('bookings')->sole();
        $this->assertSame([$paid, null, 'Deleted account', null, null], [$booking->booking_id, $booking->user_id, $booking->driver_name, $booking->driver_phone, $booking->vehicle_details]);
        $this->signedInAs($this->owner)->get('/owner/dashboard?tab=past')->assertSee('Deleted account')->assertSee('100.00');

        $other = $this->makeUser();
        $this->book('2026-06-13', 5, ['user_id' => $other]);
        $this->signedInAs($this->makeUser('admin'))->post("/admin/users/{$other}/delete")->assertSessionHas('success');
        $this->assertSame(2, DB::table('bookings')->count());
        $this->post('/admin/users/999/delete')->assertNotFound();
        $this->get("/admin/bookings/{$paid}/edit")->assertOk();
    }

    public function test_admin_finds_bookings_that_need_a_refund_or_a_check(): void
    {
        $this->book('2026-06-14', 100);
        $ids = [$this->book('2026-06-20', 5, ['risky' => true]), $this->book('2026-06-20', 5, ['trxn' => '', 'refund_ref' => 'R1', 'cancelled_at' => now()])];
        $this->signedInAs($this->makeUser('admin'))->get('/admin/bookings')->assertSee('2 bookings');
        $this->get('/admin/bookings?attention=1')->assertViewHas('bookings', fn ($bookings) => $bookings->pluck('booking_id')->sort()->values()->all() === $ids);
    }

    public function test_one_transaction_id_pays_for_one_booking_and_is_fixed_once_the_owner_is_paid(): void
    {
        config(['services.sslcommerz.store_id' => null]);
        $driver = $this->makeUser();
        $first = $this->book('2026-06-20', 5, ['user_id' => $driver, 'trxn' => '']);
        $second = $this->book('2026-06-21', 5, ['user_id' => $driver, 'trxn' => '']);
        $this->signedInAs($driver)->post("/order-confirmation/{$first}", ['trxn' => 'TX9'])->assertSessionHasNoErrors();
        $this->post("/order-confirmation/{$first}", ['trxn' => 'TX9'])->assertSessionHasNoErrors();
        $this->post("/order-confirmation/{$second}", ['trxn' => 'TX9'])->assertSessionHasErrors('trxn');
        $this->post('/profile/delete')->assertSessionHas('error');

        $done = $this->book('2026-06-14', 5, ['user_id' => $driver, 'paid_out_at' => now(), 'payout_ref' => 'BK']);
        $this->get("/order-confirmation/{$done}")->assertOk()->assertDontSee('Save transaction ID');
        $this->post("/order-confirmation/{$done}", ['trxn' => 'NEW'])->assertSessionHasErrors('trxn');
    }
}
