<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private int $driver;

    private int $garage;

    private int $booking;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.sslcommerz' => ['store_id' => 'shop', 'store_password' => 'secret', 'sandbox' => true], 'app.url' => 'https://parkit.example']);
        $this->driver = $this->makeUser();
        $this->garage = $this->makeGarage($this->makeUser('owner'));
        $this->booking = $this->makeBooking();
    }

    private function makeBooking(): int
    {
        return DB::table('bookings')->insertGetId([
            'garage_id' => $this->garage, 'user_id' => $this->driver, 'booked_slots' => '[8,9]', 'total_cost' => 200,
            'trxn' => '', 'booking_date' => today()->addDay()->toDateString(), 'created_at' => now(),
        ], 'booking_id');
    }

    private function row(): object
    {
        return DB::table('bookings')->where('booking_id', $this->booking)->first();
    }

    /** Starts a checkout and returns the reference sent to the gateway. */
    private function startCheckout(): string
    {
        Http::fake(['*/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay'])]);
        $this->signedInAs($this->driver)->post("/payment/{$this->booking}")->assertRedirect('https://sandbox.sslcommerz.com/pay');

        return Http::recorded()->last()[0]['tran_id'];
    }

    private function gatewaySays(string $reference, array $changes = []): void
    {
        Http::swap(new Factory);
        Http::fake(['*/validationserverAPI.php*' => Http::response([
            'status' => 'VALID', 'tran_id' => $reference, 'bank_tran_id' => 'BANK1',
            'currency_type' => 'BDT', 'currency_amount' => '200.00', ...$changes,
        ])]);
    }

    public function test_checkout_sends_the_booking_price_and_public_addresses(): void
    {
        $reference = $this->startCheckout();
        $sent = Http::recorded()->last()[0];
        $this->assertSame('200.00', $sent['total_amount']);
        $this->assertSame("https://parkit.example/payment/{$this->booking}/return", $sent['success_url']);
        $this->assertLessThanOrEqual(30, strlen($reference));
    }

    public function test_verified_payment_confirms_the_booking_without_touching_the_session(): void
    {
        $this->gatewaySays($this->startCheckout());
        $response = $this->post("/payment/{$this->booking}/return", ['val_id' => 'v1']);
        $response->assertStatus(303)->assertRedirect("/order-confirmation/{$this->booking}");
        $this->assertSame([], $response->headers->getCookies());
        $this->assertSame('BANK1', $this->row()->trxn);

        $this->post('/payment/ipn', ['val_id' => 'v1'])->assertOk(); // The same payment, reported again.
        $this->assertNull($this->row()->refund_ref);
        $this->signedInAs($this->driver)->get("/order-confirmation/{$this->booking}")->assertSee('Booking confirmed');
    }

    public function test_payments_that_do_not_check_out_are_ignored(): void
    {
        $reference = $this->startCheckout();
        foreach ([
            ['status' => 'INVALID_TRANSACTION'],
            ['status' => 'FAILED'],
            ['currency_amount' => '10.00'],
            ['currency_type' => 'USD'],
            ['tran_id' => $this->booking.'-abcdef-0000000000'], // not signed by this site
        ] as $changes) {
            $this->gatewaySays($reference, $changes);
            $this->post('/payment/ipn', ['val_id' => 'v1', 'status' => 'VALID'])->assertOk()->assertSee('Ignored');
        }
        $this->post("/payment/{$this->booking}/return", ['status' => 'FAILED'])->assertRedirect("/order-confirmation/{$this->booking}?payment=unpaid");
        $this->assertSame('', $this->row()->trxn);
    }

    public function test_an_unreachable_gateway_is_not_reported_as_a_failed_payment(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->post("/payment/{$this->booking}/return", ['val_id' => 'v1'])->assertRedirect("/order-confirmation/{$this->booking}?payment=checking");
        $this->signedInAs($this->driver)->post("/payment/{$this->booking}")->assertSessionHas('error');
        $this->assertSame('', $this->row()->trxn);
    }

    public function test_payment_after_the_hours_were_rebooked_is_kept_for_refund(): void
    {
        $reference = $this->startCheckout();
        $this->travel(31)->minutes();
        $this->makeBooking();
        $this->gatewaySays($reference);
        $this->post('/payment/ipn', ['val_id' => 'v1'])->assertOk();
        $this->assertSame('', $this->row()->trxn);
        $this->assertSame('BANK1', $this->row()->refund_ref);
        $this->signedInAs($this->driver)->get("/order-confirmation/{$this->booking}")->assertSee('We owe you a refund');
        $this->get('/previous-parking')->assertSee('Refund due');
        $this->signedInAs($this->makeUser('admin'))->get('/admin/bookings')->assertSee('Refund due: BANK1');
    }

    public function test_drivers_cannot_mark_a_booking_paid_or_pay_for_others(): void
    {
        $this->signedInAs($this->driver)->post("/order-confirmation/{$this->booking}", ['trxn' => 'fake'])->assertNotFound();
        $this->signedInAs($this->makeUser())->post("/payment/{$this->booking}")->assertNotFound();
        $this->assertSame('', $this->row()->trxn);
    }
}
