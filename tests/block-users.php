<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/FakeStripe.php';
require_once __DIR__ . '/../classes/accounts/User.php';
require_once __DIR__ . '/../classes/accounts/Auth.php';
require_once __DIR__ . '/../classes/admin/AdminUser.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/admin/AdminReservation.php';
require_once __DIR__ . '/../classes/payments/SandboxCheckout.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';
require_once __DIR__ . '/../classes/reservations/HostCalendarActions.php';

$users = new User($pdo);
$auth = new Auth($users);
$adminUsers = new AdminUser($pdo);
$adminPlaces = new AdminProperty($pdo);
$clock = Property::bookingClock();
$at = static fn (string $move): string => $clock->modify($move)->format('Y-m-d H:i:s');
$value = static fn (string $sql): mixed => $pdo->query($sql)->fetchColumn();
$password = bin2hex(random_bytes(16));

$admin = $users->create('Block admin', 'block-admin@example.test', $password);
$otherAdmin = $users->create('Second admin', 'block-admin2@example.test', $password);
$pdo->exec("UPDATE users SET role = 'admin' WHERE id IN ($admin, $otherAdmin)");
$host = $users->create('Block host', 'block-host@example.test', $password);
$otherHost = $users->create('Other host', 'block-other@example.test', $password);
$guest = $users->create('Block guest', 'block-guest@example.test', $password);

$addPlace = static function (int $owner, string $approval) use ($pdo): int {
    $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
        city_ar, city_en, address_ar, address_en, capacity, approval_status)
        VALUES ($owner, 1, 'مكان الحظر', 'Block place', 'وصف', 'Test', 'معان', 'Maan', '', '', 4, '$approval')");
    return (int) $pdo->lastInsertId();
};
$addOption = static function (int $place) use ($pdo): int {
    $pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
        VALUES ($place, 'day_use', 100, '10:00', '18:00')");
    return (int) $pdo->lastInsertId();
};
$book = static function (int $user, int $option, string $start, string $status = 'confirmed', ?string $expires = null) use ($pdo): int {
    $pdo->prepare("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
        guests_count, total_price, deposit_amount, payment_type, status, expires_at)
        VALUES (?, ?, ?, ? + INTERVAL 8 HOUR, 1, 100, 20, 'full', ?, ?)")
        ->execute([$user, $option, $start, $start, $status, $expires]);
    return (int) $pdo->lastInsertId();
};
$place = $addPlace($host, 'approved');
$pendingPlace = $addPlace($host, 'pending');
$otherPlace = $addPlace($otherHost, 'approved');
$option = $addOption($place);
$otherOption = $addOption($otherPlace);

