<?php

namespace App\Http\Controllers;

use App\Support\AdminLog;
use App\Support\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    /** One review per booking. Sending the form again changes it. */
    public function store(Request $request, $booking_id)
    {
        $booking = DB::table('bookings')->where('booking_id', $booking_id)->where('user_id', session('user_id'))->first();
        abort_if(! $booking || ! Booking::reviewable($booking), 404);
        $data = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:500'], ['rating.required' => 'Choose a rating.']);

        DB::table('reviews')->upsert([
            'booking_id' => $booking->booking_id, 'garage_id' => $booking->garage_id, 'rating' => $data['rating'], 'comment' => $data['comment'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ], ['booking_id'], ['rating', 'comment', 'updated_at']);

        return redirect()->route('previous-parking')->with('success', 'Thank you. Your review is on the garage’s page.');
    }

    /** For admins only; the route checks that. */
    public function destroy($id)
    {
        $review = DB::table('reviews')->where('id', $id)->first();
        abort_if(! $review, 404);
        DB::table('reviews')->where('id', $id)->delete();
        AdminLog::add("Deleted a review of garage {$review->garage_id}: {$review->rating} of 5, “{$review->comment}”");

        return back()->with('success', 'Review deleted.');
    }
}
