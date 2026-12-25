<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GarageTest extends TestCase
{
    use RefreshDatabase;

    private int $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->owner = $this->makeUser('owner');
    }

    private function form(array $changes = []): array
    {
        return [
            'division' => 'Dhaka', 'area' => 'badda', 'address' => 'House 9', 'cc_camera' => '1', 'guard' => '0',
            'indoor' => 'indoor', 'slots' => ['9', '8'], 'place_type' => 'market', 'rent' => '80',
            'nid' => '123', 'customer_id' => '456', 'payment_method' => 'BKash',
            ...$changes,
        ];
    }

    /** A real 1x1 PNG, so the test does not need the GD extension. */
    private function photo(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));
    }

    public function test_listing_keeps_identity_photos_off_the_public_disk(): void
    {
        $this->signedInAs($this->owner)->post('/register-parking', $this->form([
            'nid_photo' => $this->photo('nid.png'),
            'bill_photo' => $this->photo('bill.png'),
            'garage_photos' => [$this->photo('a.png')],
        ]))->assertSessionHasNoErrors()->assertRedirect('/your-parking');

        $garage = DB::table('parking_details')->first();
        Storage::disk('local')->assertExists([$garage->nid_photo, $garage->bill_photo]);
        $this->assertSame(json_decode($garage->images), Storage::disk('public')->allFiles());
        $this->assertSame('[8,9]', $garage->slots);
        $this->get('/your-parking')->assertOk()->assertSee('08:00–10:00');
    }

    public function test_listing_requires_documents_and_real_hours(): void
    {
        $this->signedInAs($this->owner)->post('/register-parking', $this->form(['slots' => ['<b>']]))
            ->assertSessionHasErrors(['nid_photo', 'bill_photo', 'slots.0']);
    }

    public function test_owner_and_admin_can_edit_but_others_cannot(): void
    {
        $id = $this->makeGarage($this->owner);
        $this->signedInAs($this->makeUser('owner'))->get("/edit-parking/{$id}")->assertNotFound();
        $this->post("/edit-parking/{$id}", $this->form())->assertNotFound();
        $this->post("/edit-parking/{$id}/delete")->assertNotFound();

        $this->signedInAs($this->owner)->get("/edit-parking/{$id}")->assertOk();
        $this->post("/edit-parking/{$id}", $this->form(['rent' => '55']))->assertRedirect('/your-parking');
        $this->assertEquals(55, DB::table('parking_details')->value('rent'));

        $this->signedInAs($this->makeUser('admin'))->get("/admin/edit-parking/{$id}")->assertRedirect("/edit-parking/{$id}");
        $this->get("/edit-parking/{$id}")->assertOk();
        $this->post("/edit-parking/{$id}", $this->form())->assertRedirect('/admin/parking');
        $this->get('/admin/parking')->assertOk();
    }

    public function test_photo_delete_ignores_paths_the_garage_does_not_hold(): void
    {
        Storage::disk('public')->put('uploads/garage_photos/mine.png', 'x');
        Storage::disk('public')->put('uploads/garage_photos/other.png', 'x');
        $id = $this->makeGarage($this->owner, ['images' => json_encode(['uploads/garage_photos/mine.png'])]);

        $this->signedInAs($this->owner)->post("/edit-parking/{$id}/remove-images", [
            'images' => ['uploads/garage_photos/other.png', '../../../.env'],
        ])->assertSessionHas('error');
        Storage::disk('public')->assertExists('uploads/garage_photos/other.png');

        $this->post("/edit-parking/{$id}/remove-images", ['images' => ['uploads/garage_photos/mine.png']]);
        Storage::disk('public')->assertMissing('uploads/garage_photos/mine.png');
        $this->assertNull(DB::table('parking_details')->value('images'));
    }

    public function test_search_filters_price_gap_and_closed_accounts(): void
    {
        $this->makeGarage($this->owner, ['rent' => 450]);
        $this->makeGarage($this->owner, ['rent' => 500, 'area' => 'adabor', 'guard' => true]);
        $this->makeGarage(null, ['rent' => 450]);

        $count = fn (int $n) => fn ($garages) => $garages->total() === $n;
        $this->get('/find-parking')->assertOk()->assertViewHas('garages', $count(2));
        $this->get('/find-parking?price_range=3')->assertViewHas('garages', $count(1));
        $this->get('/find-parking?price_range=5')->assertViewHas('garages', $count(1));
        $this->get('/find-parking?guard=1&area=adabor')->assertViewHas('garages', $count(1));
        $this->get('/find-parking?area[]=x&price_range=99')->assertOk();
        $this->get('/')->assertOk();
    }

    public function test_address_is_optional(): void
    {
        $owner = $this->makeUser('owner');
        $this->signedInAs($owner)->post('/register-parking', $this->form(['address' => '', 'nid_photo' => $this->photo('nid.png'), 'bill_photo' => $this->photo('bill.png')]))->assertSessionHasNoErrors();
        $garage = DB::table('parking_details')->where('usr_id', $owner)->value('garage_id');
        $this->get('/your-parking')->assertOk()->assertDontSee("Garage {$garage},");
        DB::table('parking_details')->update(['approved' => true]);
        $this->get("/booking-details/{$garage}")->assertOk()->assertSee('Not given');
    }

    public function test_a_garage_never_has_more_than_eight_photos(): void
    {
        $id = $this->makeGarage($this->owner, ['images' => json_encode(array_map(fn ($n) => "uploads/garage_photos/{$n}.png", range(1, 8)))]);
        $this->signedInAs($this->owner)->post("/edit-parking/{$id}", $this->form(['garage_photos' => [$this->photo('new.png')]]))->assertSessionHasErrors('garage_photos');
        $this->post("/edit-parking/{$id}", $this->form(['garage_photos' => []]))->assertSessionHasNoErrors();
    }
}
