<?php
// Run through tests/run.php --benchmark on its fresh, disposable database.
if (PHP_SAPI !== 'cli' || !isset($pdo) || !preg_match('/^lamma_test_[a-f0-9]{16}$/D', $pdo->query('SELECT DATABASE()')->fetchColumn())) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../classes/reservations/Reservation.php';

function measure(PDO $pdo, string $label, callable $work, callable $verify): void
{
    $questions = static fn() => (int) $pdo->query("SHOW SESSION STATUS LIKE 'Questions'")->fetchColumn(1);
    $times = $counts = [];
    for ($i = 0; $i < 10; $i++) {
        $pdo->beginTransaction();
        try {
            $before = $questions();
            $start = hrtime(true);
            $result = $work();
            $ms = (hrtime(true) - $start) / 1e6;
            $queries = $questions() - $before - 1; // Exclude the counter read itself.
            if (!$verify($result)) {
                throw new RuntimeException("Unexpected result for $label");
            }
            // The first run warms up the connection and is excluded from the median.
            if ($i > 0) {
                $times[] = $ms;
                $counts[] = $queries;
            }
        } finally {
            $pdo->rollBack();
        }
    }
    sort($times);
    printf("%s: %d-%d statements, median %.3f ms (9 runs)\n", $label, min($counts), max($counts), $times[4]);
}

$pdo->exec("INSERT INTO users (id,name,email,password_hash) VALUES
    (1,'Host','host@example.test','none'),(2,'Guest','guest@example.test','none'),(3,'Other','other@example.test','none')");
$clock = Property::bookingClock();
$day = $clock->modify('+2 days')->format('Y-m-d');
$weekday = (int) $clock->modify('+2 days')->format('N') - 1;
$properties = new Property($pdo);
$first = 1;
foreach ([100, 500] as $n) {
    $pdo->exec("INSERT INTO properties (id,owner_id,category_id,name_ar,name_en,description_ar,description_en,
        city_ar,city_en,address_ar,address_en,capacity,approval_status)
        SELECT seq,1,1,'دار','House','وصف','Test','عمان','Amman','شارع','Street',4,'approved' FROM seq_{$first}_to_{$n}");
    $pdo->exec("INSERT INTO booking_options (id,property_id,booking_type,price,check_in,check_out)
        SELECT id,id,'day_use',100,'10:00','18:00' FROM properties WHERE id >= $first");
    $pdo->exec("INSERT INTO property_weekly_closures SELECT id,$weekday FROM properties WHERE id >= $first AND id % 5 = 0");
    $pdo->exec("INSERT INTO blocked_dates (property_id,start_datetime,end_datetime)
        SELECT id,'$day 12:00','$day 13:00' FROM properties WHERE id >= $first AND id % 5 = 1");
    $pdo->exec("INSERT INTO reservations (user_id,booking_option_id,start_datetime,end_datetime,guests_count,
        total_price,deposit_amount,payment_type,status)
        SELECT 3,id,'$day 10:00','$day 18:00',1,100,20,'full','confirmed' FROM properties WHERE id >= $first AND id % 5 = 2");
    $expected = array_values(array_filter(range($n, 1), static fn($id) => $id % 5 >= 3));
    measure($pdo, "Date search ($n properties)", fn() => $properties->getVisible(null, ['type' => 'day_use', 'date' => $day]),
        fn($rows) => array_column($rows, 'id') === $expected);
    $first = $n + 1;
}

$pdo->exec("INSERT INTO reservations (user_id,booking_option_id,start_datetime,end_datetime,guests_count,
    total_price,deposit_amount,payment_type,status)
    SELECT IF(seq <= 10,2,3),1,'2020-01-01' + INTERVAL seq DAY,'2020-01-02' + INTERVAL seq DAY,1,100,20,'full','confirmed'
    FROM seq_1_to_1000");
measure($pdo, 'Guest completion (10 of 1000 due)', fn() => Reservation::completeDue($pdo, $clock, 2),
    fn() => (bool) $pdo->query("SELECT COUNT(*) = 10 AND SUM(user_id = 2) = 10
        FROM reservations WHERE status = 'completed'")->fetchColumn());
