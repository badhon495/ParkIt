<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class SslCommerz
{
    public static function enabled(): bool
    {
        return config('services.sslcommerz.store_id') && config('services.sslcommerz.store_password');
    }

    /** Opens a checkout for the booking and returns its page address, or null if the gateway refuses. */
    public static function checkoutUrl(object $booking, object $user): ?string
    {
        $response = Http::asForm()->timeout(20)->post(self::url('/gwprocess/v4/api.php'), [
            ...self::credentials(),
            'total_amount' => number_format($booking->total_cost, 2, '.', ''),
            'currency' => 'BDT',
            'tran_id' => self::reference($booking->booking_id),
            'success_url' => self::callback('payment.return', $booking->booking_id),
            'fail_url' => self::callback('payment.return', $booking->booking_id),
            'cancel_url' => self::callback('payment.return', $booking->booking_id),
            'ipn_url' => self::callback('payment.ipn'),
            'cus_name' => mb_substr($user->name, 0, 50),
            // The gateway fails on more than 50 characters. It only mails its receipt here.
            'cus_email' => strlen($user->email) > 50 ? config('mail.from.address') : $user->email,
            'cus_phone' => $user->phone ?: config('parkit.support_phone'),
            // The gateway insists on an address and we do not ask drivers for one, so it gets the garage's city.
            'cus_add1' => $booking->division,
            'cus_city' => $booking->division,
            'cus_postcode' => '1000',
            'cus_country' => 'Bangladesh',
            'shipping_method' => 'NO',
            'num_of_item' => 1,
            'product_name' => "Parking booking {$booking->booking_id}",
            'product_category' => 'Parking',
            'product_profile' => 'general',
        ])->throw();

        if (! $response->json('GatewayPageURL')) {
            report(new \RuntimeException('SSLCommerz refused the checkout: '.$response->json('failedreason')));
        }

        return $response->json('GatewayPageURL') ?: null;
    }

    /**
     * Asks the gateway itself about a payment. The browser delivers val_id, so nothing sent with it is trusted.
     *
     * @return array{booking_id: int, amount: float, bank_id: string, risky: bool}|null
     */
    public static function verify(string $valId): ?array
    {
        $payment = Http::timeout(20)->get(self::url('/validator/api/validationserverAPI.php'), [
            ...self::credentials(),
            'val_id' => $valId,
            'v' => 1,
            'format' => 'json',
        ])->throw()->json();

        $bookingId = (int) ($payment['tran_id'] ?? 0);
        $genuine = in_array($payment['status'] ?? null, ['VALID', 'VALIDATED'], true)
            && ($payment['currency_type'] ?? null) === 'BDT'
            && hash_equals(self::signature($bookingId), substr($payment['tran_id'], -10));

        return $genuine ? [
            'booking_id' => $bookingId,
            'amount' => (float) $payment['currency_amount'],
            'risky' => ($payment['risk_level'] ?? '0') == '1',
            'bank_id' => ($payment['bank_tran_id'] ?? '') ?: $payment['tran_id'],
        ] : null;
    }

    /** "12-a1b2c3-<signature>": new for every attempt, and names the booking so no lookup table is needed. */
    private static function reference(int $bookingId): string
    {
        return $bookingId.'-'.bin2hex(random_bytes(3)).'-'.self::signature($bookingId);
    }

    /** Stops a payment made on another site that shares this store (a local copy, say) from counting here. */
    private static function signature(int $bookingId): string
    {
        return substr(hash_hmac('sha256', "booking:{$bookingId}", config('app.key')), 0, 10);
    }

    private static function credentials(): array
    {
        return [
            'store_id' => config('services.sslcommerz.store_id'),
            'store_passwd' => config('services.sslcommerz.store_password'),
        ];
    }

    private static function url(string $path): string
    {
        return 'https://'.(config('services.sslcommerz.sandbox') ? 'sandbox' : 'securepay').'.sslcommerz.com'.$path;
    }

    /** Built from APP_URL: behind a proxy the request can look like http, and an http redirect would drop the POST. */
    private static function callback(string $route, ...$parameters): string
    {
        return rtrim(config('app.url'), '/').route($route, $parameters, false);
    }
}
