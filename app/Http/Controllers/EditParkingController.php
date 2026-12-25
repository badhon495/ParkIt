<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveParkingRequest;
use App\Support\AdminLog;
use App\Support\Booking;
use App\Support\Garage;
use App\Support\Photos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EditParkingController extends Controller
{
    public function edit($garage_id)
    {
        $garage = $this->findGarage($garage_id);
        $owner = DB::table('users')->select('name', 'phone', 'email')->where('id', $garage->usr_id)->first();

        return view('edit_parking', [...compact('garage', 'owner'), 'reviews' => Garage::reviews($garage_id)]);
    }

    public function update(SaveParkingRequest $request, $garage_id)
    {
        $garage = $this->findGarage($garage_id);
        $columns = $request->columns(json_decode($garage->images ?? '[]', true));

        $recheck = false;
        if (session('user_type') !== 'admin') {
            $columns['rejected_reason'] = null; // An owner who was turned down has made changes, so it goes back to waiting.
            if ($recheck = $garage->approved && Garage::needsNewCheck($garage, $columns)) {
                $columns['approved'] = false;
            }
        }
        DB::table('parking_details')->where('garage_id', $garage_id)->update($columns);
        AdminLog::add("Edited garage {$garage_id}: ".AdminLog::changes($garage, $columns));

        // A replaced identity document has no further use.
        Photos::delete(array_intersect_key(Garage::documents($garage), $columns));

        return redirect()->route($this->listRoute())->with('success', $recheck
            ? 'Garage saved. We check these changes first, so drivers cannot find it until we approve them. Bookings already made still stand.'
            : 'Garage saved.');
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
        AdminLog::add("Deleted photos of garage {$garage_id}");

        return back()->with('success', 'Photos deleted.');
    }

    /** For admins only; the route checks that. */
    public function approve($garage_id)
    {
        abort_if(! DB::table('parking_details')->where('garage_id', $garage_id)->update(['approved' => true, 'rejected_reason' => null]), 404);
        AdminLog::add("Approved garage {$garage_id}");

        return redirect()->route('admin.parking')->with('success', "Garage {$garage_id} approved. Drivers can book it now.");
    }

    /** Turns a garage down, or takes an approved one off the site. Bookings already made stay. For admins only. */
    public function reject(Request $request, $garage_id)
    {
        $reason = $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'Tell the owner what to change.'])['reason'];
        abort_if(! DB::table('parking_details')->where('garage_id', $garage_id)->update(['approved' => false, 'rejected_reason' => $reason]), 404);
        AdminLog::add("Turned down garage {$garage_id}: {$reason}");

        return redirect()->route('admin.parking')->with('success', "Garage {$garage_id} turned down. The owner can see your reason.");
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
            if (Booking::owed([$garage_id])) {
                return false;
            }
            DB::table('bookings')->where('garage_id', $garage_id)->delete();

            return DB::table('parking_details')->where('garage_id', $garage_id)->delete();
        }, 5);
        if (! $deleted) {
            return back()->with('error', session('user_type') === 'admin'
                ? 'This garage has upcoming bookings, a refund to send, or earnings the owner has not been sent. Settle those first. To stop new bookings now, take it off the site.'
                : 'Drivers have booked upcoming hours here, a refund is due, or we have not sent you all your earnings yet. You can delete this garage once that is settled.');
        }

        AdminLog::add("Deleted garage {$garage_id} and its bookings");
        Photos::delete(json_decode($garage->images ?? '[]', true));
        Photos::delete(Garage::documents($garage));

        return redirect()->route($this->listRoute())->with('success', 'Garage and its bookings deleted.');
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
