<?php

namespace Tests\Feature;

use App\Support\Booking;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private int $driver;

    private int $garage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(9, 30));
        $this->driver = $this->makeUser();
        $this->garage = $this->makeGarage($this->makeUser('owner'));
    }

    private function book(array $changes = [])
    {
        return $this->signedInAs($this->driver)->post("/booking-details/{$this->garage}", [
            'booking_date' => today()->addDay()->toDateString(),
            'booking_slots' => ['8', '9'],
            'driver_name' => 'Nadia',
            'driver_phone' => '01711000000',
            'vehicle_type' => 'Car',
            'vehicle_model' => 'Toyota Axio',
            'vehicle_details' => 'White',
            ...$changes,
        ]);
    }

    /** Looked up, not assumed: MySQL and PostgreSQL do not reset ids between tests. */
    private function firstId(): int
    {
        return DB::table('bookings')->min('booking_id');
    }

    public function test_booking_saves_price_and_hours(): void
    {
        $response = $this->book()->assertSessionHasNoErrors();
        $id = $this->firstId();
        $response->assertRedirect("/order-confirmation/{$id}");
        $booking = DB::table('bookings')->first();
        $this->assertEquals(200, $booking->total_cost);
        $this->assertSame('[8,9]', $booking->booked_slots);
        $this->assertNotNull($booking->created_at);
        $this->get("/order-confirmation/{$id}")->assertOk()->assertSee('08:00–10:00');
    }

    public function test_guests_cannot_book(): void
    {
        $this->post("/booking-details/{$this->garage}", [])->assertRedirect('/signin');
    }

    public function test_bad_hours_and_dates_are_refused(): void
    {
        $this->book();
        $this->book(['booking_slots' => ['9', '10']])->assertSessionHasErrors('booking_slots'); // taken
        $this->book(['booking_slots' => ['3']])->assertSessionHasErrors('booking_slots'); // closed
        $this->book(['booking_slots' => []])->assertSessionHasErrors('booking_slots');
        $this->book(['booking_slots' => ['junk']])->assertSessionHasErrors('booking_slots.0');
        $this->book(['booking_date' => today()->subDay()->toDateString()])->assertSessionHasErrors('booking_date');
        $this->book(['booking_date' => today()->toDateString(), 'booking_slots' => ['8']])->assertSessionHasErrors('booking_slots'); // passed
        $this->assertSame(1, DB::table('bookings')->count());
    }

    public function test_page_lists_taken_hours_from_every_booking_on_a_date(): void
    {
        $this->book(['booking_slots' => ['8']]);
        $this->book(['booking_slots' => ['10']]);
        $this->get("/booking-details/{$this->garage}")->assertOk()
            ->assertViewHas('takenHours', fn ($taken) => $taken->toArray() === [today()->addDay()->toDateString() => [8, 10]]);
    }

    public function test_only_the_person_who_booked_can_see_or_pay_for_it(): void
    {
        $this->book();
        $id = $this->firstId();
        $stranger = $this->makeUser();
        $this->signedInAs($stranger)->get("/order-confirmation/{$id}")->assertNotFound();
        $this->signedInAs($stranger)->post("/order-confirmation/{$id}", ['trxn' => 'fake'])->assertNotFound();
        $this->signedInAs($this->driver)->post("/order-confirmation/{$id}", ['trxn' => 'TX1'])->assertRedirect('/previous-parking');
        $this->assertSame('TX1', DB::table('bookings')->value('trxn'));
        $this->get('/previous-parking')->assertOk()->assertSee('TX1');
    }

    public function test_unpaid_hours_are_released_after_half_an_hour(): void
    {
        $this->book();
        $first = $this->firstId();
        $this->travel(29)->minutes();
        $this->book()->assertSessionHasErrors('booking_slots');
        $this->travel(2)->minutes();

        // Late, but nobody else took the hours: payment still counts.
        $this->get("/order-confirmation/{$first}")->assertSee('hold has ended');
        $this->post("/order-confirmation/{$first}", ['trxn' => 'LATE'])->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->assertSame([8, 9], Booking::takenHours($this->garage, today()->toDateString()));
    }

    public function test_late_payment_is_refused_once_someone_else_has_the_hours(): void
    {
        $this->book();
        $first = $this->firstId();
        $this->travel(31)->minutes();
        $this->book()->assertSessionHasNoErrors();
        $this->post("/order-confirmation/{$first}", ['trxn' => 'LATE'])->assertSessionHasErrors('trxn');
        $this->assertSame('', DB::table('bookings')->where('booking_id', $first)->value('trxn'));
    }

    public function test_demo_data_can_be_loaded_twice(): void
    {
        Storage::fake('public');
        $this->seed(DemoSeeder::class);
        $counts = fn () => [DB::table('users')->count(), DB::table('parking_details')->count(), DB::table('bookings')->count()];
        $before = $counts();
        $this->seed(DemoSeeder::class);
        $this->assertSame($before, $counts());
        $this->get('/')->assertOk()->assertSee('What drivers say');
        $this->post('/signin', ['login' => 'owner@parkit.test', 'password' => 'parkit-demo'])->assertRedirect('/owner/dashboard');
        $this->get('/owner/dashboard')->assertOk()->assertSee('DEMO');
    }

    public function test_dashboard_keeps_agreed_price_and_splits_unpaid(): void
    {
        $this->book();
        $this->book(['booking_slots' => ['10']]);
        DB::table('bookings')->where('booking_id', $this->firstId())->update(['trxn' => 'TX1']);
        DB::table('parking_details')->update(['rent' => 999]);
        $owner = DB::table('parking_details')->value('usr_id');
        $this->signedInAs($owner)->get('/owner/dashboard')->assertOk()
            ->assertViewHas('sums', fn ($sums) => (float) $sums['Paid for coming days'] === 180.0)
            ->assertViewHas('sums', fn ($sums) => (float) $sums['Waiting for payment'] === 90.0);
    }

    public function test_admin_can_edit_and_delete_a_booking(): void
    {
        $this->book(['vehicle_type' => 'Bike']);
        $id = $this->firstId();
        $this->signedInAs($this->makeUser('admin'));
        $this->get('/admin/bookings')->assertOk();
        $this->get("/admin/bookings/{$id}/edit")->assertOk()->assertSee('value="Bike" selected', false);
        $this->post("/admin/bookings/{$id}/edit", [
            'driver_name' => 'New', 'driver_phone' => '1', 'owner_name' => 'O', 'vehicle_type' => 'Bike',
            'seen' => DB::table('bookings')->value('updated_at'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('New', DB::table('bookings')->value('driver_name'));
        $this->post("/admin/bookings/{$id}/delete");
        $this->assertSame(0, DB::table('bookings')->count());
    }

    public function test_car_model_is_needed_for_cars_only_and_the_owner_sees_it(): void
    {
        $this->book(['vehicle_model' => ''])->assertSessionHasErrors('vehicle_model');
        $this->book(['vehicle_model' => '', 'vehicle_type' => 'Bike'])->assertSessionHasNoErrors();
        $this->book(['booking_slots' => ['10']])->assertSessionHasNoErrors();
        $owner = DB::table('parking_details')->value('usr_id');
        $this->signedInAs($owner)->get('/owner/dashboard')->assertSee('Car, Toyota Axio');
    }
}
