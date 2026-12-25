<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** An unpaid booking holds its hours for a limited time. A booking with a transaction ID holds them for good. */
class Booking
{
    /** Limits a bookings query to the ones that still hold their hours. */
    public static function active(Builder $query): Builder
    {
        return $query->where(fn ($query) => $query
            ->where('bookings.trxn', '<>', '')
            ->orWhere('bookings.created_at', '>', now()->subMinutes(config('parkit.hold_minutes'))));
    }

    /** Limits a bookings query to paid ones whose day has passed, so they can no longer be cancelled. */
    public static function earned(Builder $query): Builder
    {
        return $query->where('trxn', '<>', '')->where('booking_date', '<', today()->toDateString());
    }

    /** Earned, but not yet sent to the garage owner. High-risk payments wait until an admin has checked them. */
    public static function payable(Builder $query): Builder
    {
        return self::earned($query)->whereNull('paid_out_at')->where('risky', false)->where('total_cost', '>', 0);
    }

    /** Before a driver's account goes: paid bookings stay for the owner's accounts, without the driver's details. */
    public static function forgetDriver(int|string $userId): void
    {
        $bookings = fn () => DB::table('bookings')->where('user_id', $userId);
        $bookings()->where(fn ($query) => $query->where('trxn', '')->orWhereNull('trxn'))->whereNull('refund_ref')->whereNull('refunded_ref')->delete();
        $bookings()->update([
            'driver_name' => 'Deleted account', 'owner_name' => 'Deleted account',
            'driver_phone' => null, 'owner_phone' => null, 'vehicle_model' => null, 'vehicle_details' => null, 'updated_at' => now(),
        ]);
    }

    /** When an unpaid booking releases its hours. Null once a transaction ID is saved. */
    public static function heldUntil(object $booking): ?Carbon
    {
        // Rows from before creation times were recorded count as long expired.
        return $booking->trxn ? null : Carbon::parse($booking->created_at ?? '2000-01-01')->addMinutes(config('parkit.hold_minutes'));
    }

    public static function expired(object $booking): bool
    {
        return self::heldUntil($booking)?->lessThanOrEqualTo(now()) ?? false;
    }

    /** A paid booking can be cancelled for a full refund until its first hour starts. */
    public static function cancellable(object $booking): bool
    {
        return $booking->trxn && Carbon::parse($booking->booking_date)->startOfDay()
            ->addHours(min([24, ...Hours::list($booking->booked_slots)]))->isFuture();
    }

    /** A driver can rate the garage once a paid booking is over. */
    public static function reviewable(object $booking): bool
    {
        return $booking->trxn && self::over($booking);
    }

    /** The last booked hour has ended. */
    public static function over(object $booking): bool
    {
        $lastHour = max([-1, ...Hours::list($booking->booked_slots)]);

        return Carbon::parse($booking->booking_date)->startOfDay()->addHours($lastHour + 1)->lessThanOrEqualTo(now());
    }

    /** An unpaid booking that can no longer be paid: it was cancelled, or the hold ran out and its hours are over, someone else's, or no longer offered. */
    public static function lost(object $booking): bool
    {
        if ($booking->cancelled_at || ! self::expired($booking)) {
            return (bool) $booking->cancelled_at;
        }
        $garage = Garage::listed(DB::table('parking_details'))->where('garage_id', $booking->garage_id)->first();

        return self::over($booking) || self::rebooked($booking) || ! $garage
            || Garage::closedOn($booking->garage_id, substr($booking->booking_date, 0, 10))
            || array_diff(Hours::list($booking->booked_slots), Hours::list($garage->slots));
    }

    /** Whether another booking now holds one of its hours. */
    public static function rebooked(object $booking): bool
    {
        return (bool) array_intersect(
            Hours::list($booking->booked_slots),
            self::takenHours($booking->garage_id, substr($booking->booking_date, 0, 10), $booking->booking_id)
        );
    }

    /** Whether drivers hold hours today or later at these garages or are owed a refund, or the owner is still owed money. An unpaid hold counts: they may be paying now. */
    public static function owed(mixed $garageIds): bool
    {
        return DB::table('bookings')->whereIn('garage_id', $garageIds)->where(fn ($query) => $query
            ->whereNotNull('refund_ref')
            ->orWhere(fn ($query) => self::earned($query)->whereNull('paid_out_at')->where('total_cost', '>', 0))
            ->orWhere(fn ($query) => self::active($query)->where('booking_date', '>=', today()->toDateString())))->exists();
    }

    /** Payment references are kept as "A, B", because one booking can collect several. */
    public static function addReference(?string $references, string $new): string
    {
        return $references ? "{$references}, {$new}" : $new;
    }

    /** @return list<int> */
    public static function takenHours(int|string $garageId, string $date, int|string|null $except = null): array
    {
        return self::active(DB::table('bookings'))
            ->where('garage_id', $garageId)
            ->whereDate('booking_date', $date)
            ->when($except, fn ($query) => $query->where('booking_id', '<>', $except))
            ->pluck('booked_slots')
            ->flatMap(fn ($slots) => Hours::list($slots))
            ->all();
    }
}
