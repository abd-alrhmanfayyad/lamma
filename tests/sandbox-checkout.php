<?php
// Keep the previous CLI command working while using the isolated test database.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!isset($testConnection)) {
    require __DIR__ . '/run.php';
    return;
}
require_once __DIR__ . '/../classes/payments/SandboxCheckout.php';
require_once __DIR__ . '/../classes/reservations/HostReservation.php';
require_once __DIR__ . '/../classes/reservations/GuestReservation.php';

require_once __DIR__ . '/check.php';

$pdo = $testConnection;
foreach (['payments', 'reservations', 'notifications', 'sandbox_checkouts', 'sandbox_payment_reviews',
    'payment_adjustments', 'property_images', 'reservation_property_snapshots', 'users'] as $table) {
    $pdo->exec("CREATE TEMPORARY TABLE fixture LIKE $table");
    $pdo->exec("ALTER TABLE fixture RENAME TO $table");
}
$pdo->exec('CREATE TEMPORARY TABLE properties (id INT PRIMARY KEY, owner_id INT, name_ar TEXT, name_en TEXT,
    city_ar TEXT, city_en TEXT, approval_status TEXT, is_active INT)');
$pdo->exec('CREATE TEMPORARY TABLE booking_options (id INT PRIMARY KEY, property_id INT, booking_type TEXT)');
$pdo->exec('INSERT INTO properties (id,owner_id) VALUES (1, 2)');
$pdo->exec("INSERT INTO booking_options VALUES (1, 1, 'day_use')");
$now = Property::bookingClock();
foreach ([1, 2, 3, 4, 5, 6] as $id) {
    $pdo->prepare("INSERT INTO reservations
        (id,user_id,booking_option_id,start_datetime,end_datetime,guests_count,total_price,deposit_amount,payment_type,expires_at)
        VALUES (?,1,1,?,?,1,99.990,10.120,'full',?)")->execute([$id,
            $now->modify('+1 day')->format('Y-m-d H:i:s'), $now->modify('+2 days')->format('Y-m-d H:i:s'),
            $now->modify('+10 minutes')->format('Y-m-d H:i:s')]);
}
// A fake Stripe. It keeps the payment pages in memory, so no test calls the internet.
$stripe = new class extends StripeSandbox {
    public array $sessions = [];
    public array $fields = [];
    public bool $ready = true;
    public ?string $failure = null;

    public function configured(): bool
    {
        return $this->ready;
    }

    protected function request(string $path, ?array $fields = null): array
    {
        if ($this->failure) {
            throw new StripeException($this->failure);
        }
        if ($fields === null) {
            return $this->sessions[substr($path, 1)];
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

    public function change(string $id, array $values): void
    {
        $this->sessions[$id] = $values + $this->sessions[$id];
    }
};
$service = new SandboxCheckout($pdo, $stripe);
$page = ['locale' => 'ar', 'name' => 'دار', 'dates' => '2030-01-01 10:00', 'note' => 'Held until %s'];
$paid = static fn (int $id): array => ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => "pi_$id"];
$count = static fn (string $sql): int => (int) $pdo->query("SELECT COUNT(*) FROM $sql")->fetchColumn();

// Only test keys and Stripe's own page are accepted.
check(StripeSandbox::testKey("<?php return 'sk_test_abc123';") === 'sk_test_abc123'
    && StripeSandbox::testKey("<?php return 'rkcs_test_abc123';") === 'rkcs_test_abc123', 'accept test keys');
foreach (['sk_live_abc123', 'rk_live_abc123', 'pk_test_abc123', 'PASTE-YOUR-TEST-KEY-HERE', ''] as $key) {
    check(StripeSandbox::testKey("<?php return '$key';") === '', "refuse key '$key'");
}
check(StripeSandbox::testKey(file_get_contents(__DIR__ . '/../config/stripe.example.php')) === '', 'no key in the example file');
check(!StripeSandbox::validUrl('https://checkout.stripe.com.example.org/') && !StripeSandbox::validUrl('payment_error'),
    'reject external redirect');
check(StripeSandbox::problem(401) === 'payment_key' && StripeSandbox::problem(403) === 'payment_key'
    && StripeSandbox::problem(400) === 'payment_error' && StripeSandbox::problem(500) === 'payment_error',
    'a refused key has its own message');
// The fixed rate: 1 USD = 0.709 JOD, rounded to the nearest cent.
foreach (['15' => 2116, '15.000' => 2116, '0.709' => 100, '10.120' => 1427, '25.500' => 3597, '99.990' => 14103, '9999999.990' => 1410437234] as $jod => $cents) {
    check(StripeSandbox::usdCents((string) $jod) === $cents, "$jod JOD is $cents cents");
}
check(StripeSandbox::usdText('15.000') === '21.16' && StripeSandbox::usdText('709.000') === '1,000.00', 'USD text on the payment page');
check(StripeSandbox::SESSION_MINUTES > 30 && Reservation::HOLD_MINUTES > StripeSandbox::SESSION_MINUTES,
    'a new hold lasts longer than the payment page');

$stripe->ready = false;
check($service->start(1, 1, 'full', $page) === 'payment_setup', 'missing key gives a message');
$stripe->ready = true;
check($service->start(1, 2, 'full', $page) === 'payment_unavailable', 'ownership');
check($service->start(1, 1, 'other', $page) === 'payment_invalid', 'invalid option');
$stripe->failure = 'payment_key';
try {
    $service->start(1, 1, 'deposit', $page);
    throw new RuntimeException('An expired key was ignored');
} catch (StripeException $error) {
    check($error->getMessage() === 'payment_key' && $service->find(1) === null, 'an expired key leaves nothing behind');
}
$stripe->failure = null;

// What we send to Stripe.
$url = $service->start(1, 1, 'deposit', $page);
$first = $service->find(1);
$sent = $stripe->fields;
$minutes = ($sent['expires_at'] - time()) / 60;
check(StripeSandbox::validUrl($url) && strlen($first['invoice_id']) === 68, 'a long session id is saved');
$price = $sent['line_items'][0]['price_data'];
check($price['currency'] === 'usd' && $price['unit_amount'] === 1427 && $first['amount'] === '10.120',
    'Stripe gets 1427 cents and Lamma keeps 10.120 JOD');
check($price['product_data'] === ['name' => 'دار', 'description' => '2030-01-01 10:00'], 'the item shows the property and dates');
check($sent['branding_settings']['display_name'] === 'Lamma' && $sent['branding_settings']['border_style'] === 'rounded',
    'the payment page has our name and rounded corners');
check($sent['allowed_payment_method_types'] === ['card'] && $sent['wallet_options']['link']['display'] === 'never',
    'cards only, without Link');
check($minutes > 30 && $minutes <= 31, 'the payment page closes after 31 minutes');
check($sent['client_reference_id'] === $first['reference'] && $sent['success_url'] === $sent['cancel_url']
    && $sent['success_url'] === Site::url('payment-return.php') . "?ref={$first['reference']}&lang=ar",
    'paying and going back use the same return page');
check($sent['custom_text']['submit']['message'] === 'Held until ' . $now->modify('+10 minutes')->format('H:i'),
    'the payment page shows when the hold ends');

// Going back keeps the hold, and the guest gets the same page again.
$row = $service->findByReference($first['reference']);
$hold = $pdo->query('SELECT status, expires_at FROM reservations WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
check($service->verify($row) === 'payment_pending'
    && $pdo->query('SELECT status, expires_at FROM reservations WHERE id = 1')->fetch(PDO::FETCH_ASSOC) === $hold
    && $hold['status'] === 'pending', 'going back keeps the hold');
check($service->start(1, 1, 'deposit', $page) === $url && count($stripe->sessions) === 1, 'the open payment page is used again');
check($service->start(1, 1, 'full', $page) === 'payment_invalid', 'an open payment page keeps its type');

// A new page opens only after Stripe says the old one is closed and not paid.
$stripe->change($first['invoice_id'], ['status' => 'complete']);
check($service->start(1, 1, 'deposit', $page) === 'payment_pending' && count($stripe->sessions) === 1,
    'no new page while the old payment is being processed');
$stripe->change($first['invoice_id'], ['status' => 'expired']);
$second = $service->start(1, 1, 'deposit', $page);
$row = $service->find(1) + ['user_id' => 1];
check(StripeSandbox::validUrl($second) && $second !== $url && $row['invoice_id'] !== $first['invoice_id']
    && $row['reference'] !== $first['reference'] && count($stripe->sessions) === 2, 'an expired page is replaced');

// A paid answer must match the booking in every detail.
$stripe->change($row['invoice_id'], $paid(1));
foreach (['id' => 'cs_test_other', 'client_reference_id' => 'other', 'amount_total' => 1428, 'currency' => 'jod', 'livemode' => true] as $field => $bad) {
    $good = $stripe->sessions[$row['invoice_id']][$field];
    $stripe->change($row['invoice_id'], [$field => $bad]);
    check($service->verify($row) === 'payment_invalid' && $count('payments') === 0, "reject a wrong $field");
    $stripe->change($row['invoice_id'], [$field => $good]);
}
check($service->verify($row) === 'payment_confirmed' && $service->verify($row) === 'payment_confirmed', 'deposit with replay');
check($pdo->query('SELECT amount, currency FROM payments WHERE reservation_id = 1')->fetch(PDO::FETCH_NUM) === ['10.120', 'JOD'],
    'the USD payment is saved in JOD');

// Only payments that came through Stripe get its name.
check(PaymentLedger::methodName('mock', 'stripe-test-pi_1') === 'stripe' && PaymentLedger::methodName('mock', 'mf-test-1') === 'mock'
    && PaymentLedger::methodName('mock', null) === 'mock' && PaymentLedger::methodName('cash', null) === 'cash',
    'only Stripe payments are named Stripe');

// The guest paid and closed the tab. The next click finds the payment and opens no new page.
$service->start(2, 1, 'full', $page);
$pages = count($stripe->sessions);
$stripe->change($service->find(2)['invoice_id'], $paid(2));
check($service->start(2, 1, 'full', $page) === 'payment_confirmed' && count($stripe->sessions) === $pages,
    'an old paid page is found before a new one opens');
check($count("payments WHERE payment_status = 'paid' AND payment_method = 'mock'") === 2 && $count('notifications') === 4
    && $count("reservations WHERE status = 'confirmed'") === 2, 'no duplicate entries');

// Late payments go to review. They never confirm a booking.
foreach ([3 => "status = 'cancelled'", 4 => "expires_at = '2020-01-01'", 6 => "start_datetime = '2020-01-01'"] as $id => $closed) {
    $service->start($id, 1, 'full', $page);
    $row = $service->find($id) + ['user_id' => 1];
    $pdo->exec("UPDATE reservations SET $closed WHERE id = $id");
    $status = $pdo->query("SELECT status FROM reservations WHERE id = $id")->fetchColumn();
    check($service->verify($row) === 'payment_pending' && $count("sandbox_payment_reviews WHERE reservation_id = $id") === 0,
        "no review without a payment $id");
    $stripe->change($row['invoice_id'], $paid($id));
    check($service->verify($row) === 'payment_review' && $service->verify($row) === 'payment_review'
        && $count("sandbox_payment_reviews WHERE reservation_id = $id AND payment_id = 'pi_$id'") === 1
        && $count("payments WHERE reservation_id = $id") === 0
        && $pdo->query("SELECT status FROM reservations WHERE id = $id")->fetchColumn() === $status, "late payment $id goes to review once");
    check($service->start($id, 1, 'full', $page) === 'payment_unavailable', "closed hold $id opens no page");
}

// Two clicks at the same time, and a request that stopped in the middle.
$pages = count($stripe->sessions);
$pdo->exec("INSERT INTO sandbox_checkouts (reservation_id, reference, payment_type, amount)
    VALUES (5, REPEAT('a',32), 'deposit', 10.120)");
check($service->start(5, 1, 'full', $page) === 'payment_preparing' && count($stripe->sessions) === $pages, 'creation in progress');
$pdo->exec('UPDATE sandbox_checkouts SET created_at = NOW() - INTERVAL 2 MINUTE WHERE reservation_id = 5');
check(StripeSandbox::validUrl($service->start(5, 1, 'full', $page))
    && $service->find(5)['amount'] === '99.990' && count($stripe->sessions) === $pages + 1, 'switch type after stalled creation');

// Shadow the permanent ledger view with receipts from the temporary payments table.
$pdo->exec("CREATE TEMPORARY TABLE payment_ledger AS SELECT reservation_id, id AS payment_id, 0 AS adjustment_id,
    amount, currency, payment_method, transaction_id, paid_at, 'payment' AS entry_type, NULL AS corrected_amount FROM payments");
$guest = new GuestReservation($pdo);
$host = new HostReservation($pdo);
foreach ([1 => '89.870', 2 => '0.000', 3 => '0.000', 4 => '0.000', 5 => '99.990'] as $id => $expected) {
    $guestRow = $guest->findForUser($id, 1, clock: $now);
    $hostRow = $host->findForOwner(2, $id, $now);
    check($guestRow['remaining_amount'] === $expected && Payment::mills($hostRow['remaining_amount']) === Payment::mills($expected),
        "guest and host balance $id");
}
$receipt = $guest->findForUser(1, 1, clock: $now)['payments'][0];
check(PaymentLedger::methodName($receipt['method'], $receipt['transaction_id']) === 'stripe', 'the guest receipt says Stripe');
$deadline = $now->modify('+10 minutes');
check($guest->findForUser(5, 1, clock: $deadline)['remaining_amount'] === '0.000'
    && Payment::mills($host->findForOwner(2, 5, $deadline)['remaining_amount']) === 0,
    'balance clears exactly at hold deadline');
