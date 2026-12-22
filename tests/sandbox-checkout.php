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
foreach ([1, 2, 3, 4, 5] as $id) {
    $pdo->prepare("INSERT INTO reservations
        (id,user_id,booking_option_id,start_datetime,end_datetime,guests_count,total_price,deposit_amount,payment_type,expires_at)
        VALUES (?,1,1,?,?,1,99.999,10.125,'full',?)")->execute([$id,
            $now->modify('+1 day')->format('Y-m-d H:i:s'), $now->modify('+2 days')->format('Y-m-d H:i:s'),
            $now->modify('+10 minutes')->format('Y-m-d H:i:s')]);
}
$api = new class extends MyFatoorahSandbox {
    // Count invoice requests so a retry cannot quietly create a second one.
    public int $calls = 0;
    public array $data = [];
    public function configured(): bool { return true; }
    public ?string $recovered = null;
    public function successfulPayment(string $invoiceId): ?string { return $this->recovered; }
    public function create(string $amount, string $expiry, string $reference, string $locale): array
    {
        return ['InvoiceId' => (string) ++$this->calls, 'PaymentURL' => 'https://demo.myfatoorah.com/test'];
    }
    public function details(string $paymentId): array { return $this->data; }
};
$service = new SandboxCheckout($pdo, $api);
check(!MyFatoorahSandbox::validUrl('https://demo.myfatoorah.com.example.org/'), 'reject external redirect');
check($service->start(1, 2, 'full', 'en') === 'payment_unavailable', 'ownership');
check($service->start(1, 1, 'other', 'en') === 'payment_invalid', 'invalid option');
foreach ([1 => 'deposit', 2 => 'full', 3 => 'full', 4 => 'deposit'] as $id => $type) {
    $url = $service->start($id, 1, $type, 'ar');
    check(MyFatoorahSandbox::validUrl($url) && $url === $service->start($id, 1, $type, 'en')
        && $api->calls === $id, "single invoice $id");
    $row = $service->find($id) + ['user_id' => 1];
    $pid = "000$id";
    $api->data = ['Invoice' => ['Id' => "$id", 'Status' => 'PAID'],
        'Transaction' => ['PaymentId' => $pid, 'Status' => 'SUCCESS'],
        'Amount' => ['DisplayCurrency' => 'JOD', 'ValueInDisplayCurrency' => $type === 'full' ? '99.999' : '10.125']];
    if ($id === 1) {
        foreach ([['Invoice','Id','2'], ['Transaction','PaymentId','1'], ['Amount','DisplayCurrency','KWD'],
            ['Amount','ValueInDisplayCurrency','10.126'], ['Invoice','Status','PENDING'], ['Transaction','Status','FAILED']] as [$group,$key,$bad]) {
            $original = $api->data[$group][$key];
            $api->data[$group][$key] = $bad;
            check($service->verify($row, $pid) !== 'payment_confirmed', "reject $key $bad");
            $api->data[$group][$key] = $original;
        }
    }
    if ($id >= 3) {
        $pdo->exec($id === 3 ? "UPDATE reservations SET status='cancelled' WHERE id=3"
            : "UPDATE reservations SET expires_at='2020-01-01' WHERE id=4");
        $api->data['Transaction']['Status'] = 'FAILED';
        check($service->verify($row, $pid) === 'payment_declined'
            && !$pdo->query("SELECT 1 FROM sandbox_payment_reviews WHERE reservation_id = $id")->fetchColumn(),
            "failed payment excluded from review $id");
        $api->data['Transaction']['Status'] = 'SUCCESS';
        check($service->verify($row, $pid) === 'payment_review'
            && $service->verify($row, $pid) === 'payment_review', "closed hold $id with replay");
        continue;
    }
    if ($id === 2) {
        $api->recovered = $pid;
        check($service->start($id, 1, $type, 'en') === 'payment_confirmed', 'recover lost redirect');
        $api->recovered = null;
    }
    check($service->verify($row, $pid) === 'payment_confirmed'
        && $service->verify($row, $pid) === 'payment_confirmed', "$type with replay");
}
check($pdo->query("SELECT COUNT(*) FROM payments WHERE payment_status='paid' AND payment_method='mock'")->fetchColumn() == 2
    && $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() == 4
    && $pdo->query("SELECT COUNT(*) FROM reservations WHERE status='confirmed'")->fetchColumn() == 2, 'no duplicate entries');
check($pdo->query('SELECT payment_id FROM sandbox_payment_reviews ORDER BY reservation_id')->fetchAll(PDO::FETCH_COLUMN)
    === ['0003', '0004'], 'only verified late payments recorded once');

$pdo->exec("INSERT INTO sandbox_checkouts (reservation_id, reference, payment_type, amount)
    VALUES (5, REPEAT('a',32), 'deposit', 10.125)");
check($service->start(5, 1, 'full', 'en') === 'payment_preparing' && $api->calls === 4, 'creation in progress');
$pdo->exec('UPDATE sandbox_checkouts SET created_at = NOW() - INTERVAL 2 MINUTE WHERE reservation_id = 5');
check(MyFatoorahSandbox::validUrl($service->start(5, 1, 'full', 'en'))
    && $service->find(5)['amount'] === '99.999' && $api->calls === 5, 'switch type after stalled creation');
check($service->start(5, 1, 'deposit', 'en') === 'payment_invalid', 'published invoice keeps type');

// Shadow the permanent ledger view with receipts from the temporary payments table.
$pdo->exec("CREATE TEMPORARY TABLE payment_ledger AS SELECT reservation_id, id AS payment_id, 0 AS adjustment_id,
    amount, currency, payment_method, paid_at, 'payment' AS entry_type, NULL AS corrected_amount FROM payments");
$guest = new GuestReservation($pdo);
$host = new HostReservation($pdo);
foreach ([1 => '89.874', 2 => '0.000', 3 => '0.000', 4 => '0.000', 5 => '99.999'] as $id => $expected) {
    $guestRow = $guest->findForUser($id, 1, clock: $now);
    $hostRow = $host->findForOwner(2, $id, $now);
    check($guestRow['remaining_amount'] === $expected && Payment::mills($hostRow['remaining_amount']) === Payment::mills($expected),
        "guest and host balance $id");
}
$deadline = $now->modify('+10 minutes');
check($guest->findForUser(5, 1, clock: $deadline)['remaining_amount'] === '0.000'
    && Payment::mills($host->findForOwner(2, 5, $deadline)['remaining_amount']) === 0,
    'balance clears exactly at hold deadline');
