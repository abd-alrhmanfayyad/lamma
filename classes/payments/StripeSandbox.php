<?php

require_once __DIR__ . '/Payment.php';
require_once __DIR__ . '/../Site.php';

// The message of this exception is a language key, so the page can tell the guest what went wrong.
// The code is the HTTP status, or 0 when Stripe did not answer at all.
class StripeException extends RuntimeException
{
}

// Talks to Stripe in test mode only. Stripe calls one payment page a "Checkout Session".
class StripeSandbox
{
    private const API = 'https://api.stripe.com/v1/checkout/sessions';
    // Stripe changes its API over time. This keeps the version the code was written for.
    private const VERSION = '2026-12-16.endive';
    // Stripe needs at least 30 minutes. The extra minute covers a slow request.
    public const SESSION_MINUTES = 31;
    // Fixed rate: 1 USD = 0.709 JOD. Stripe refuses JOD for this account, so it charges in USD.
    private const JOD_PER_USD = 0.709;

    // Read the config file as text, so a typing mistake in it can never break the page or print the key.
    private function key(): string
    {
        $file = __DIR__ . '/../../config/stripe.local.php';
        return is_file($file) ? self::testKey((string) file_get_contents($file)) : '';
    }

    // Only finds test keys. A live key gives an empty result, so real money can never move.
    public static function testKey(string $text): string
    {
        return preg_match('/\b(?:sk|rkcs)_test_[A-Za-z0-9_]+/', $text, $match) ? $match[0] : '';
    }

    public function configured(): bool
    {
        return $this->key() !== '';
    }

    // Only send guests to Stripe's own payment page.
    public static function validUrl(string $url): bool
    {
        return strlen($url) <= 2048 && str_starts_with($url, 'https://checkout.stripe.com/');
    }

    // Turns a JOD amount into USD cents. For example, 15 JOD is 2116 cents.
    public static function usdCents(string $jod): int
    {
        // Mills are thousandths, so dividing by 10 gives cents.
        return (int) round(Payment::mills($jod) / self::JOD_PER_USD / 10);
    }

    // The same amount for the page: 15 JOD is "21.16".
    public static function usdText(string $jod): string
    {
        return number_format(self::usdCents($jod) / 100, 2);
    }

    // Opens a new payment page. $page holds what the guest reads there: locale, name, dates and note.
    public function create(string $reference, string $amount, array $page): array
    {
        $return = $this->returnUrl($reference, $page['locale']);
        $session = $this->request('', [
            'mode' => 'payment',
            // Cards only. Link is Stripe's own wallet and brings its own "Bank" option, so hide it.
            // Apple Pay and Google Pay can only be turned off in the Stripe Dashboard.
            'allowed_payment_method_types' => ['card'],
            'wallet_options' => ['link' => ['display' => 'never']],
            // Stripe's page cannot read our CSS, so this must match --button in assets/css/style.css.
            'branding_settings' => ['display_name' => 'Lamma', 'button_color' => '#ff922b', 'border_style' => 'rounded'],
            // Always charge in USD, not in the currency of the guest's country.
            'adaptive_pricing' => ['enabled' => 'false'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'usd',
                    'unit_amount' => self::usdCents($amount),
                    'product_data' => ['name' => $page['name'], 'description' => $page['dates']],
                ],
            ]],
            'client_reference_id' => $reference,
            'expires_at' => time() + self::SESSION_MINUTES * 60,
            'locale' => $page['locale'],
            'custom_text' => ['submit' => ['message' => $page['note']]],
            // Paying and going back use the same page. It asks Stripe what really happened.
            'success_url' => $return,
            'cancel_url' => $return,
        ]);
        if (!self::validUrl($session['url'] ?? '')) {
            throw new StripeException('payment_error');
        }
        return $session;
    }

    public function find(string $sessionId): array
    {
        return $this->request('/' . rawurlencode($sessionId));
    }

    // Closes a payment page, so nobody can pay on it. Stripe refuses when the page is not open any more.
    public function expire(string $sessionId): array
    {
        return $this->request('/' . rawurlencode($sessionId) . '/expire', []);
    }

    private function returnUrl(string $reference, string $locale): string
    {
        return Site::url('payment-return.php') . '?' . http_build_query(['ref' => $reference, 'lang' => $locale]);
    }

    // The tests replace this method, so they never call the internet.
    protected function request(string $path, ?array $fields = null): array
    {
        if (!$this->configured()) {
            throw new StripeException('payment_setup');
        }
        $curl = curl_init(self::API . $path);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key(), 'Stripe-Version: ' . self::VERSION],
        ]);
        if ($fields !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        $answer = json_decode((string) curl_exec($curl), true);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status === 200 && is_array($answer)) {
            return $answer;
        }
        // Stripe hides the key in its own messages, so they are safe to log.
        error_log("Stripe HTTP $status: " . ($answer['error']['message'] ?? curl_error($curl)));
        throw new StripeException(self::problem($status), $status);
    }

    public static function problem(int $status): string
    {
        // 401 and 403 mean the key is wrong, expired or not allowed to do this.
        return $status === 401 || $status === 403 ? 'payment_key' : 'payment_error';
    }
}