// The host is also a guest somewhere else. Only upcoming bookings count: no past, cancelled or ended hold.
$paidBooking = $book($guest, $option, $at('+2 days'));
$book($guest, $option, $at('+3 days'), 'pending', $at('+20 minutes'));
$book($guest, $option, $at('+4 days'), 'pending', $at('-1 minute'));
$book($guest, $option, $at('+5 days'), 'cancelled');
$book($guest, $option, $at('-5 days'), 'completed');
$book($host, $otherOption, $at('+2 days'));
$pdo->exec("INSERT INTO payments (reservation_id, amount, currency, payment_method, payment_status, paid_at)
    VALUES ($paidBooking, 20, 'JOD', 'cash', 'paid', NOW())");
$listed = static fn (int $id): array => array_column($adminUsers->getPage($users->findById($id)['email'], 1, $clock), null, 'id')[$id];
check((int) $listed($host)['upcoming_as_guest'] === 1 && (int) $listed($host)['upcoming_as_host'] === 2,
    'upcoming bookings of a host as guest and as host');
check((int) $listed($guest)['upcoming_as_guest'] === 2 && (int) $listed($guest)['upcoming_as_host'] === 0
    && (int) $listed($guest)['reservation_count'] === 5, 'upcoming bookings of a guest, beside the full count');

// Who can be blocked. Every rule is on the server.
check($adminUsers->block($admin, $admin, $clock) === 'user_block_self', 'an admin cannot block themselves');
check($adminUsers->block($admin, $otherAdmin, $clock) === 'user_block_admin'
    && $users->findById($otherAdmin)['blocked_at'] === null, 'an admin cannot block another admin');
check($adminUsers->block($admin, 999999999, $clock) === 'user_missing' && $adminUsers->unblock(999999999) === 'user_missing',
    'a missing user cannot be blocked or unblocked');
check($adminUsers->block($guest, $host, $clock) === 'admin_only' && $users->findById($host)['blocked_at'] === null,
    'someone who is not an admin any more cannot block');

// Two open sessions of the guest. tests/run.php starts the PHP session.
$signIn = static function (string $email, string $typed) use ($auth): ?string {
    $_SESSION = [];
    return $auth->login($email, $typed);
};
check($signIn('block-guest@example.test', $password) === null && (int) $auth->currentUser()['id'] === $guest, 'the guest is signed in');
$openSession = $_SESSION;

$bookings = "SELECT * FROM reservations ORDER BY id";
$payments = "SELECT * FROM payments ORDER BY id";
$before = [$pdo->query($bookings)->fetchAll(PDO::FETCH_ASSOC), $pdo->query($payments)->fetchAll(PDO::FETCH_ASSOC)];
check($adminUsers->block($admin, $guest, $clock) === null && $listed($guest)['blocked_at'] === $clock->format('Y-m-d H:i:s'),
    'an admin blocks a guest');
check($auth->currentUser() === null && !isset($_SESSION['user_id']), 'the open session ends on the next request');
$version = $users->findById($guest)['session_version'];
check($adminUsers->block($admin, $guest, $clock->modify('+1 hour')) === null
    && $listed($guest)['blocked_at'] === $clock->format('Y-m-d H:i:s') && $users->findById($guest)['session_version'] === $version,
    'blocking twice changes nothing more');

check($signIn('block-guest@example.test', 'wrong-password') === 'invalid' && $signIn('nobody@example.test', $password) === 'invalid',
    'a wrong password does not tell that the account is blocked');
check($signIn('block-guest@example.test', $password) === 'blocked' && !isset($_SESSION['user_id']),
    'the right password says that the account is blocked and signs nobody in');

check($users->changeRole($admin, $guest, 'admin') === 'user_blocked_role' && $users->findById($guest)['role'] === 'user',
    'a blocked user cannot become an admin');
check($users->changeRole($admin, $guest, 'user') === null, 'saving the user role of a blocked user is harmless');

// A request that started before the block cannot save something new after it.
$properties = new Property($pdo);
$day = $clock->modify('+7 days')->format('Y-m-d');
$token = Reservation::quoteToken($properties->findVisible($otherPlace),
    (new PropertyAvailability($pdo))->findActiveOption($otherPlace, 'day_use'), 'key');
$reserve = static fn (int $user): int|string => (new Reservation($pdo))->create($otherPlace, $user, 'day_use', $day, '1', $token, 'key');
check($reserve($guest) === 'booking_unavailable', 'a blocked guest cannot book');

// Blocking a host turns off every listing of theirs in the same transaction, and nothing else.
$isActive = static fn (int $id): int => (int) $value("SELECT is_active FROM properties WHERE id = $id");
$errorLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
$pdo->exec("CREATE TRIGGER block_users_test BEFORE UPDATE ON properties
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test failure'");
check($adminUsers->block($admin, $host, $clock) === 'user_not_saved' && $users->findById($host)['blocked_at'] === null
    && $isActive($place) === 1, 'if the listings cannot be turned off, the host is not blocked either');
$pdo->exec('DROP TRIGGER block_users_test');
check($adminUsers->block($admin, $host, $clock) === null && $isActive($place) === 0 && $isActive($pendingPlace) === 0
    && $isActive($otherPlace) === 1, 'blocking a host turns off all their listings, also a pending one');
check([$pdo->query($bookings)->fetchAll(PDO::FETCH_ASSOC), $pdo->query($payments)->fetchAll(PDO::FETCH_ASSOC)] === $before,
    'existing bookings and payments stay the same');

$form = ['category_id' => 1, 'name_ar' => 'جديد', 'name_en' => 'New', 'description_ar' => 'وصف', 'description_en' => 'Text',
    'city_ar' => 'معان', 'city_en' => 'Maan', 'address_ar' => '', 'address_en' => '', 'latitude' => null, 'longitude' => null,
    'capacity' => 4, 'deposit_percentage' => '20', 'booking_window_days' => 10];
check((new HostProperty($pdo))->save($host, $form, [], [], []) === 'listing_disabled', 'a blocked host cannot add a listing');
$closeDay = ['action' => 'close', 'close_mode' => 'days', 'first_day' => $clock->modify('+20 days')->format('Y-m-d'),
    'last_day' => $clock->modify('+20 days')->format('Y-m-d'), 'reason' => ''];
check((new HostCalendarActions($pdo, new PropertyAvailability($pdo)))->saveCalendarChanges($host, $place, [$closeDay])
    === 'host_action_inactive', 'a blocked host cannot change the calendar');
check(!in_array($host, array_column($adminPlaces->getOwners(), 'id')) && in_array($otherHost, array_column($adminPlaces->getOwners(), 'id')),
    'a blocked host is not offered as the owner of a new listing');
check($adminPlaces->setActive($place, true) === 'admin_property_owner_blocked' && $isActive($place) === 0
    && $adminPlaces->setActive($place, false) === null, 'a listing of a blocked host cannot be turned on');

check($adminUsers->unblock($host) === null && $users->findById($host)['blocked_at'] === null
    && $isActive($place) === 0 && $isActive($pendingPlace) === 0, 'unblocking does not turn the listings on again');
check($adminPlaces->setActive($place, true) === null && $isActive($place) === 1, 'an admin turns a listing on after unblocking');

check($adminUsers->unblock($guest) === null, 'the guest is unblocked');
$_SESSION = $openSession;
check($auth->currentUser() === null, 'a session from before the block stays closed after unblocking');
check($signIn('block-guest@example.test', $password) === null && is_int($reserve($guest)), 'after unblocking, the guest signs in and books');

/*
 * Payments of a blocked guest.
 */
$stripe = new FakeStripe();
$checkouts = new SandboxCheckout($pdo, $stripe);
$page = ['locale' => 'ar', 'name' => 'دار', 'dates' => '2030-01-01 10:00', 'note' => 'Held until %s'];
$payments = static fn (int $id): int => (int) $value("SELECT COUNT(*) FROM payments WHERE reservation_id = $id");
$reviews = static fn (int $id): int => (int) $value("SELECT COUNT(*) FROM sandbox_payment_reviews WHERE reservation_id = $id");
$status = static fn (int $id): string => $value("SELECT status FROM reservations WHERE id = $id");
$waitingFor = static fn (int $user): ?string => array_column($checkouts->blockedWaiting(), 'bookings', 'id')[$user] ?? null;
$days = 10;
// A new guest with one held booking and its open Stripe page.
$payer = static function () use ($users, $password, $book, $option, $at, $checkouts, $page, &$days): array {
    $user = $users->create('Payer', bin2hex(random_bytes(8)) . '@example.test', $password);
    $id = $book($user, $option, $at('+' . ++$days . ' days'), 'pending', $at('+20 minutes'));
    check(StripeSandbox::validUrl($checkouts->start($id, $user, 'full', $page)), "payment page $id is open");
    return [$user, $id, $checkouts->find($id)['invoice_id']];
};
$block = static fn (int $user): ?string => $adminUsers->block($admin, $user, $clock);

// Another connection sees only what is committed, and NOWAIT fails on any lock that is still held.
$other = new PDO('mysql:host=127.0.0.1;charset=utf8mb4;dbname=' . $value('SELECT DATABASE()'), getenv('LAMMA_TEST_USER') ?: 'root',
    getenv('LAMMA_TEST_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$isFree = static function (int $user, int $id) use ($pdo, $other, $place): bool {
    $other->beginTransaction();
    foreach (["properties WHERE id = $place", "users WHERE id = $user", "reservations WHERE id = $id",
        "sandbox_checkouts WHERE reservation_id = $id"] as $row) {
        $other->query("SELECT 1 FROM $row FOR UPDATE NOWAIT")->fetchAll();
    }
    $other->rollBack();
    return !$pdo->inTransaction();
};

// The guest paid and closed the tab.
[$user, $id, $session] = $payer();
$stripe->pay($session, "pi_block_$id");
check($block($user) === null, 'block a guest who paid and closed the tab');
$seen = [];
$stripe->whileWaiting = static function () use (&$seen, $other, $user, $id, $isFree): void {
    $seen[] = (bool) $other->query("SELECT blocked_at FROM users WHERE id = $user")->fetchColumn() && $isFree($user, $id);
};
check($waitingFor($user) === (string) $id, 'the admin sees the payment before Stripe answers');
check($checkouts->settleBlocked($user) === 0 && $payments($id) === 1 && $status($id) === 'confirmed' && $waitingFor($user) === null,
    'the paid amount is saved and the booking is confirmed');
check($seen !== [] && !in_array(false, $seen, true), 'Stripe is asked after the block is committed, outside a transaction and without a lock');
$stripe->whileWaiting = null;
check($checkouts->settleBlocked($user) === 0 && $payments($id) === 1, 'checking a saved payment again does not save it twice');
check($checkouts->verify($checkouts->findByReference($checkouts->find($id)['reference'])) === 'payment_confirmed' && $payments($id) === 1,
    'the return page still answers a blocked guest, without a second payment');

// The guest did not pay.
[$user, $id, $session] = $payer();
$block($user);
check($checkouts->settleBlocked($user) === 0 && $stripe->sessions[$session]['status'] === 'expired'
    && $checkouts->find($id) === null && $payments($id) === 0 && $status($id) === 'pending', 'an unpaid page is closed at Stripe');
$pages = count($stripe->sessions);
check($checkouts->start($id, $user, 'full', $page) === 'payment_unavailable' && count($stripe->sessions) === $pages,
    'a blocked guest cannot start a new payment');
$adminUsers->unblock($user);
check(StripeSandbox::validUrl($checkouts->start($id, $user, 'full', $page)), 'after unblocking, the guest can pay for the same hold');
$open = $checkouts->find($id)['invoice_id'];
check($checkouts->settleBlocked($user) === 0 && $stripe->sessions[$open]['status'] === 'open',
    'an old admin page cannot close the payment of a guest who is not blocked');

// The guest pays after Lamma asked and before Lamma closes the page.
[$user, $id, $session] = $payer();
$block($user);
$stripe->whileWaiting = static function (string $path) use ($stripe, $session, $id): void {
    if (str_ends_with($path, '/expire')) {
        $stripe->pay($session, "pi_block_$id");
    }
};
check($checkouts->settleBlocked($user) === 0 && $payments($id) === 1 && $status($id) === 'confirmed',
    'a payment at the moment of blocking is saved');
$stripe->whileWaiting = null;

// The hold ended before the block: one page is paid and the other is still open.
[$user, $id, $session] = $payer();
$second = $book($user, $option, $at('+' . ++$days . ' days'), 'pending', $at('+20 minutes'));
$checkouts->start($second, $user, 'full', $page);
$secondSession = $checkouts->find($second)['invoice_id'];
$pdo->exec("UPDATE reservations SET expires_at = '2020-01-01' WHERE id IN ($id, $second)");
$stripe->pay($session, "pi_block_$id");
$block($user);
check($waitingFor($user) === "$id, $second", 'pages with an ended hold are checked too');
check($checkouts->settleBlocked($user) === 0 && $reviews($id) === 1 && $payments($id) === 0 && $status($id) === 'pending',
    'a payment after the hold ended goes to review');
check($stripe->sessions[$secondSession]['status'] === 'expired' && $checkouts->find($second) === null, 'an open page with an ended hold is closed');
check($checkouts->settleBlocked($user) === 0 && $reviews($id) === 1, 'the review is saved once');

// The admin blocks the guest while Stripe is making the page.
$user = $users->create('Payer', bin2hex(random_bytes(8)) . '@example.test', $password);
$id = $book($user, $option, $at('+' . ++$days . ' days'), 'pending', $at('+20 minutes'));
$during = null;
$stripe->whileWaiting = static function (string $path) use (&$during, $stripe, $checkouts, $block, $user): void {
    if ($path === '') {
        $stripe->whileWaiting = null;
        $during = [$block($user), $checkouts->settleBlocked($user)];
    }
};
$pages = count($stripe->sessions);
$answer = $checkouts->start($id, $user, 'full', $page);
check($during === [null, 1], 'the admin is warned while the page is being made');
check($answer === 'payment_unavailable' && count($stripe->sessions) === $pages + 1
    && array_values($stripe->sessions)[$pages]['status'] === 'expired' && $checkouts->find($id) === null && $waitingFor($user) === null,
    'a page made during the block is closed and never opened');

// The block is being saved at the same moment as the payment starts. The payment has to wait for it.
$user = $users->create('Payer', bin2hex(random_bytes(8)) . '@example.test', $password);
$id = $book($user, $option, $at('+' . ++$days . ' days'), 'pending', $at('+20 minutes'));
$pages = count($stripe->sessions);
$pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
$other->beginTransaction();
$other->exec("UPDATE users SET blocked_at = NOW() WHERE id = $user");
try {
    $answer = $checkouts->start($id, $user, 'full', $page);
} catch (PDOException) {
    $answer = 'waited';
}
$other->commit();
$pdo->exec('SET SESSION innodb_lock_wait_timeout = DEFAULT');
check($answer === 'waited' && count($stripe->sessions) === $pages && $checkouts->find($id) === null,
    'a payment waits for a block that is being saved');

// Again during the block, but Stripe stops answering before the page is closed. The guest still gets no address.
$user = $users->create('Payer', bin2hex(random_bytes(8)) . '@example.test', $password);
$id = $book($user, $option, $at('+' . ++$days . ' days'), 'pending', $at('+20 minutes'));
$stripe->whileWaiting = static function (string $path) use ($stripe, $block, $user): void {
    $path === '' ? $block($user) : $stripe->failure = 'payment_error';
};
try {
    $answer = $checkouts->start($id, $user, 'full', $page);
} catch (StripeException $error) {
    $answer = $error->getMessage();
}
check($answer === 'payment_error' && $waitingFor($user) === (string) $id, 'a page that could not be closed stays in the warning');
$stripe->whileWaiting = $stripe->failure = null;
check($checkouts->settleBlocked($user) === 0 && $stripe->sessions[array_key_last($stripe->sessions)]['status'] === 'expired',
    '"check again" closes that page');

// The request that made the row stopped long ago. No page was ever opened.
$user = $users->create('Payer', bin2hex(random_bytes(8)) . '@example.test', $password);
$id = $book($user, $option, $at('+' . ++$days . ' days'), 'pending', $at('+20 minutes'));
$pdo->exec("INSERT INTO sandbox_checkouts (reservation_id, reference, payment_type, amount) VALUES ($id, REPEAT('c', 32), 'full', 100)");
$block($user);
check($checkouts->settleBlocked($user) === 1 && $checkouts->find($id) !== null, 'a page that may still be in the making keeps its row');
$pdo->exec("UPDATE sandbox_checkouts SET created_at = NOW() - INTERVAL 2 MINUTE WHERE reservation_id = $id");
check($checkouts->settleBlocked($user) === 0 && $checkouts->find($id) === null, 'a request that stopped long ago does not warn for ever');

// Stripe does not answer. The block stays, the row stays, and "check again" finishes the work.
[$user, $id, $session] = $payer();
$stripe->pay($session, "pi_block_$id");
$stripe->failure = 'payment_error';
check($block($user) === null && $checkouts->settleBlocked($user) === 1 && $users->findById($user)['blocked_at'] !== null
    && $checkouts->find($id) !== null && $payments($id) === 0, 'without an answer from Stripe the block stays and no row is deleted');
check((new SandboxCheckout($pdo, new FakeStripe()))->blockedWaiting() === $checkouts->blockedWaiting() && $waitingFor($user) === (string) $id,
    'the warning comes from the database, so it is there after a reload');
check($checkouts->settleBlocked($user) === 1 && $waitingFor($user) === (string) $id, 'the warning stays until Stripe answers');
$stripe->failure = null;
// The second press runs completely while the first one is waiting for Stripe.
$stripe->whileWaiting = static function () use ($stripe, $checkouts, $user): void {
    $stripe->whileWaiting = null;
    check($checkouts->settleBlocked($user) === 0, 'the second "check again" saves the payment');
};
check($checkouts->settleBlocked($user) === 0 && $payments($id) === 1 && $waitingFor($user) === null
    && (int) $value("SELECT COUNT(*) FROM notifications WHERE user_id = $user AND subject_id = $id") === 1,
    'pressing "check again" twice saves the payment once');

// One page that Stripe does not know must not hide the other ones.
[$user, $id, $session] = $payer();
$second = $book($user, $option, $at('+' . ++$days . ' days'), 'pending', $at('+20 minutes'));
$checkouts->start($second, $user, 'full', $page);
$stripe->pay($session, "pi_block_$id");
$pdo->exec("UPDATE sandbox_checkouts SET invoice_id = 'cs_test_from_an_older_key' WHERE reservation_id = $second");
$block($user);
check($checkouts->settleBlocked($user) === 1 && $payments($id) === 1 && $waitingFor($user) === (string) $second,
    'an unknown page keeps its warning and the other payment is saved');
// A paid page with a wrong amount is not saved by itself, so the admin must keep seeing it.
[$user, $id, $session] = $payer();
$stripe->pay($session, "pi_block_$id");
$stripe->change($session, ['amount_total' => 1]);
$block($user);
check($checkouts->settleBlocked($user) === 1 && $payments($id) === 0 && $waitingFor($user) === (string) $id,
    'a payment that does not match keeps its warning');
// Numbers of the gateway before Stripe have no page at Stripe.
[$user, $id] = $payer();
$pdo->exec("UPDATE sandbox_checkouts SET invoice_id = '7508153' WHERE reservation_id = $id");
$block($user);
check($checkouts->settleBlocked($user) === 0 && $checkouts->find($id) !== null, 'an invoice of the old gateway is left alone');
ini_set('error_log', (string) $errorLog);

/*
 * The users page: one search field and 20 users per page.
 */
for ($i = 1; $i <= 41; $i++) {
    $users->create(sprintf('باحثة %02d', $i), sprintf('finder%02d@example.test', $i), 'x');
}
$sizes = array_map(static fn (int $page): int => count($adminUsers->getPage('finder', $page, $clock)), [1, 2, 3, 4]);
check($adminUsers->count('finder') === 41 && $sizes === [20, 20, 1, 0], 'the users page shows 20 users at a time');
$ids = array_merge(...array_map(static fn (int $page): array => array_column($adminUsers->getPage('finder', $page, $clock), 'id'), [1, 2, 3]));
check(count(array_unique($ids)) === 41, 'no user is missing or repeated between the pages');
check($adminUsers->count('') === (int) $value('SELECT COUNT(*) FROM users'), 'an empty search shows everyone');
$emails = static fn (string $search): array => array_column($adminUsers->getPage($search, 1, $clock), 'email');
check($emails('باحثه 07') === ['finder07@example.test'], 'a name is found with another Arabic spelling');
check($emails('FINDER07@') === ['finder07@example.test'], 'an email is found by a part of it');
check($emails('finder%') === [] && $emails('finder_7') === [] && $emails('nobody at all') === [], '% and _ are plain text');
$pdo->exec("UPDATE users SET phone = '+962786501234' WHERE email = 'finder01@example.test'");
$pdo->exec("UPDATE users SET phone = '078 650 1235' WHERE email = 'finder02@example.test'");
$pdo->exec("UPDATE users SET phone = '+442079460958' WHERE email = 'finder03@example.test'");
foreach (['0786501234', '+962 78 650 1234', '00962786501234', '٠٧٨٦٥٠١٢٣٤', '6501234'] as $phone) {
    check($emails($phone) === ['finder01@example.test'], "a phone is found as $phone");
}
check($emails('0786501') === ['finder01@example.test', 'finder02@example.test'], 'a part of a phone finds new and older numbers');
check($emails('+44 20 7946') === ['finder03@example.test'], 'a foreign phone is found');
check($emails('+') === [], 'a plus alone is not a phone');

/*
 * The bookings of one user, as a guest and on their places.
 */
$bookings = new AdminReservation($pdo);
$reader = $users->create('Reader', 'reader@example.test', $password);
$readerOption = $addOption($addPlace($reader, 'approved'));
for ($i = 1; $i <= 23; $i++) {
    $book($reader, $option, $at("-$i days"), 'cancelled');
}
$own = $book($reader, $option, $at('+40 days'));
$onPlace = [$book($guest, $readerOption, $at('+41 days')), $book($otherHost, $readerOption, $at('+42 days'), 'cancelled')];
$ids = static fn (array $rows): array => array_map('intval', array_column($rows, 'id'));
check($bookings->count('all', $clock, $reader) === 24 && $bookings->count('cancelled', $clock, $reader) === 23
    && $bookings->count('confirmed', $clock, $reader) === 1 && $bookings->count('expired', $clock, $reader) === 0,
    'the user filter works with every status tab');
$first = $ids($bookings->getPage('all', $clock, 1, $reader));
$rest = $ids($bookings->getPage('all', $clock, 2, $reader));
check(count($first) === 20 && count($rest) === 4 && $first[0] === $own && !array_intersect($first, $rest),
    'the user filter works with the pages');
check($ids($bookings->getPage('confirmed', $clock, 1, $reader)) === [$own], 'one status of one user');
check($ids($bookings->getPage('all', $clock, 1, null, $reader)) === array_reverse($onPlace)
    && $bookings->count('all', $clock, null, $reader) === 2, 'the bookings on the places of a user');
check($ids($bookings->getPage('cancelled', $clock, 1, null, $reader)) === [$onPlace[1]], 'the status tabs work on the places too');
check($bookings->count('all', $clock, 999999999) === 0 && $bookings->count('all', $clock) === (int) $value('SELECT COUNT(*) FROM reservations'),
    'without the filter every booking is listed');
check($bookings->cancel($own, $admin, $clock) && $bookings->count('confirmed', $clock, $reader) === 0
    && $bookings->count('cancelled', $clock, $reader) === 24, 'a cancelled booking moves to the other tab of the same user');
