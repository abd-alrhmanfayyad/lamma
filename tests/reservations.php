<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/accounts/User.php';
require_once __DIR__ . '/../classes/reservations/HostReservation.php';
require_once __DIR__ . '/../classes/reservations/GuestReservation.php';
require_once __DIR__ . '/../classes/property-edits/PropertyEditRequest.php';
require_once __DIR__ . '/../classes/favorites/Favorite.php';
require_once __DIR__ . '/../classes/reservations/HostCancellation.php';
require_once __DIR__ . '/../classes/payments/HostPaymentAdjustment.php';
require_once __DIR__ . '/../classes/payments/HostPayment.php';
require_once __DIR__ . '/../classes/notifications/NotificationInbox.php';
require_once __DIR__ . '/../classes/properties/PropertyReview.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';
require_once __DIR__ . '/../classes/reservations/HostCalendar.php';
require_once __DIR__ . '/../classes/reservations/ManualBooking.php';
require_once __DIR__ . '/../includes/forms/listing-input.php';

$users = new User($pdo);
$password = bin2hex(random_bytes(16));
$owner = $users->create('Owner', 'owner@example.test', $password);
$guest = $users->create('Guest', 'guest@example.test', $password);
$admin = $users->create('Admin', 'admin@example.test', $password);
// An ordinary sign-up should never grant admin access.
check($users->findById($guest)['role'] === 'user', 'ordinary role by default');
check($users->create('Duplicate', 'guest@example.test', $password) === null, 'unique email');
$pdo->exec("UPDATE users SET role = 'admin' WHERE id = $admin");

$form = [
    'category_id' => '1', 'name_ar' => 'دار', 'name_en' => ' House ', 'description_ar' => 'وصف',
    'description_en' => 'Description', 'city' => 'Amman', 'latitude' => '31.95', 'longitude' => '35.91', 'capacity' => '08', 'deposit' => '12.50',
    'day_use' => '1', 'day_use_price' => '99.99', 'day_use_in' => '10:00', 'day_use_out' => '18:00',
    'overnight' => '1', 'overnight_price' => '140', 'overnight_in' => '16:00', 'overnight_out' => '09:00',
];
$categories = $pdo->query('SELECT id FROM categories')->fetchAll(PDO::FETCH_ASSOC);
$errors = [];
$data = readListingPlace($form, $categories, JordanCity::ALL, null, $errors);
$options = readOptions($form, $errors);
check(!$errors && $data['capacity'] === 8 && $data['name_en'] === 'House', 'normalize listing fields');
foreach ([
    ['category_id', '99', 'bad_category'], ['capacity', '0', 'bad_capacity'],
    ['capacity', '2147483648', 'bad_capacity'], ['deposit', '100.01', 'bad_deposit'],
    ['deposit', '0', 'bad_deposit'], ['name_ar', "\xff", 'missing_text'],
    ['name_en', str_repeat('m', 151), 'missing_text'], ['city', 'Cairo', 'bad_city'],
] as [$field, $value, $expected]) {
    $errors = [];
    readListingPlace([$field => $value] + $form, $categories, JordanCity::ALL, null, $errors);
    check($errors === [$expected], "reject invalid $field");
}
$errors = [];
$editOptions = readOptions(['day_use_in' => '10:00:15'] + $form, $errors, true);
$proposal = PropertyEditSnapshot::normalize(['place' => $data, 'options' => $editOptions,
    'amenities' => [], 'photos' => [], 'cover' => null]);
check(!$errors && $proposal['options']['day_use']['in'] === '10:00:15'
    && $proposal['place']['capacity'] === 8, 'published edit preserves seconds and capacity');
// A price can only have two decimals. The database adds a third digit, which must be 0.
foreach (['99.999' => ['bad_price'], '0.001' => ['bad_price'], '0.000' => ['bad_price'], '99.990' => [], '99.9' => [], '100' => []] as $price => $expected) {
    $errors = [];
    readOptions(['day_use_price' => (string) $price] + $form, $errors);
    check($errors === $expected, "price rule for $price");
}
$threeDecimals = array_replace_recursive($proposal, ['options' => ['day_use' => ['price' => '99.999']]]);
check(PropertyEditSnapshot::normalize($threeDecimals) === 'invalid_options', 'edit request refuses a price with three decimals');
$listings = new HostProperty($pdo);
$data['booking_window_days'] = Property::DEFAULT_BOOKING_WINDOW;
$pdo->exec("UPDATE users SET can_list_properties=0 WHERE id=$guest");
check($listings->save($guest, $data, $options, [], []) === 'listing_disabled'
    && !$pdo->inTransaction() && !$listings->hasListings($guest), 'disabled listing permission checked on save');
