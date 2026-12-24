<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveParkingRequest;
use App\Support\Booking;
use App\Support\Photos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EditParkingController extends Controller
{
    public const DOCUMENTS = ['nid_photo', 'bill_photo', 'passport_photo'];

    public function edit($garage_id)
    {
        $garage = $this->findGarage($garage_id);
        $owner = DB::table('users')->select('name', 'phone', 'email')->where('id', $garage->usr_id)->first();

        return view('edit_parking', compact('garage', 'owner'));
    }

    public function update(SaveParkingRequest $request, $garage_id)
    {
        $garage = $this->findGarage($garage_id);
        $columns = $request->columns(json_decode($garage->images ?? '[]', true));

        DB::table('parking_details')->where('garage_id', $garage_id)->update($columns);

        // A replaced identity document has no further use.
        Photos::delete(array_intersect_key($this->documents($garage), $columns));

        return redirect()->route($this->listRoute())->with('success', 'Garage saved.');
    }

    public function removeImages(Request $request, $garage_id)
    {
        $garage = $this->findGarage($garage_id);
        $images = json_decode($garage->images ?? '[]', true);

        // Only paths this garage already holds; the submitted ones are not trusted.
        $selected = array_intersect($images, array_filter((array) $request->input('images', []), 'is_string'));
        if (! $selected) {
            return back()->with('error', 'Choose at least one photo to delete.');
        }

        $remaining = array_values(array_diff($images, $selected));
        DB::table('parking_details')->where('garage_id', $garage_id)->update([
            'images' => $remaining ? json_encode($remaining) : null,
        ]);
        Photos::delete($selected);

        return back()->with('success', 'Photos deleted.');
    }

    /** For admins only; the route checks that. */
    public function approve($garage_id)
    {
        abort_if(! DB::table('parking_details')->where('garage_id', $garage_id)->update(['approved' => true]), 404);

        return redirect()->route('admin.parking')->with('success', "Garage {$garage_id} approved. Drivers can book it now.");
    }

    /** For admins only; the route checks that. */
    public function document($garage_id, string $document)
    {
        $garage = $this->findGarage($garage_id);
        $file = $garage->$document ?: $garage->{$document.'_url'};
        abort_if(! $file, 404);

        return Photos::document($file);
    }

    public function destroy($garage_id)
    {
        $garage = $this->findGarage($garage_id);
        $deleted = DB::transaction(function () use ($garage_id) {
            DB::table('parking_details')->where('garage_id', $garage_id)->lockForUpdate()->first(); // No booking can slip in meanwhile.
            if (session('user_type') !== 'admin' && Booking::owed([$garage_id])) {
                return false;
            }
            DB::table('bookings')->where('garage_id', $garage_id)->delete();

            return DB::table('parking_details')->where('garage_id', $garage_id)->delete();
        }, 5);
        if (! $deleted) {
            return back()->with('error', 'Drivers have booked upcoming hours here or are owed a refund. You can delete this garage once that is settled.');
        }

        Photos::delete(json_decode($garage->images ?? '[]', true));
        Photos::delete($this->documents($garage));

        return redirect()->route($this->listRoute())->with('success', 'Garage and its bookings deleted.');
    }

    /** Every stored identity document. The first version of the site kept them in columns ending in _url. */
    private function documents(object $garage): array
    {
        $columns = [...self::DOCUMENTS, ...array_map(fn ($document) => $document.'_url', self::DOCUMENTS)];

        return array_intersect_key((array) $garage, array_flip($columns));
    }

    private function findGarage($garage_id): object
    {
        $garage = DB::table('parking_details')
            ->where('garage_id', $garage_id)
            ->when(session('user_type') !== 'admin', fn ($query) => $query->where('usr_id', session('user_id')))
            ->first();
        abort_if(! $garage, 404);

        return $garage;
    }

    private function listRoute(): string
    {
        return session('user_type') === 'admin' ? 'admin.parking' : 'your-parking';
    }
}
