<?php

class MyFatoorahSandbox
{
    private const API = 'https://apitest.myfatoorah.com/v3/';

    private function token(): string
    {
        $local = dirname(__DIR__, 2) . '/config/myfatoorah.local.php';
        $token = getenv('MYFATOORAH_TEST_TOKEN') ?: (is_file($local) ? require $local : '');
        return trim((string) $token);
    }

    public function configured(): bool
    {
        $https = function_exists('curl_init') || (ini_get('allow_url_fopen')
            && in_array('https', stream_get_wrappers(), true));
        return $https && $this->token() !== ''
            && $this->callback() !== null;
    }

    private function callback(): ?string
    {
        $url = getenv('MYFATOORAH_TEST_CALLBACK') ?: 'http://127.0.0.1/reservation-system/payment-return.php';
        return filter_var($url, FILTER_VALIDATE_URL)
            && preg_match('~^https?://(?:localhost|127\.0\.0\.1)(?::\d+)?/|^https://~i', $url)
            && !strpbrk($url, '?#@') ? $url : null;
    }

    // Only send guests to the hosted demo checkout.
    public static function validUrl(string $url): bool
    {
        return strlen($url) <= 2048 && filter_var($url, FILTER_VALIDATE_URL)
            && preg_match('~^https://demo\.myfatoorah\.com/~i', $url);
    }

    public function create(string $amount, string $expiry, string $reference, string $locale): array
    {
        $until = new DateTimeImmutable($expiry, new DateTimeZone('Asia/Amman'));
        $data = $this->request('payments', [
            'PaymentMethod' => 'CARD',
            'Order' => ['Amount' => (float) $amount, 'Currency' => 'JOD'],
            'PaymentExpiry' => gmdate('Y-m-d\TH:i:s\Z', $until->getTimestamp()),
            'IntegrationUrls' => ['Redirection' => $this->callback() . '?' . http_build_query([
                'ref' => $reference, 'lang' => $locale,
            ])],
        ]);
        if (!preg_match('/^[0-9]{1,64}$/D', (string) ($data['InvoiceId'] ?? ''))
            || !self::validUrl($data['PaymentURL'] ?? '')) {
            throw new RuntimeException('Invalid sandbox checkout');
        }
        return $data;
    }

    public function details(string $paymentId): array
    {
        return $this->request('payments/' . rawurlencode($paymentId));
    }

    // An invoice can have failed attempts before the successful one.
    public function successfulPayment(string $invoiceId): ?string
    {
        $data = $this->request('invoices/' . rawurlencode($invoiceId));
        foreach ($data['Transactions'] ?? [] as $transaction) {
            if (($transaction['Status'] ?? '') === 'SUCCESS') {
                return (string) $transaction['PaymentId'];
            }
        }
        return null;
    }

    private function request(string $path, ?array $body = null): array
    {
        if (!$this->configured()) {
            throw new RuntimeException('Sandbox unavailable');
        }
        $url = self::API . $path;
        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $this->token()];
        $payload = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR);
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_HTTPHEADER => $headers,
            ]);
            if ($payload !== null) {
                curl_setopt($curl, CURLOPT_POSTFIELDS, $payload);
            }
            $response = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        } else {
            // Apache and CLI can load different PHP extensions on XAMPP.
            $options = [
                'method' => $payload === null ? 'GET' : 'POST',
                'header' => $headers,
                'timeout' => 12,
                'follow_location' => 0,
                'ignore_errors' => true,
            ];
            if ($payload !== null) {
                $options['content'] = $payload;
            }
            $context = stream_context_create(['http' => $options,
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
            $response = @file_get_contents($url, false, $context);
            $status = (int) (explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
        }
        $result = json_decode((string) $response, true);
        // MyFatoorah returns this for an invoice without any transactions yet.
        if (str_starts_with($path, 'invoices/') && ($result['Message'] ?? '') === 'No invoices match this InvoiceId') {
            return [];
        }
        if ($status < 200 || $status >= 300 || ($result['IsSuccess'] ?? false) !== true
            || !is_array($result['Data'] ?? null)) {
            error_log("MyFatoorah Sandbox HTTP $status");
            throw new RuntimeException('Sandbox request failed');
        }
        return $result['Data'];
    }
}
