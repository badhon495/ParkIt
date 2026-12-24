<?php

namespace Tests\Feature;

use App\Support\Photos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OpenIssuesTest extends TestCase
{
    use RefreshDatabase;

    private function book(int $garage, int $daysAhead)
    {
        return $this->post("/booking-details/{$garage}", [
            'booking_date' => today()->addDays($daysAhead)->toDateString(), 'booking_slots' => ['8'],
            'driver_name' => 'N', 'driver_phone' => '01711000000', 'vehicle_type' => 'Car', 'vehicle_model' => 'Axio', 'vehicle_details' => 'White',
        ]);
    }

    private function useCloudinary(): void
    {
        config(['services.cloudinary' => ['name' => 'demo', 'key' => 'key', 'secret' => 'abcd']]);
    }

    public function test_three_unpaid_bookings_at_most_until_one_is_paid_or_released(): void
    {
        $garage = $this->makeGarage($this->makeUser('owner'));
        $this->signedInAs($this->makeUser());
        foreach ([1, 2, 3] as $day) {
            $this->book($garage, $day)->assertSessionHasNoErrors();
        }
        $this->book($garage, 4)->assertSessionHasErrors('booking_slots');

        DB::table('bookings')->orderBy('booking_id')->limit(1)->update(['trxn' => 'PAID1']);
        $this->book($garage, 4)->assertSessionHasNoErrors();
        $this->book($garage, 5)->assertSessionHasErrors('booking_slots');

        $last = DB::table('bookings')->max('booking_id');
        $this->get("/order-confirmation/{$last}")->assertSee('Release these hours');
        $this->post("/release/{$last}")->assertRedirect('/previous-parking');
        $this->get("/order-confirmation/{$last}")->assertOk()->assertDontSee('Release these hours');
        $this->book($garage, 4)->assertSessionHasNoErrors(); // The released hours themselves are free.
    }

    public function test_only_your_own_unpaid_hold_can_be_released(): void
    {
        $garage = $this->makeGarage($this->makeUser('owner'));
        $driver = $this->makeUser();
        $this->signedInAs($driver);
        $this->book($garage, 1);
        $row = DB::table('bookings')->first();

        $this->signedInAs($this->makeUser())->post("/release/{$row->booking_id}");
        DB::table('bookings')->update(['trxn' => 'PAID1']);
        $this->signedInAs($driver)->post("/release/{$row->booking_id}");
        $this->assertSame($row->created_at, DB::table('bookings')->value('created_at'));
    }

    public function test_high_risk_payment_is_flagged_until_an_admin_checks_it(): void
    {
        config(['services.sslcommerz' => ['store_id' => 'shop', 'store_password' => 'secret', 'sandbox' => true]]);
        $garage = $this->makeGarage($this->makeUser('owner'));
        $this->signedInAs($this->makeUser());
        $this->book($garage, 1);
        $row = DB::table('bookings')->first();
        $signature = substr(hash_hmac('sha256', "booking:{$row->booking_id}", config('app.key')), 0, 10);
        Http::fake(['*' => Http::response(['status' => 'VALID', 'risk_level' => '1', 'currency_type' => 'BDT', 'currency_amount' => '100.00', 'tran_id' => "{$row->booking_id}-abcdef-{$signature}", 'bank_tran_id' => 'BANK1'])]);
        $this->post('/payment/ipn', ['val_id' => 'x'])->assertSee('OK');

        $this->signedInAs($this->makeUser('admin'))->get('/admin/bookings')->assertSee('High risk');
        $this->get("/admin/bookings/{$row->booking_id}/edit")->assertSee('marked high risk');
        $this->post("/admin/bookings/{$row->booking_id}/edit", ['driver_name' => 'N', 'driver_phone' => '1', 'owner_name' => 'O', 'vehicle_type' => 'Car', 'trxn' => 'BANK1', 'checked' => '1', 'seen' => DB::table('bookings')->value('updated_at')])->assertSessionHas('success');
        $this->get('/admin/bookings')->assertDontSee('High risk');
    }

    public function test_only_admins_open_identity_documents(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/a.png', 'x');
        $owner = $this->makeUser('owner');
        $garage = $this->makeGarage($owner, ['nid_photo' => 'documents/a.png', 'bill_photo_url' => 'https://res.cloudinary.com/demo/image/upload/v1/old.jpg']);

        $this->signedInAs($owner)->get("/admin/parking/{$garage}/nid_photo")->assertForbidden();
        $this->get("/edit-parking/{$garage}")->assertOk()->assertDontSee('Identity documents');

        $this->signedInAs($this->makeUser('admin'))->get("/edit-parking/{$garage}")->assertSee("/admin/parking/{$garage}/nid_photo", false);
        $this->get("/admin/parking/{$garage}/nid_photo")->assertOk();
        $this->get("/admin/parking/{$garage}/bill_photo")->assertRedirect('https://res.cloudinary.com/demo/image/upload/v1/old.jpg');
        $this->get("/admin/parking/{$garage}/passport_photo")->assertNotFound();
        $this->get("/admin/parking/{$garage}/nid")->assertNotFound();
    }

    public function test_cloudinary_photos_are_stored_shown_and_deleted(): void
    {
        $this->useCloudinary();
        Http::fake([
            '*/image/upload' => Http::response(['public_id' => 'parkit/documents/abc', 'format' => 'png', 'secure_url' => 'https://res.cloudinary.com/demo/image/upload/v12/parkit/garage_photos/abc.png']),
            '*/image/destroy' => Http::response(['result' => 'ok']),
        ]);
        $file = UploadedFile::fake()->create('a.png', 1);

        $photo = Photos::store($file, 'garage_photos');
        $this->assertSame('https://res.cloudinary.com/demo/image/upload/c_limit,w_1000,q_auto,f_auto/v12/parkit/garage_photos/abc.png', Photos::url($photo));
        $document = Photos::store($file, 'nid_photo', private: true);
        $this->assertSame('cloudinary:parkit/documents/abc.png', $document);

        parse_str(parse_url(Photos::document($document)->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame(sha1("expires_at={$query['expires_at']}&format=png&public_id=parkit/documents/abc&timestamp={$query['timestamp']}&type=privateabcd"), $query['signature']);

        Photos::delete([$photo, $document, null]);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), 'destroy') && $request['public_id'] === 'parkit/garage_photos/abc' && $request['type'] === 'upload');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), 'destroy') && $request['public_id'] === 'parkit/documents/abc' && $request['type'] === 'private');
    }

    public function test_a_failed_upload_is_a_form_error_not_a_crash(): void
    {
        $this->useCloudinary();
        Http::fake(['*' => Http::response('', 500)]);
        $this->expectException(ValidationException::class);
        Photos::store(UploadedFile::fake()->create('a.png', 1), 'nid_photo');
    }

    public function test_sign_up_is_limited_per_visitor(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->withHeader('CF-Connecting-IP', '203.0.113.1')->post('/signup')->assertRedirect();
        }
        $this->post('/signup')->assertStatus(429);
        $this->withHeader('CF-Connecting-IP', '203.0.113.2')->post('/signup')->assertRedirect();
    }

    public function test_seeding_again_keeps_the_admin_signed_in(): void
    {
        config(['parkit.admin' => ['email' => 'boss@example.test', 'password' => 'long-enough']]);
        $this->seed();
        $hash = DB::table('users')->value('password');
        $this->seed();
        $this->assertSame($hash, DB::table('users')->value('password'));
    }

    public function test_deleting_a_garage_also_deletes_its_old_public_documents(): void
    {
        $this->useCloudinary();
        Http::fake(['*' => Http::response(['result' => 'ok'])]);
        $owner = $this->makeUser('owner');
        $garage = $this->makeGarage($owner, ['nid_photo_url' => 'https://res.cloudinary.com/demo/image/upload/v1/parkit/nid_photos/old.jpg']);
        $this->signedInAs($owner)->post("/edit-parking/{$garage}/delete")->assertSessionHas('success');
        Http::assertSent(fn ($request) => $request['public_id'] === 'parkit/nid_photos/old');
    }

    public function test_area_must_be_in_the_chosen_division(): void
    {
        $this->signedInAs($this->makeUser('owner'));
        $this->post('/register-parking', ['division' => 'Chittagong', 'area' => 'badda'])->assertSessionHasErrors('area');
        $this->post('/register-parking', ['division' => 'Chittagong', 'area' => 'agrabad'])->assertSessionDoesntHaveErrors('area');
        $this->post('/register-parking', ['division' => ['x'], 'area' => 'badda'])->assertSessionHasErrors('division');
    }

    public function test_payment_return_for_an_impossible_booking_does_not_crash(): void
    {
        $this->post('/payment/0/return')->assertStatus(303);
    }
}