check($listings->save($owner, $data, $options, [], []) === null, 'save new listing');
$id = (int) $pdo->query('SELECT id FROM properties')->fetchColumn();
check($listings->findPending($id, $owner)['deposit_percentage'] === '12.50', 'new listing saves non-default deposit');
// The form of a saved listing must show the saved values, and reading it again must accept them.
$savedForm = savedListingForm($listings->findPending($id, $owner), (new Property($pdo))->getOptions($id));
check($savedForm['city'] === 'Amman' && $savedForm['deposit'] === '12.50' && $savedForm['day_use'] === '1' && $savedForm['overnight'] === '1'
    && $savedForm['day_use_in'] === '10:00' && $savedForm['overnight_out'] === '09:00', 'a saved listing fills the form');
$readForm = static function (array $post) use ($savedForm, $categories, $listings): array {
    $_POST = $post;
    $errors = [];
    $form = array_map('strval', array_filter($savedForm, 'is_scalar'));
    $result = readListingForm($form, $categories, JordanCity::ALL, $listings->getAmenities(), null, $errors);
    $_POST = [];
    return [...$result, $errors];
};
[$again, $againOptions, $chosen, $errors] = $readForm(['booking_window_days' => '30', 'amenities' => ['2', '1']]);
check($errors === [] && $again['booking_window_days'] === 30 && $again['name_en'] === 'House' && $chosen === [2, 1]
    && array_keys($againOptions) === ['day_use', 'overnight'], 'the listing form reads the place, the options and the amenities');
check($readForm(['booking_window_days' => '0', 'amenities' => ['999']])[3] === ['bad_booking_window', 'bad_amenities'],
    'the listing form refuses a wrong booking window and an unknown amenity');
check(!$listings->findPending($id, $guest)
    && $listings->save($guest, $data, $options, [], [], $id) === 'cannot_edit'
    && !$listings->updateBookingWindow($id, $guest, 2), 'non-owner cannot read or update pending property');
$listingReview = new ListingReview($pdo);
$oldVersion = $listingReview->getDetails($id)['version'];
$data = readListingPlace(['capacity' => '4', 'deposit' => '20'] + $form, $categories, JordanCity::ALL, null, $errors);
$data['booking_window_days'] = Property::DEFAULT_BOOKING_WINDOW;
check($listings->save($owner, $data, $options, [], [], $id) === null
    && $listings->findPending($id, $owner)['deposit_percentage'] === '20.00', 'save pending listing');
$properties = new Property($pdo);
$favorites = new Favorite($pdo);
check(!$properties->findVisible($id) && !$favorites->add($guest, $id), 'pending listing stays private');
$version = $listingReview->getDetails($id)['version'];
check($listingReview->decide($id, $owner, 'approved', '', $version) === 'admin_only'
    && $listingReview->decide($id, $guest, 'rejected', 'Reason', $version) === 'admin_only',
    'only an administrator can approve or reject a property');
$pdo->exec("UPDATE users SET role='user' WHERE id=$admin");
check($listingReview->decide($id, $admin, 'approved', '', $version) === 'admin_only'
    && !$properties->findVisible($id), 'revoked admin cannot approve an open review');
$adminInbox = new NotificationInbox($pdo, $admin, true);
$ordinaryInbox = new NotificationInbox($pdo, $admin, false);
check($ordinaryInbox->status()['unread'] === 0 && !$ordinaryInbox->page('all', 'all', 0, 10, 'ar')['items'],
    'former administrator cannot see admin notices');
$pdo->exec("UPDATE users SET role='admin' WHERE id=$admin");
check($listingReview->decide($id, $admin, 'approved', '', $oldVersion) === 'review_changed',
    'outdated listing cannot be approved');
check($listingReview->decide($id, $admin, 'approved', '', $version) === null
    && $listingReview->decide($id, $admin, 'rejected', 'Reason', $version) === 'review_closed',
    'admin decision is final');
