<?php

namespace Tests\Feature;

use App\Support\Garage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NewFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private int $owner;

    private int $driver;

    private int $garage; // Open 08:00 to 12:00 for 100 an hour.

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 07:30:00'); // A Monday.
        $this->owner = $this->makeUser('owner');
        $this->driver = $this->makeUser();
        $this->garage = $this->makeGarage($this->owner);
    }

    private function booking(array $columns = []): int
    {
        return DB::table('bookings')->insertGetId([
            'garage_id' => $this->garage, 'user_id' => $this->driver, 'driver_name' => 'Dina', 'driver_phone' => '01711111111', 'vehicle_type' => 'Car',
            'vehicle_model' => 'Axio', 'vehicle_details' => 'White 12-3456', 'booked_slots' => '[8,9]', 'total_cost' => 200, 'trxn' => 'PAID',
            'booking_date' => '2026-06-16', 'created_at' => now(), 'updated_at' => now(), ...$columns,
        ], 'booking_id');
    }

    private function book(string $date, array $hours)
    {
        return $this->signedInAs($this->driver)->post("/booking-details/{$this->garage}", [
            'booking_date' => $date, 'booking_slots' => $hours, 'driver_name' => 'D', 'driver_phone' => '01711111111', 'vehicle_type' => 'Bike', 'vehicle_details' => 'Red',
        ]);
    }

    private function found(string $query): array
    {
        return $this->get("/find-parking?{$query}")->assertOk()->viewData('garages')->pluck('garage_id')->sort()->values()->all();
    }

    public function test_search_by_time_leaves_out_garages_that_are_booked_closed_or_shut(): void
    {
        $free = $this->makeGarage($this->owner, ['slots' => '[8, 9, 10, 18]']);
        $evening = $this->makeGarage($this->owner, ['slots' => '[18]']);
        $holiday = $this->makeGarage($this->owner);
        DB::table('closed_days')->insert(['garage_id' => $holiday, 'date' => '2026-06-16']);
        $this->booking();
        $this->booking(['garage_id' => $free, 'trxn' => '', 'created_at' => now()->subHour()]); // The hold has ended.

        $this->assertSame([$free], $this->found('date=2026-06-16&from=8&to=10'));
        $this->assertSame([$this->garage, $free], $this->found('date=2026-06-16&from=10')); // One hour when "until" is empty.
        $this->assertSame([$free, $evening], $this->found('from=18&to=19'));
        $this->assertSame([$this->garage, $free, $evening], $this->found('date=2026-06-16'));
        $this->assertSame([], $this->found('date=2026-06-15&from=6&to=9')); // Already passed.
        $this->assertCount(4, $this->found('date=2020-01-01&from=x&to[]=1')); // Nonsense is ignored.
        $this->get('/find-parking?date=2026-06-16&from=8&to=10')->assertSee('৳200 for 2 hours');
        $this->signedInAs($this->driver)->get("/booking-details/{$free}?date=2026-06-16&from=8&to=10")
            ->assertViewHas('chosen', ['date' => '2026-06-16', 'hours' => [8, 9]]);
    }

    public function test_weekend_and_busy_hours_change_the_price_and_the_share(): void
    {
        DB::table('parking_details')->where('garage_id', $this->garage)->update(['weekend_rent' => 150, 'peak_rent' => 120, 'peak_from' => 9, 'peak_to' => 11]);
        $this->book('2026-06-16', [8, 9, 10, 11])->assertSessionHasNoErrors(); // Tuesday: 100 + 120 + 120 + 100.
        $this->book('2026-06-19', [8, 9])->assertSessionHasNoErrors(); // Friday: the busy rent is lower, so 150 twice.
        $this->assertEquals([[440, 44], [300, 30]], DB::table('bookings')->orderBy('booking_id')->get()->map(fn ($booking) => [$booking->total_cost, $booking->commission])->all());
        $this->assertSame('Friday and Saturday ৳150, 09:00–11:00 ৳120', Garage::otherPrices(DB::table('parking_details')->first()));
    }

    public function test_a_closed_day_takes_no_new_bookings_and_can_be_opened_again(): void
    {
        $this->booking();
        $close = "/owner/calendar/{$this->garage}/close";
        $this->signedInAs($this->makeUser('owner'))->post($close, ['from' => '2026-06-16'])->assertNotFound();
        $this->signedInAs($this->owner)->post($close, ['from' => '2026-06-14'])->assertSessionHasErrors('from');
        $this->post($close, ['from' => '2026-06-16', 'to' => '2026-06-15'])->assertSessionHasErrors('to');
        $this->post($close, ['from' => '2026-06-16', 'to' => '2026-12-16'])->assertSessionHasErrors('to');
        $this->post($close, ['from' => '2026-06-16', 'to' => '2026-06-17'])->assertSessionHas('success', fn ($text) => str_contains($text, 'still stand: 1'));
        $this->post($close, ['from' => '2026-06-17'])->assertSessionHas('success'); // Twice is fine.
        $this->assertSame(2, DB::table('closed_days')->count());

        $this->book('2026-06-17', [8])->assertSessionHasErrors('booking_date');
        $this->signedInAs($this->owner)->post("/owner/calendar/{$this->garage}/open", ['date' => '2026-06-17'])->assertSessionHas('success');
        $this->book('2026-06-17', [8])->assertSessionHasNoErrors();
    }

    public function test_calendar_shows_the_week_and_survives_odd_addresses(): void
    {
        $this->booking();
        $this->booking(['booked_slots' => '[11]', 'trxn' => '']);
        $this->signedInAs($this->owner)->get('/owner/calendar')->assertSee('Paid')->assertSee('Held')->assertSee('Free')->assertSee('Dina');
        $foreign = $this->makeGarage($this->makeUser('owner'), ['location' => 'Secret street']);
        foreach (['week=x', 'week[]=1', 'week=9999-01-01', "garage={$foreign}", 'garage[]=1'] as $query) {
            $this->get("/owner/calendar?{$query}")->assertOk()->assertDontSee('Secret street');
        }
        $this->signedInAs($this->makeUser('owner'))->get('/owner/calendar')->assertSee('You have not listed a garage yet');
    }

    public function test_only_a_finished_paid_booking_can_be_reviewed_and_only_once(): void
    {
        $this->signedInAs($this->driver);
        $done = $this->booking(['booking_date' => '2026-06-14']);
        foreach ([$this->booking(), $this->booking(['booking_date' => '2026-06-14', 'trxn' => ''])] as $id) {
            $this->post("/review/{$id}", ['rating' => 5])->assertNotFound();
        }
        $this->post("/review/{$done}", ['rating' => 6])->assertSessionHasErrors('rating');
        $this->post("/review/{$done}", ['rating' => 2, 'comment' => 'Dark'])->assertSessionHasNoErrors();
        $this->post("/review/{$done}", ['rating' => 4, 'comment' => '<b>Better</b>'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('reviews')->count());
        $this->get("/booking-details/{$this->garage}")->assertSee('Rated 4.0 of 5 by 1 driver')->assertSee('<b>Better</b>');
        $this->get('/find-parking')->assertSee('4.0 (1)');
        $this->get('/')->assertSee('What drivers say');
        $this->signedInAs($this->makeUser())->post("/review/{$done}", ['rating' => 1])->assertNotFound();

        $review = DB::table('reviews')->value('id');
        $this->post("/admin/reviews/{$review}/delete")->assertForbidden();
        $this->signedInAs($this->makeUser('admin'))->get("/edit-parking/{$this->garage}")->assertSee('Delete review');
        $this->post("/admin/reviews/{$review}/delete")->assertSessionHas('success');
        $this->get('/admin/log')->assertSee('Deleted a review');
    }

    public function test_a_driver_can_add_the_next_hour_while_it_is_free(): void
    {
        $id = $this->booking(['booking_date' => '2026-06-15']);
        $this->travelTo('2026-06-15 09:30:00');
        $this->signedInAs($this->driver)->get("/order-confirmation/{$id}")->assertSee('Add 10:00–11:00 for ৳100');
        $this->post("/extend/{$id}")->assertSessionMissing('error');
        $new = DB::table('bookings')->orderByDesc('booking_id')->first();
        $this->assertSame(['[10]', '', 'Axio', 'Dina'], [$new->booked_slots, $new->trxn, $new->vehicle_model, $new->driver_name]);
        $this->post("/extend/{$id}")->assertSessionHas('error'); // Taken by the line above.
        $this->signedInAs($this->makeUser())->post("/extend/{$id}")->assertNotFound();

        $last = $this->booking(['booked_slots' => '[11]']);
        $this->signedInAs($this->driver)->get("/order-confirmation/{$last}")->assertDontSee('The next hour is still free');
        $this->travelTo('2026-06-15 10:00:00');
        DB::table('bookings')->where('booking_id', $new->booking_id)->delete();
        $this->post("/extend/{$id}")->assertSessionHas('error'); // The booking is over.
    }

    public function test_book_again_fills_in_the_form_from_your_own_booking_only(): void
    {
        $id = $this->booking();
        $this->signedInAs($this->driver)->get("/booking-details/{$this->garage}?again={$id}")->assertSee('White 12-3456')->assertViewHas('chosen', ['date' => '2026-06-15', 'hours' => [8, 9]]);
        $this->signedInAs($this->makeUser())->get("/booking-details/{$this->garage}?again={$id}")->assertDontSee('White 12-3456');
        $this->get("/booking-details/{$this->garage}?again[]=1&date=1999-01-01")->assertOk();
    }

    public function test_the_spreadsheet_has_only_own_earnings_and_no_formulas(): void
    {
        DB::table('parking_details')->where('garage_id', $this->garage)->update(['location' => '=1+1']);
        $this->booking(['booking_date' => '2026-06-14', 'commission' => 20]);
        $this->booking(['garage_id' => $this->makeGarage($this->makeUser('owner'), ['location' => 'Secret street']), 'booking_date' => '2026-06-14']);
        $csv = $this->signedInAs($this->owner)->get('/owner/earnings.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+1,Car,200,20,180", $csv);
        $this->assertStringNotContainsString('Secret street', $csv);
        $this->signedInAs($this->driver)->get('/owner/earnings.csv')->assertForbidden();
    }

    public function test_a_garage_turned_down_shows_the_reason_and_returns_to_the_queue_when_edited(): void
    {
        $this->signedInAs($this->makeUser('admin'))->post("/admin/parking/{$this->garage}/reject", [])->assertSessionHasErrors('reason');
        $this->post("/admin/parking/{$this->garage}/reject", ['reason' => 'The bill is unreadable.'])->assertSessionHas('success');
        $this->assertSame([], $this->found(''));
        $this->get('/admin/parking')->assertSee('Turned down');
        $this->signedInAs($this->owner)->get('/your-parking')->assertSee('The bill is unreadable.');
        $this->post("/edit-parking/{$this->garage}", [
            'division' => 'Dhaka', 'area' => 'badda', 'cc_camera' => '1', 'guard' => '0', 'indoor' => 'indoor', 'slots' => ['8'], 'place_type' => 'market',
            'rent' => '80', 'nid' => '1', 'customer_id' => '2', 'payment_method' => 'BKash', 'latitude' => '23.78', 'longitude' => '90.4',
        ])->assertSessionHasNoErrors();
        $this->get('/your-parking')->assertSee('Waiting for approval');
        $this->signedInAs($this->makeUser('admin'))->get('/admin')->assertViewHas('waiting', fn ($waiting) => $waiting[0][1] === 1);
    }

    public function test_prices_and_pins_must_make_sense(): void
    {
        $this->signedInAs($this->owner)->post("/edit-parking/{$this->garage}", ['peak_rent' => '200', 'latitude' => '51.5', 'longitude' => '-0.1', 'weekend_rent' => '5'])
            ->assertSessionHasErrors(['peak_from', 'peak_to', 'latitude', 'longitude', 'weekend_rent']);
        $this->post("/edit-parking/{$this->garage}", ['peak_from' => '10', 'peak_to' => '9'])->assertSessionHasErrors(['peak_rent', 'peak_to']);
        $this->post("/edit-parking/{$this->garage}", ['peak_from' => '0', 'peak_to' => '1', 'peak_rent' => '20', 'latitude' => '23.7'])
            ->assertSessionDoesntHaveErrors(['peak_from', 'peak_to', 'peak_rent'])->assertSessionHasErrors('longitude');
    }

    public function test_a_suspended_owner_cannot_manage_garages_and_they_are_hidden(): void
    {
        $admin = $this->makeUser('admin');
        $this->signedInAs($admin)->post("/admin/users/{$admin}/suspend")->assertSessionHas('error');
        $this->post("/admin/users/{$this->owner}/suspend")->assertSessionHas('success');
        $this->assertSame([], $this->found(''));
        $this->signedInAs($this->driver)->get("/booking-details/{$this->garage}")->assertNotFound();
        $this->signedInAs($this->owner)->get('/owner/dashboard')->assertRedirect('/previous-parking');
        $email = DB::table('users')->where('id', $this->owner)->value('email');
        $this->flushSession();
        $this->post('/signin', ['login' => $email, 'password' => 'password'])->assertRedirect('/previous-parking')->assertSessionHas('error');
        $this->get('/owner/dashboard')->assertRedirect('/previous-parking');

        $this->signedInAs($admin)->post("/admin/users/{$this->owner}/suspend");
        $this->assertSame([$this->garage], $this->found(''));
        $this->get('/admin/log')->assertSee('Suspended user')->assertSee('Lifted the suspension');
    }

    public function test_the_overview_and_payouts_count_the_right_money(): void
    {
        $this->booking(['booking_date' => '2026-06-14', 'commission' => 20]);
        $this->booking(['refund_ref' => 'R1', 'trxn' => '', 'cancelled_at' => now()]);
        $this->signedInAs($this->makeUser('admin'))->get('/admin')->assertOk()
            ->assertViewHas('month', fn ($month) => $month['Paid by drivers'] === '৳200.00' && $month['ParkIt’s share'] === '৳20.00')
            ->assertViewHas('waiting', fn ($waiting) => array_column($waiting, 1) === [0, 1, 0, 1]);
        $this->post("/admin/payouts/{$this->garage}", ['reference' => 'B', 'amount' => '200'])->assertSessionHas('error');
        $this->post("/admin/payouts/{$this->garage}", ['reference' => 'B', 'amount' => '180.00'])->assertSessionHas('success');
        $this->signedInAs($this->owner)->get('/owner/dashboard')->assertViewHas('sums', fn ($sums) => (float) $sums['Sent to you'] === 180.0);
    }

    public function test_a_suspended_driver_can_only_see_and_cancel_bookings(): void
    {
        config(['mail.default' => 'smtp']); // An unconfirmed email must not send them in circles.
        DB::table('users')->where('id', $this->driver)->update(['suspended_at' => now(), 'email_verified_at' => null]);
        $id = $this->booking();
        $this->signedInAs($this->driver)->get('/previous-parking')->assertOk();
        $this->get("/order-confirmation/{$id}")->assertSee('Cancel booking');
        $this->book('2026-06-17', [8])->assertRedirect('/previous-parking');
        $this->post("/extend/{$id}")->assertRedirect('/previous-parking');
        $this->post('/profile/delete')->assertRedirect('/previous-parking');
        $this->post("/cancel/{$id}")->assertSessionHas('success');
        $this->assertSame(1, DB::table('bookings')->whereNotNull('refund_ref')->count());
    }

    public function test_deleting_an_owner_removes_documents_and_waits_until_money_is_settled(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('documents/nid.png', 'x');
        Storage::disk('public')->put('uploads/garage_photos/a.png', 'x');
        DB::table('parking_details')->where('garage_id', $this->garage)->update([
            'nid' => '123', 'bank_details' => 'Bank 1', 'nid_photo' => 'documents/nid.png', 'images' => '["uploads/garage_photos/a.png"]',
        ]);
        $id = $this->booking(['booking_date' => '2026-06-14']);
        $this->signedInAs($this->makeUser('admin'));
        $this->post("/admin/users/{$this->owner}/delete")->assertSessionHas('error');
        $this->post("/edit-parking/{$this->garage}/delete")->assertSessionHas('error');
        $this->post("/admin/bookings/{$id}/delete")->assertSessionHas('error');
        Storage::disk('local')->assertExists('documents/nid.png');

        DB::table('bookings')->update(['paid_out_at' => now()]);
        $this->post("/admin/users/{$this->owner}/delete")->assertSessionHas('success');
        Storage::disk('local')->assertMissing('documents/nid.png');
        Storage::disk('public')->assertMissing('uploads/garage_photos/a.png');
        $garage = DB::table('parking_details')->first();
        $this->assertSame([null, null, null, null, null], [$garage->usr_id, $garage->nid, $garage->bank_details, $garage->nid_photo, $garage->images]);
        $this->assertSame(1, DB::table('bookings')->count());
        $this->signedInAs($this->driver)->get('/previous-parking')->assertOk()->assertSee('Account closed');
    }

    public function test_only_changes_an_admin_checked_send_a_garage_back_for_approval(): void
    {
        DB::table('parking_details')->where('garage_id', $this->garage)->update(['latitude' => 23.78, 'longitude' => 90.4, 'nid' => '0123', 'utility_bill' => '2', 'payment_method' => 'BKash']);
        $form = [
            'division' => 'Dhaka', 'area' => 'badda', 'address' => 'House 1', 'cc_camera' => '1', 'guard' => '0', 'indoor' => 'indoor', 'slots' => ['8'], 'place_type' => 'market',
            'rent' => '80', 'nid' => '0123', 'customer_id' => '2', 'payment_method' => 'BKash', 'latitude' => '23.780000', 'longitude' => '90.400000',
        ];
        $edit = fn (array $changes) => $this->post("/edit-parking/{$this->garage}", $changes + $form)->assertSessionHasNoErrors();
        $approved = fn () => (bool) DB::table('parking_details')->where('garage_id', $this->garage)->value('approved');

        $this->signedInAs($this->owner);
        $edit(['rent' => '300', 'slots' => ['8', '9'], 'guard' => '1', 'weekend_rent' => '400']);
        $this->assertTrue($approved());
        foreach ([['address' => 'House 2'], ['nid' => '123'], ['bank_details' => 'New bank'], ['latitude' => '23.79']] as $change) {
            DB::table('parking_details')->update(['approved' => true, 'location' => 'House 1', 'nid' => '0123', 'bank_details' => null, 'latitude' => 23.78]);
            $edit($change);
            $this->assertFalse($approved(), key($change));
        }
        DB::table('parking_details')->update(['approved' => true]);
        $this->signedInAs($this->makeUser('admin'));
        $edit(['address' => 'House 3']); // An admin's own edit needs no check.
        $this->assertTrue($approved());
    }

    public function test_the_tidy_up_migration_keeps_old_documents_and_bookings(): void
    {
        $migration = require database_path('migrations/2026_12_25_000003_tidy_old_rows_and_unused_tables.php');
        $migration->down();
        DB::table('parking_details')->where('garage_id', $this->garage)
            ->update(['nid_photo' => 'documents/new.png', 'nid_photo_url' => 'https://x.test/old.jpg', 'bill_photo_url' => 'https://x.test/bill.jpg']);
        $id = $this->booking(['trxn' => null]);
        $migration->up();

        $garage = DB::table('parking_details')->where('garage_id', $this->garage)->first();
        $this->assertSame(['documents/new.png', 'https://x.test/bill.jpg', null], [$garage->nid_photo, $garage->bill_photo, $garage->passport_photo]);
        $this->assertSame('', DB::table('bookings')->where('booking_id', $id)->value('trxn'));
        $this->assertFalse(Schema::hasTable('jobs'));
    }
}
