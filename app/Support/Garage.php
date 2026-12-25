<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Garage
{
    /** Private photos, one column each. */
    public const DOCUMENTS = ['nid_photo', 'bill_photo', 'passport_photo'];

    /** What an admin checked before approving. A change to any of these needs a new check. */
    private const CHECKED = ['division', 'area', 'location', 'latitude', 'longitude', 'nid', 'utility_bill', 'passport', 'payment_method', 'bank_details', ...self::DOCUMENTS];

    /** Whether an owner's edit changes something an admin checked, or adds photos. */
    public static function needsNewCheck(object $garage, array $columns): bool
    {
        $text = fn ($value) => is_numeric($value) && str_contains((string) $value, '.') ? (string) (float) $value : (string) $value; // The pin comes back with extra zeros.
        foreach (self::CHECKED as $field) {
            if (array_key_exists($field, $columns) && $text($columns[$field]) !== $text($garage->$field)) {
                return true;
            }
        }

        return (bool) array_diff(json_decode($columns['images'] ?? '[]', true), self::photos($garage));
    }

    /** @return array<string, ?string> */
    public static function documents(object $garage): array
    {
        return array_intersect_key((array) $garage, array_flip(self::DOCUMENTS));
    }

    /** @return list<string> */
    public static function photos(object $garage): array
    {
        return json_decode($garage->images ?? '[]', true) ?: [];
    }

    /** Removes a leaving owner's personal details and photos. The garage itself stays, because drivers' past bookings point to it. */
    public static function forgetOwner(int|string $userId): void
    {
        $garages = DB::table('parking_details')->where('usr_id', $userId)->get();
        DB::table('parking_details')->where('usr_id', $userId)
            ->update(array_fill_keys(['nid', 'utility_bill', 'passport', 'alt_name', 'alt_phone', 'payment_method', 'bank_details', 'images', ...self::DOCUMENTS], null));
        DB::afterCommit(fn () => $garages->each(fn ($garage) => Photos::delete([...array_values(self::documents($garage)), ...self::photos($garage)])));
    }

    /** Limits a garages query to the ones drivers can see and book. */
    public static function listed(Builder $query): Builder
    {
        return $query->where('approved', true)->whereIn('usr_id', DB::table('users')->select('id')->whereNull('suspended_at'));
    }

    /** The garage, if drivers can see and book it. */
    public static function findListed(int|string $id): ?object
    {
        return self::listed(DB::table('parking_details'))->where('garage_id', $id)->first();
    }

    /** Makes other changes to this garage and its bookings wait until the transaction ends. */
    public static function lock(int|string $id): ?object
    {
        return DB::table('parking_details')->where('garage_id', $id)->lockForUpdate()->first();
    }

    /**
     * Limits a garages query to the ones open at every one of these hours and, given a date, not closed or booked then.
     *
     * @param  list<int>  $hours
     */
    public static function freeAt(Builder $query, ?string $date, array $hours): Builder
    {
        foreach ($hours as $hour) {
            // The list is JSON, "[8, 9]" or in older rows '["8","9"]'. Both become ",8,9,".
            $query->whereRaw("replace(replace(replace(replace(cast(slots as text), '\"', ''), ' ', ''), '[', ','), ']', ',') like ?", ["%,{$hour},%"]);
        }
        if ($date) {
            $query->whereNotIn('garage_id', DB::table('closed_days')->select('garage_id')->where('date', $date));
            $query->whereIntegerNotInRaw('garage_id', Booking::active(DB::table('bookings'))->where('booking_date', $date)
                ->get(['garage_id', 'booked_slots'])
                ->filter(fn ($booking) => array_intersect($hours, Hours::list($booking->booked_slots)))
                ->pluck('garage_id')->unique()->all());
        }

        return $query;
    }

    public static function closedOn(int|string $garageId, string $date): bool
    {
        return DB::table('closed_days')->where('garage_id', $garageId)->where('date', $date)->exists();
    }

    /** The rent for one hour. app.js repeats this to keep the total on the booking form current. */
    public static function price(object $garage, string $date, int $hour): float
    {
        // Friday and Saturday are the weekend in Bangladesh.
        $weekend = in_array(Carbon::parse($date)->dayOfWeek, [Carbon::FRIDAY, Carbon::SATURDAY], true);
        $price = (float) (($weekend ? $garage->weekend_rent : null) ?? $garage->rent);
        $peak = $garage->peak_rent !== null && $hour >= $garage->peak_from && $hour < $garage->peak_to;

        return $peak ? max($price, (float) $garage->peak_rent) : $price;
    }

    /** @param  list<int>  $hours */
    public static function total(object $garage, string $date, array $hours): float
    {
        return round(array_sum(array_map(fn ($hour) => self::price($garage, $date, $hour), $hours)), 2);
    }

    /** "Friday and Saturday ৳100, 17:00–21:00 ৳120", or nothing when every hour costs the same. */
    public static function otherPrices(object $garage): string
    {
        return implode(', ', array_filter([
            $garage->weekend_rent !== null ? 'Friday and Saturday ৳'.($garage->weekend_rent + 0) : null,
            $garage->peak_rent !== null ? sprintf('%02d:00–%02d:00 ৳', $garage->peak_from, $garage->peak_to % 24).($garage->peak_rent + 0) : null,
        ]));
    }

    /** Average and number of reviews, by garage. */
    public static function ratings(iterable $garageIds): Collection
    {
        return DB::table('reviews')->whereIn('garage_id', $garageIds)->groupBy('garage_id')
            ->selectRaw('garage_id, avg(rating) as average, count(*) as reviews')->get()->keyBy('garage_id');
    }

    public static function reviews(int|string $garageId): Collection
    {
        return DB::table('reviews')->join('bookings', 'reviews.booking_id', '=', 'bookings.booking_id')
            ->where('reviews.garage_id', $garageId)->orderByDesc('reviews.id')->limit(20)
            ->get(['reviews.id', 'rating', 'comment', 'reviews.created_at', 'driver_name']);
    }

    /** Google Maps directions to the pin, or a search for the address when the owner has not set one. */
    public static function directions(object $garage): ?string
    {
        if ($garage->latitude !== null) {
            return "https://www.google.com/maps/dir/?api=1&destination={$garage->latitude},{$garage->longitude}";
        }

        return $garage->location
            ? 'https://www.google.com/maps/search/?api=1&query='.urlencode("{$garage->location}, ".config("parkit.areas.{$garage->area}", $garage->area).", {$garage->division}")
            : null;
    }
}