$guestInbox = new NotificationInbox($pdo, $guest, false);
$before = $adminInbox->status();
$noticeId = (int) $before['snapshot'];
$guestInbox->setRead($noticeId, true);
$guestInbox->markAll($noticeId);
check($noticeId > 0 && $guestInbox->open($noticeId, 'en') === null && $adminInbox->status() === $before,
    'guest cannot read or change another inbox');
$adminInbox->setRead($noticeId, true);
check($adminInbox->status()['unread'] === $before['unread'] - 1, 'recipient can mark own notification read');
$favorites->add($guest, $id);
$favorites->remove($owner, $id);
check(count($favorites->visibleIds($guest)) === 1, 'favorite removal is account specific');
$favorites->add($guest, $id);
check(count($favorites->visibleIds($guest)) === 1 && !$favorites->visibleIds($owner), 'favorites unique and private');
$edits = new PropertyEditRequest($pdo);
$editHistory = new PropertyEditHistory($pdo);
$proposal = $edits->getPublishedForOwner($id, $owner);
$proposal['place']['description_en'] = 'First revision';
check(!$edits->getPublishedForOwner($id, $guest) && $edits->submit($id, $guest, $proposal) === 'cannot_edit',
    'only owner may submit a listing revision');
$request = $edits->submit($id, $owner, $proposal);
check($editHistory->isReady() && is_array($request), 'owner submits edit');
$requestId = $request['request_id'];
check(!$editHistory->getPendingForAdmin($owner) && count($editHistory->getPendingForAdmin($admin)) === 1, 'admin queue access');
check(!$editHistory->getForAdmin($requestId, $guest) && !$editHistory->getForOwner($requestId, $guest)
    && !$editHistory->getHistoryForOwner($id, $guest), 'edit history access restricted');
$proposal['place']['description_en'] = 'Second revision';
check($edits->saveRevision($id, $requestId, $owner, 1, $proposal)['version'] === 2
    && $editHistory->getForOwner($requestId, $owner, 1)['snapshot']['place']['description_en'] === 'First revision',
    'previous revision preserved');
check($edits->approve($id, $requestId, $owner, 2) === 'admin_only'
    && $edits->approve($id, $requestId, $admin, 1) === 'review_changed', 'reject unauthorized or outdated decisions');
// Check what actually gets published after the second revision.
check($edits->approve($id, $requestId, $admin, 2) === null
    && $properties->findVisible($id)['description_en'] === 'Second revision'
    && $editHistory->latestForOwner($owner)[$id]['status'] === 'approved', 'admin publishes current revision');

