<?php
// Run from the CLI after database/myfatoorah-sandbox.sql. Only temporary tables receive writes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/SandboxCheckout.php';

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
    echo "OK $label\n";
}

$pdo = (new Database())->connect();
foreach (['payments', 'reservations', 'notifications', 'sandbox_checkouts'] as $table) {
    $pdo->exec("CREATE TEMPORARY TABLE fixture LIKE $table");
    $pdo->exec("ALTER TABLE fixture RENAME TO $table");
}
$pdo->exec('CREATE TEMPORARY TABLE properties (id INT PRIMARY KEY, owner_id INT)');
$pdo->exec('CREATE TEMPORARY TABLE booking_options (id INT PRIMARY KEY, property_id INT)');
$pdo->exec('INSERT INTO properties VALUES (1, 2)');
$pdo->exec('INSERT INTO booking_options VALUES (1, 1)');
$now = Property::bookingClock();
foreach ([1, 2, 3, 4] as $id) {
    $pdo->prepare("INSERT INTO reservations
        (id,user_id,booking_option_id,start_datetime,end_datetime,guests_count,total_price,deposit_amount,payment_type,expires_at)
        VALUES (?,1,1,?,?,1,99.999,10.125,'full',?)")->execute([$id,
            $now->modify('+1 day')->format('Y-m-d H:i:s'), $now->modify('+2 days')->format('Y-m-d H:i:s'),
            $now->modify('+10 minutes')->format('Y-m-d H:i:s')]);
}
$api = new class extends MyFatoorahSandbox {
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
        check($service->verify($row, $pid) === 'payment_unavailable', "closed hold $id");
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
