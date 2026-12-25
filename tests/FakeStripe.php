<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/payments/StripeSandbox.php';

// A fake Stripe. It keeps the payment pages in memory, so no test calls the internet.
class FakeStripe extends StripeSandbox
{
    public array $sessions = [];
    public array $fields = [];
    public bool $ready = true;
    public ?string $failure = null;
    // Runs before each answer, so a test can do something while Lamma is waiting for Stripe.
    public ?Closure $whileWaiting = null;

    public function configured(): bool
    {
        return $this->ready;
    }

    protected function request(string $path, ?array $fields = null): array
    {
        if ($this->whileWaiting) {
            ($this->whileWaiting)($path);
        }
        if ($this->failure) {
            throw new StripeException($this->failure);
        }
        if ($path !== '') {
            $id = explode('/', $path)[1];
            $session = $this->sessions[$id] ?? throw new StripeException('payment_error', 404);
            return $fields === null ? $session : $this->expired($session);
        }
        // Real ids are longer than the 64 characters the old column could hold.
        $id = 'cs_test_' . str_pad((string) (count($this->sessions) + 1), 60, 'aB', STR_PAD_LEFT);
        $this->fields = $fields;
        return $this->sessions[$id] = [
            'id' => $id, 'url' => "https://checkout.stripe.com/c/pay/$id#code", 'livemode' => false,
            'status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null,
            'amount_total' => $fields['line_items'][0]['price_data']['unit_amount'],
            'currency' => $fields['line_items'][0]['price_data']['currency'],
            'client_reference_id' => $fields['client_reference_id'],
        ];
    }

    // Stripe closes only an open page.
    private function expired(array $session): array
    {
        if ($session['status'] !== 'open') {
            throw new StripeException('payment_error', 400);
        }
        $this->change($session['id'], ['status' => 'expired']);
        return $this->sessions[$session['id']];
    }

    public function change(string $id, array $values): void
    {
        $this->sessions[$id] = $values + $this->sessions[$id];
    }

    public function pay(string $id, string $payment): void
    {
        $this->change($id, ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => $payment]);
    }
}