$bookings = new Reservation($pdo);
$guestBookings = new GuestReservation($pdo);
$availability = new PropertyAvailability($pdo);
$place = $properties->findVisible($id);
$key = bin2hex(random_bytes(16));
$quote = Reservation::quoteToken($place, $availability->findActiveOption($id, 'day_use'), $key);
$now = Property::bookingClock();
$date = $now->modify('+2 days')->format('Y-m-d');
$filters = ['date' => $date, 'type' => 'day_use'];
check(count($properties->getVisible(null, $filters)) === 1, 'available property in search');
$book = static fn(string $day, string $guests) => $bookings->create($id, $guest, 'day_use', $day, $guests, $quote, $key);
check($bookings->create($id, $guest, 'day_use', $date, '2', 'stale', $key) === 'booking_quote_changed', 'stale quote');
check($book($date, '5') === 'booking_bad_guests', 'capacity limit');
check($book($now->modify('+30 days')->format('Y-m-d'), '2') === 'booking_unavailable', 'booking window');
$pdo->exec("INSERT INTO blocked_dates (property_id, start_datetime, end_datetime)
    VALUES ($id, '$date 12:00', '$date 13:00')");
check($book($date, '2') === 'booking_unavailable', 'partial closure blocks stay');
$pdo->exec("DELETE FROM blocked_dates WHERE property_id = $id");
$reservation = $book($date, '4');
check(is_int($reservation), 'create hold at full capacity');
check($book($date, '2') === 'booking_unavailable', 'duplicate hold blocked');
$days = $availability->monthlyAvailability($id, Property::bookingDate(substr($date, 0, 7) . '-01'),
    $availability->findActiveOption($id, 'day_use'), $now, $place['booking_window_days']);
check($days[$date] === 'held', 'guest calendar shows active hold');
$night = Reservation::quoteToken($place, $availability->findActiveOption($id, 'overnight'), $key);
check($bookings->create($id, $guest, 'overnight', $date, '2', $night, $key) === 'booking_unavailable',
    'overlap blocked across booking types');
$host = new HostReservation($pdo);
check(!$properties->getVisible(null, $filters), 'search hides held property');
check($guestBookings->countByUser($guest, 'pending', $now) === 1
    && $guestBookings->getByUser($guest, 'pending', $now, 1)[0]['id'] === $reservation, 'guest booking list and count');
$closures = new HostClosures($pdo, $availability);
$manualBooking = new ManualBooking($pdo, $availability);
// The monthly calendar sends every change in one list, so one refused change must undo all of them.
$closeDay = static fn (string $day): array => ['action' => 'close', 'close_mode' => 'days',
    'first_day' => $day, 'last_day' => $day, 'reason' => 'Repairs'];
$closed = static fn (): array => $pdo->query("SELECT id, start_datetime, end_datetime, reason FROM blocked_dates
    WHERE property_id = $id ORDER BY start_datetime")->fetchAll(PDO::FETCH_ASSOC);
$freeDay = $now->modify('+6 days')->format('Y-m-d');
$dayAfter = $now->modify('+7 days')->format('Y-m-d');
check($closures->save($guest, $id, [$closeDay($freeDay)]) === 'host_action_inactive' && !$closed(),
    'calendar changes require ownership');
check($closures->save($owner, $id, [$closeDay($freeDay), $closeDay($date)]) === 'host_action_booking_conflict'
    && !$closed(), 'a change over a guest hold is refused and the rest of the list is not saved');
foreach ([[], [['action' => 'delete']], [['action' => 'close']], ['close' => $closeDay($freeDay)]] as $wrong) {
    check(in_array($closures->save($owner, $id, $wrong), ['host_monthly_invalid', 'host_action_bad_range'], true)
        && !$closed(), 'a broken list of changes is refused');
}
check($closures->save($owner, $id, [$closeDay($freeDay)]) === 'host_monthly_saved'
    && [$closed()[0]['start_datetime'], $closed()[0]['end_datetime'], $closed()[0]['reason']]
        === ["$freeDay 00:00:00", "$dayAfter 00:00:00", 'Repairs'], 'the owner closes a day');
check($closures->save($owner, $id, [$closeDay($freeDay)]) === 'host_action_closure_conflict',
    'a closed day cannot be closed again');
$reopen = static fn (string $mode, array $range = ['', '']): array => ['action' => 'reopen', 'reopen_mode' => $mode,
    'closure' => (string) $closed()[0]['id'], 'original_start' => $closed()[0]['start_datetime'],
    'original_end' => $closed()[0]['end_datetime'], 'open_start' => $range[0], 'open_end' => $range[1]];
check($closures->save($owner, $id, [['original_end' => "$date 00:00:00"] + $reopen('whole')])
    === 'host_action_closure_changed' && count($closed()) === 1, 'a closure that changed meanwhile is not reopened');
check($closures->save($owner, $id, [$reopen('partial', ["{$freeDay}T10:00", "{$freeDay}T12:00"])]) === 'host_monthly_saved'
    && array_map(static fn (array $block): array => [$block['start_datetime'], $block['end_datetime']], $closed())
        === [["$freeDay 00:00:00", "$freeDay 10:00:00"], ["$freeDay 12:00:00", "$dayAfter 00:00:00"]],
    'reopening some hours keeps the rest of the day closed');
check($closures->save($owner, $id, [$reopen('whole')]) === 'host_monthly_saved' && count($closed()) === 1
    && $closures->save($owner, $id, [$reopen('whole')]) === 'host_monthly_saved' && !$closed(),
    'the owner reopens the day');
// Close the hours of one booking type, and hours that the host typed.
$closeOption = ['action' => 'close', 'close_mode' => 'option', 'first_day' => $freeDay, 'type' => 'day_use', 'reason' => ''];
$closeHours = static fn (string $start, string $end): array => ['action' => 'close', 'close_mode' => 'custom',
    'range_start' => $start, 'range_end' => $end, 'reason' => ''];
check($closures->save($owner, $id, [['type' => 'camping'] + $closeOption]) === 'host_action_bad_range'
    && $closures->save($owner, $id, [['range_start' => "{$freeDay}T01:00", 'range_end' => "{$freeDay}T02:00"] + $closeOption])
        === 'host_action_quote_changed' && !$closed(), 'an unknown booking type and old hours are refused');
check($closures->save($owner, $id, [$closeOption]) === 'host_monthly_saved'
    && [$closed()[0]['start_datetime'], $closed()[0]['end_datetime'], $closed()[0]['reason']]
        === ["$freeDay 10:00:00", "$freeDay 18:00:00", ''], 'the owner closes the hours of one booking type');
check($closures->save($owner, $id, [$reopen('partial', ["{$freeDay}T09:00", "{$freeDay}T12:00"])]) === 'host_action_bad_range'
    && $closures->save($owner, $id, [$reopen('partial', ["{$freeDay}T10:00", "{$freeDay}T18:00"])]) === 'host_action_partial_required'
    && $closures->save($owner, $id, [$reopen('other')]) === 'host_action_bad_range' && count($closed()) === 1,
    'hours outside the closure and the whole closure are not a part of it');
check($closures->save($owner, $id, [$reopen('whole'), $closeHours("{$freeDay}T08:00", "{$freeDay}T09:30:15")]) === 'host_monthly_saved'
    && [$closed()[0]['start_datetime'], $closed()[0]['end_datetime']] === ["$freeDay 08:00:00", "$freeDay 09:30:15"],
    'two changes are saved together, and the owner can type the hours');
check($closures->save($owner, $id, [$reopen('whole')]) === 'host_monthly_saved' && !$closed(), 'the owner reopens the typed hours');
$yesterday = $now->modify('-1 day')->format('Y-m-d');
foreach ([$closeHours("{$freeDay}T10:00", "{$freeDay}T09:00"), $closeHours("$freeDay 10:00", "$freeDay 11:00"),
    $closeHours("{$freeDay}T25:00", "{$dayAfter}T09:00"), $closeHours("{$yesterday}T09:00", "{$freeDay}T09:00"), $closeDay($yesterday)] as $wrong) {
    check($closures->save($owner, $id, [$wrong]) === 'host_action_bad_range' && !$closed(), 'wrong hours or a past day are refused');
}
check($closures->save($owner, $id, [['reason' => str_repeat('أ', 256)] + $closeDay($freeDay)]) === 'host_action_bad_text'
    && $closures->save($owner, $id, [['reason' => "\xff"] + $closeDay($freeDay)]) === 'host_action_bad_text'
    && $closures->save($owner, $id, array_fill(0, 101, $closeDay($freeDay))) === 'host_monthly_invalid' && !$closed(),
    'a long reason, broken text and more than 100 changes are refused');
$calendar = new HostCalendar($availability, $host, $closures);
$month = $calendar->month($owner, $place, Property::bookingDate(substr($date, 0, 7) . '-01'),
    array_column($properties->getOptions($id), null, 'booking_type'), Property::bookingDate($date), $now);
check($month['days'][$date]['day_use']['status'] === 'held', 'host calendar shows guest hold');
$manual = ['type' => 'day_use', 'booking_day' => $date, 'guests' => '2', 'guest_name' => 'Visitor',
    'phone' => '079 123 4567', 'notes' => '', 'payment' => 'deposit', 'method' => 'cash', 'reference' => '',
    'payment_notes' => '', 'payment_received' => '1'];
check($manualBooking->quote($owner, $id, $manual) === 'booking_unavailable', 'manual booking respects guest hold');
foreach (['', '   ', '---', '123', '123456', '0751234567', '079123456', '07912345678', '0791234abc'] as $wrong) {
    check($manualBooking->quote($owner, $id, ['phone' => $wrong] + $manual) === 'bad_phone', "manual guest phone '$wrong' refused");
}
check($manualBooking->quote($owner, $id, ['guest_name' => ''] + $manual) === 'host_action_bad_guest'
    && $manualBooking->quote($owner, $id, ['notes' => str_repeat('a', 501)] + $manual) === 'host_action_bad_guest',
    'a missing name and long notes keep the general guest message');
check(!$guestBookings->findForUser($reservation, $owner) && !$host->findForOwner($guest, $reservation, $now)
    && $host->findForOwner($owner, $reservation, $now), 'guest and host ownership');
$pdo->exec("UPDATE properties SET name_en = 'Renamed' WHERE id = $id");
$summary = $guestBookings->findForUser($reservation, $guest);
check($summary['name_en'] === 'House', 'original listing name preserved');
check($summary['deposit_amount'] === '20.000', 'deposit rounded to two decimal places');
foreach (['UPDATE reservation_property_snapshots SET name_en = NULL', 'DELETE FROM reservation_property_snapshots'] as $sql) {
    try {
        $pdo->exec($sql);
        throw new RuntimeException('Unprotected snapshot');
    } catch (PDOException $error) {
        check($error->getCode() === '45000', 'snapshot rejects ' . strtok($sql, ' '));
    }
}
$pdo->exec("UPDATE reservations SET expires_at = '2020-01-01' WHERE id = $reservation");
$pdo->exec("UPDATE properties SET name_en = 'House' WHERE id = $id");
$replacement = $book($date, '2');
check(is_int($replacement), 'expired hold releases slot');

// Exercise the installed payment_ledger view before the offline gateway tests.
$pdo->exec("UPDATE reservations SET status = 'confirmed' WHERE id = $replacement");
$pdo->exec("INSERT INTO payments (reservation_id, amount, payment_method, payment_status, paid_at)
    VALUES ($replacement, 20.000, 'cash', 'paid', NOW()), ($replacement, 5.000, 'cash', 'failed', NULL)");
$adjustments = new HostPaymentAdjustment($pdo, $host);
$confirmed = $host->findForOwner($owner, $replacement, $now);
$collection = new HostPayment($pdo, bin2hex(random_bytes(32)));
$collectionReview = $collection->review($owner, $confirmed, [
    'expected_balance' => '79.990', 'expected_adjustment_version' => '0', 'mode' => 'full',
    'method' => 'cash', 'reference' => '', 'payment_notes' => '',
]);
check($collection->record($guest, $replacement, $collectionReview['token'], '1') === 'host_collection_review_expired'
    && $collection->record($owner, $reservation, $collectionReview['token'], '1') === 'host_collection_review_expired',
    'payment approval is bound to the owner and reservation');
check(!(new HostEarnings($pdo))->forReservation($guest, $replacement), 'payment history restricted to host');
check($host->upcoming($owner, $now)[0]['remaining_amount'] === '79.990'
    && $host->getByOwner($owner, $id, 'upcoming', $now, 1)[0]['remaining_amount'] === '79.990',
    'dashboard and reservation list agree');
$calendar = $host->overlapping($owner, $id, $now, $now->modify('+3 days'), $now);
check(array_column($calendar, 'remaining_amount', 'id') === [$reservation => '0.000', $replacement => '79.990'],
    'calendar balances for expired and confirmed stays');
check($adjustments->context($confirmed, 'refund', null) === null, 'no refund before cancellation');
$cancellation = new HostCancellation($pdo, $host);
$review = $cancellation->review($confirmed, $now, 'guest_request', '');
check($cancellation->cancel($guest, $id, $replacement, $review) === 'host_cancel_unavailable',
    'non-owner cannot cancel another host booking');
check($cancellation->cancel($owner, $id, $replacement, $review) === 'host_cancel_done', 'owner cancels booking');
$context = $adjustments->context($host->findForOwner($owner, $replacement, $now), 'refund', null);
$refund = $adjustments->review('refund', $context, [
    'expected' => $context['fingerprint'], 'amount' => '2.125', 'mode' => 'partial',
    'method' => 'cash', 'reference' => '', 'reason' => 'Partial refund',
]);
$refund['token'] = bin2hex(random_bytes(16));
check($adjustments->record($guest, $id, $replacement, 'refund', null, $refund) === 'host_adjustment_unavailable',
    'non-owner cannot record refunds');
check($adjustments->record($owner, $id, $replacement, 'refund', null, $refund) === 'host_adjustment_saved',
    'partial refund after cancellation');
$receipt = $guestBookings->findForUser($replacement, $guest);
check(count($receipt['payments']) === 2 && $receipt['paid_amount'] === '17.875'
    && $receipt['refunded_amount'] === '2.125', 'ledger deducts refunds and excludes failed payments');
$ownerReceipt = $host->findForOwner($owner, $replacement, $now);
check($receipt['remaining_amount'] === '0.000' && Payment::mills($ownerReceipt['remaining_amount']) === 0
    && Payment::mills($ownerReceipt['paid_amount']) === 17875,
    'guest and host agree after refund');
$custom = ['payment' => 'custom'] + $manual;
check($manualBooking->quote($owner, $id, ['amount' => '100'] + $custom) === 'host_action_bad_amount',
    'manual payment cannot exceed total');
$customQuote = $manualBooking->quote($owner, $id, ['amount' => '15.125'] + $custom);
check($customQuote['amount'] === '15.125' && $customQuote['remaining'] === '84.865',
    'manual custom payment uses exact balance');
$manualQuote = $manualBooking->quote($owner, $id, $manual);
check($manualQuote['total'] === '99.990' && $manualQuote['amount'] === '20.000'
    && $manualQuote['remaining'] === '79.990', 'manual deposit after cancellation');
check($manualBooking->book($owner, $id, $manual, $customQuote) === 'host_action_quote_changed',
    'changing payment requires a new review');
// The other answers of the review and booking steps.
foreach (['host_action_inactive' => [$guest, []], 'booking_bad_guests' => [$owner, ['guests' => '999']],
    'host_action_bad_range' => [$owner, ['type' => 'camping']], 'host_action_bad_amount' => [$owner, ['payment' => 'later']],
    'host_action_bad_method' => [$owner, ['method' => 'card']]] as $expected => [$person, $change]) {
    check($manualBooking->quote($person, $id, $change + $manual) === $expected, "the manual booking review answers $expected");
}
$unpaid = $manualBooking->quote($owner, $id, ['payment' => 'none', 'method' => '', 'guest_name' => ' Visitor ', 'notes' => ' '] + $manual);
check($unpaid['amount'] === '0.000' && $unpaid['remaining'] === '99.990' && $unpaid['method'] === null
    && $unpaid['name'] === 'Visitor' && $unpaid['notes'] === null, 'a booking without a payment needs no method');
check($manualBooking->quote($owner, $id, ['payment' => 'full'] + $manual)['remaining'] === '0.000', 'a full payment leaves nothing to pay');
check($manualBooking->book($owner, $id, ['payment_received' => ''] + $manual, $manualQuote) === 'host_action_payment_confirm'
    && $manualBooking->book($guest, $id, $manual, $manualQuote) === 'host_action_inactive'
    && $manualBooking->book($owner, $id, $manual, ['terms' => 'old'] + $manualQuote) === 'host_action_quote_changed'
    && !$pdo->query("SELECT 1 FROM reservations WHERE booking_source = 'manual'")->fetchColumn(),
    'no booking without the payment tick, for another person or with old terms');
check($manualBooking->book($owner, $id, $manual, $manualQuote) === 'host_action_booked'
    && !$properties->getVisible(null, $filters), 'manual booking blocks guest search');
check($manualQuote['phone'] === '+962791234567' && $pdo->query("SELECT manual_guest_phone FROM reservations
    WHERE booking_source = 'manual'")->fetchAll(PDO::FETCH_COLUMN) === ['+962791234567'], 'manual guest phone saved in one form');

$nightDate = $now->modify('+5 days')->format('Y-m-d');
$checkoutDate = $now->modify('+6 days')->format('Y-m-d');
$nightFilters = ['date' => $nightDate, 'type' => 'overnight', 'guests' => 4, 'city' => 'Amman'];
$matches = $properties->getVisible(1, $nightFilters, $guest);
check(count($matches) === 1 && $matches[0]['price'] === '140.000'
    && !isset($matches[0]['check_in']), 'combined filters preserve selected rate and listing fields');
check($properties->getVisible()[0]['price'] === '99.990'
    && $properties->getVisible(null, ['type' => 'overnight'])[0]['price'] === '140.000', 'prices without date');
check(!$properties->getVisible(null, ['date' => $now->modify('+11 days')->format('Y-m-d')] + $nightFilters),
    'search respects booking window');
$pdo->exec("INSERT INTO blocked_dates (property_id,start_datetime,end_datetime)
    VALUES ($id,'$checkoutDate 09:00','$checkoutDate 10:00')");
check(count($properties->getVisible(null, $nightFilters)) === 1, 'closure at checkout does not overlap');
$pdo->exec("UPDATE blocked_dates SET start_datetime='$checkoutDate 08:59' WHERE property_id=$id");
check(!$properties->getVisible(null, $nightFilters), 'overnight search checks next morning');

$optionId = (int) $availability->findActiveOption($id, 'day_use')['id'];
$pdo->exec("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
    guests_count, total_price, deposit_amount, payment_type, status)
    SELECT IF(seq <= 102,$guest,$admin),$optionId,'2020-01-01' + INTERVAL seq DAY,
    '2020-01-02' + INTERVAL seq DAY,1,100,20,'full','confirmed' FROM seq_1_to_103");
$firstDue = (int) $pdo->query("SELECT MIN(id) FROM reservations WHERE start_datetime < '2021-01-01'")->fetchColumn();
// These must keep their status: an unpaid stay, a cancelled stay, and one that ends a second from now.
$soon = $now->modify('+1 second')->format('Y-m-d H:i:s');
$pdo->exec("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
    guests_count, total_price, deposit_amount, payment_type, status)
    SELECT $guest,$optionId,'2020-06-01' + INTERVAL seq DAY, IF(seq = 3, '$soon', '2020-06-02' + INTERVAL seq DAY),
    1,100,20,'full',ELT(seq,'pending','cancelled','confirmed') FROM seq_1_to_3");
$notDue = $pdo->lastInsertId();
$completed = static fn() => (int) $pdo->query("SELECT COUNT(*) FROM reservations
    WHERE status='completed' AND completed_at=end_datetime")->fetchColumn();
Reservation::completeDue($pdo, $now, $admin, $firstDue);
check($completed() === 0, 'guest cannot complete another guest booking');
Reservation::completeDue($pdo, $now, $guest, $firstDue);
check($completed() === 1, 'single booking completion');
Reservation::completeDue($pdo, $now, $guest);
check($completed() === 102, 'guest completion finishes every due stay and excludes other accounts');
Reservation::completeDue($pdo, $now, $guest, asHost: true);
check($completed() === 102, 'unrelated host cannot complete stays');
Reservation::completeDue($pdo, $now, $owner, asHost: true);
check($completed() === 103, 'owner completes remaining due stays only');
check($pdo->query("SELECT status FROM reservations WHERE id >= $notDue AND completed_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)
    === ['pending', 'cancelled', 'confirmed'], 'an unpaid, cancelled or running stay is not completed');
$pdo->exec("UPDATE reservations SET status = 'cancelled' WHERE id >= $notDue");
$reviews = new PropertyReview($pdo);
check($reviews->save($owner, $firstDue, 'create', '5', 'Test') === 'review_unavailable'
    && $reviews->save($guest, $replacement, 'create', '5', 'Test') === 'review_unavailable',
    'reviews require a completed stay by this guest');
check($reviews->save($guest, $firstDue, 'create', '4', 'Test') === 'review_created'
    && $reviews->save($guest, $firstDue, 'create', '4', 'Test') === 'review_exists',
    'one review per stay');
check($reviews->save($admin, $firstDue, 'edit', '1', 'Test') === 'review_unavailable'
    && $reviews->save($guest, $firstDue, 'edit', '5', 'Updated') === 'review_updated',
    'only the original guest can edit the review');

// Cover the second batch and verify result order across the boundary.
$pdo->exec("INSERT INTO properties (owner_id,category_id,name_ar,name_en,description_ar,description_en,
    city_ar,city_en,address_ar,address_en,capacity,approval_status)
    SELECT $owner,1,'دار','House','وصف','Test','عمان','Amman','شارع','Street',4,'approved' FROM seq_1_to_501");
$pdo->exec("INSERT INTO booking_options (property_id,booking_type,price,check_in,check_out)
    SELECT id,'day_use',100,'10:00','18:00' FROM properties WHERE id <> $id");
$expected = $pdo->query("SELECT id FROM properties WHERE id <> $id ORDER BY id DESC")->fetchAll(PDO::FETCH_COLUMN);
check(array_column($properties->getVisible(null, $filters), 'id') === $expected,
    'search keeps order across batches and excludes the held slot in the last batch');

check($listings->save($owner, $data, $options, [], []) === null, 'new listing for rejection review');
$pending = $listingReview->getPending();
$rejectId = (int) $pending[0]['id'];
$version = $listingReview->getDetails($rejectId)['version'];
check($listingReview->decide($rejectId, $admin, 'rejected', '', $version) === 'invalid_reason',
    'rejection requires a reason');
$reason = 'Please correct the address';
check($listingReview->decide($rejectId, $admin, 'rejected', $reason, $version) === null
    && !$properties->findVisible($rejectId) && !$listingReview->getDetails($rejectId)
    && $pdo->query("SELECT rejection_reason FROM properties WHERE id=$rejectId AND approval_status='rejected'")->fetchColumn() === $reason,
    'admin rejection keeps the reason and hides the listing');
