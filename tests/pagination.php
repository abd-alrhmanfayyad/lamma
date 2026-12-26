<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/properties/Property.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/favorites/favorite-intent.php';

$properties = new Property($pdo);
$ids = static fn (array $places): array => array_map('intval', array_column($places, 'id'));

// Prints the page links the way index.php does.
$showLinks = static function (array $results, array $filters, string $locale): string {
    $lang = array_merge(require __DIR__ . "/../languages/$locale.php", require __DIR__ . "/../languages/reservations_$locale.php");
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $page = $results['page'];
    $pageCount = $results['page_count'];
    $previousPhotos = $results['previous_photos'];
    $nextPhotos = $results['next_photos'];
    ob_start();
    require __DIR__ . '/../includes/layout/page-links.php';
    return ob_get_clean();
};
// Prints the page links of a reservation list. The host lists do not know the page count.
$showListLinks = static function (int $page, bool $hasNext, ?int $pageCount = null, string $pagesFile = 'reservations.php',
    string $locale = 'en'): string {
    $lang = array_merge(require __DIR__ . "/../languages/$locale.php", require __DIR__ . "/../languages/reservations_$locale.php");
    $dir = $locale === 'ar' ? 'rtl' : 'ltr';
    $filters = ['filter' => 'all', 'page' => $page];
    $pagesLabel = 'Booking pages';
    ob_start();
    require __DIR__ . '/../includes/layout/page-links.php';
    return ob_get_clean();
};
$pageText = static function (string $html): string {
    preg_match('/aria-current="page">(.*?)<\/span>/s', $html, $match);
    return trim(preg_replace('/\s+/', ' ', strip_tags($match[1])));
};
// Returns the parameters of each link, and checks that the link goes to the results.
$linkQueries = static function (string $html): array {
    preg_match_all('/<a href="([^"]+)"/', $html, $matches);
    return array_map(static function (string $link): array {
        $link = html_entity_decode($link);
        check(str_starts_with($link, 'index.php?') && str_ends_with($link, '#results'), 'a page link goes to the results');
        parse_str(parse_url($link, PHP_URL_QUERY), $query);
        return $query;
    }, $matches[1]);
};

$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO users (name, email, password_hash) VALUES ('Test', ?, 'x')")
        ->execute([bin2hex(random_bytes(8)) . '@example.test']);
    $user = (int) $pdo->lastInsertId();
    // 30 places. Many share a price, so the order of equal places matters too.
    $all = $options = [];
    for ($number = 1; $number <= 30; $number++) {
        $pdo->exec("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
            city_ar, city_en, address_ar, address_en, capacity, approval_status)
            VALUES ($user, 1, 'شاليه $number', 'Chalet $number', 'وصف', 'Test', 'عمّان', 'Amman', 'شارع', 'Street', 4, 'approved')");
        $id = (int) $pdo->lastInsertId();
        $price = 50 + $number % 3;
        $pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
            VALUES ($id, 'day_use', $price, '10:00', '18:00')");
        $all[] = $id;
        $options[$id] = (int) $pdo->lastInsertId();
    }

    foreach (array_keys(Property::SORTS) as $sort) {
        $places = $properties->getVisible(1, ['sort' => $sort]);
        $pages = array_map(static fn (string $page): array => Property::pageOf($places, $page), ['1', '2', '3']);
        $shown = array_map(static fn (array $results): array => $ids($results['places']), $pages);
        check(array_map('count', $shown) === [12, 12, 6] && $pages[0]['page_count'] === 3,
            "30 places by $sort make pages of 12, 12 and 6");
        check(array_intersect($shown[0], $shown[1]) === [] && array_merge(...$shown) === $ids($places)
            && count(array_unique(array_merge(...$shown))) === 30, "no place by $sort is repeated or missing");
    }

    $places = $properties->getVisible();
    $pageNumber = static fn (mixed $requested): int => Property::pageOf($places, $requested)['page'];
    foreach (['a missing' => null, 'an empty' => '', 'a zero' => '0', 'a negative' => '-2', 'a text' => 'abc',
        'a mixed' => '2abc', 'a decimal' => '2.5', 'an array' => ['2']] as $label => $requested) {
        check($pageNumber($requested) === 1, "$label page shows page 1");
    }
    check($pageNumber('3') === 3 && $pageNumber('4') === 3 && $pageNumber('99999999999999999999') === 3,
        'a page after the last one shows the last page');
    $none = Property::pageOf([], '5');
    check($none['places'] === [] && $none['page'] === 1 && $none['page_count'] === 1
        && $none['previous_photos'] === [] && $none['next_photos'] === [], 'an empty list has one empty page');

    // Give each place a distinct cover in its current sort order.
    foreach (array_keys($places) as $i) {
        $places[$i]['image_path'] = "cover-$i.jpg";
    }
    $first = Property::pageOf($places, '1');
    $second = Property::pageOf($places, '2');
    $last = Property::pageOf($places, '3');
    check($first['previous_photos'] === [] && $first['next_photos'] === ['cover-12.jpg', 'cover-13.jpg'],
        'the first page previews the start of page two');
    check($second['previous_photos'] === ['cover-0.jpg', 'cover-1.jpg']
        && $second['next_photos'] === ['cover-24.jpg', 'cover-25.jpg'], 'the middle page previews both neighbours');
    check($last['previous_photos'] === $first['next_photos'] && $last['next_photos'] === [],
        'the last page previews only the previous page');
    $single = $showLinks(Property::pageOf(array_slice($places, 0, 13), '1'), [], 'en');
    check(substr_count($single, '<img ') === 1 && str_contains($single, 'src="cover-12.jpg"')
        && str_contains($single, 'alt="" width="49" height="49" loading="lazy"'), 'a single place gets one decorative photo');
    $missing = $places;
    $missing[12]['image_path'] = null;
    $missing[13]['image_path'] = 'villa & "pool".jpg';
    $preview = $showLinks(Property::pageOf($missing, '1'), [], 'en');
    check(str_contains($preview, 'icons.svg#host') && substr_count($preview, '<img ') === 1
        && str_contains($preview, 'villa &amp; &quot;pool&quot;.jpg'), 'a missing photo keeps its slot beside the escaped second photo');

    $filters = ['category' => 1, 'city' => 'عمّان & "100%"', 'guests' => 2, 'date' => '2027-01-10', 'type' => 'day_use',
        'sort' => 'price_low', 'page' => 2];
    $middle = $showLinks(Property::pageOf($places, '2'), $filters, 'en');
    // Query parameters are strings.
    $expected = static fn (int $page, string $locale): array => array_map('strval', array_replace($filters, ['page' => $page, 'lang' => $locale]));
    check($linkQueries($middle) == [$expected(1, 'en'), $expected(3, 'en')], 'page links keep every filter, the category, the sort and the language');
    check(substr_count($middle, 'aria-current="page"') === 1 && $pageText($middle) === 'Page 2 of 3',
        'the current page is marked');
    preg_match_all('/<img src="([^"]+)"/', $middle, $images);
    check($images[1] === [...$second['previous_photos'], ...$second['next_photos']], 'both pairs are rendered in order');
    check(preg_match('/rel="prev" aria-label="Previous page".*?icons.svg#left.*?rel="next" aria-label="Next page".*?icons.svg#right/s', $middle),
        'English arrows');
    $middle = $showLinks(Property::pageOf($places, '2'), $filters, 'ar');
    check($pageText($middle) === 'الصفحة 2 من 3'
        && preg_match('/rel="prev" aria-label="الصفحة السابقة".*?icons.svg#right.*?rel="next" aria-label="الصفحة التالية".*?icons.svg#left/s', $middle),
        'Arabic count and arrows');
    check($linkQueries($middle) == [$expected(1, 'ar'), $expected(3, 'ar')], 'Arabic links keep the filters too');
    check($linkQueries($showLinks(Property::pageOf($places, '1'), [], 'en')) == [['page' => '2', 'lang' => 'en']]
        && $linkQueries($showLinks(Property::pageOf($places, '3'), [], 'en')) == [['page' => '2', 'lang' => 'en']],
        'the first page has no previous link and the last page has no next link');
    check($showLinks(Property::pageOf(array_slice($places, 0, 12), '1'), [], 'en') === ''
        && $showLinks($none, [], 'en') === ''
        && $showLinks(Property::pageOf(array_slice($places, 0, 13), '1'), [], 'en') !== '', 'one page has no page links');

    // The host lists only know whether there is a next page.
    $links = $showListLinks(2, true);
    check(str_contains($links, 'href="reservations.php?filter=all&amp;page=1&amp;lang=en"')
        && str_contains($links, 'href="reservations.php?filter=all&amp;page=3&amp;lang=en"'), 'a host list links to the page before and after');
    check($pageText($links) === 'Page 2' && str_contains($links, 'aria-label="Booking pages"')
        && substr_count($links, 'icons.svg#date') === 2 && !str_contains($links, '<img'), 'host bookings show calendar icons and no total');
    $earnings = $showListLinks(4, true, null, 'earnings.php', 'ar');
    check($pageText($earnings) === 'الصفحة 4' && substr_count($earnings, 'icons.svg#wallet') === 2
        && !str_contains($earnings, '#results'), 'host earnings show a wallet and no total');
    check(substr_count($showListLinks(1, true), '<a ') === 1 && substr_count($showListLinks(3, false), '<a ') === 1
        && $showListLinks(1, false) === '', 'the first and last page of a host list have one link and a single page has none');
    check($pageText($showListLinks(2, true, 3)) === 'Page 2 of 3', 'a list that knows its page count shows it');
    $users = $showListLinks(1, true, 3, 'users.php');
    check(str_contains($users, 'icons.svg#people') && str_contains($users, 'users.php?filter=all&amp;page=2&amp;lang=en#results'),
        'admin users keep the results anchor and use a people icon');

    // Close and book places from the first page, so LIMIT 12 in the SQL would leave holes there.
    $day = Property::bookingClock()->modify('+3 days');
    $date = $day->format('Y-m-d');
    $newest = array_reverse($all);
    [$booked, $blocked, $closed] = [$newest[0], $newest[5], $newest[11]];
    $pdo->exec("INSERT INTO reservations (user_id, booking_option_id, start_datetime, end_datetime,
        guests_count, total_price, deposit_amount, payment_type, status)
        VALUES ($user, {$options[$booked]}, '$date 10:00', '$date 18:00', 1, 50, 10, 'full', 'confirmed')");
    $pdo->exec("INSERT INTO blocked_dates (property_id, start_datetime, end_datetime)
        VALUES ($blocked, '$date 00:00', '$date 23:00')");
    $pdo->exec("INSERT INTO property_weekly_closures (property_id, day_of_week)
        VALUES ($closed, " . ((int) $day->format('N') - 1) . ')');
    $free = array_values(array_diff($newest, [$booked, $blocked, $closed]));
    $available = $properties->getVisible(null, ['date' => $date, 'type' => 'day_use']);
    $first = Property::pageOf($available, '1');
    $second = Property::pageOf($available, '2');
    $third = Property::pageOf($available, '3');
    check(count($available) === 27 && $first['page_count'] === 3, 'a date search counts only the available places');
    check(count($first['places']) === 12 && count($second['places']) === 12 && count($third['places']) === 3,
        'a date search fills every page before the last one');
    check($ids([...$first['places'], ...$second['places'], ...$third['places']]) === $free,
        'a date search shows each available place once and no booked place');
} finally {
    $pdo->rollBack();
}

// After saving or removing a favorite, the visitor returns to the same page of results.
$input = ['page' => 'index', 'results_page' => '2', 'city' => 'Amman', 'sort' => 'rating'];
check(favoriteReturnUrl('index', 7, $input, 'en') === 'index.php?lang=en&city=Amman&sort=rating&page=2#stay-7',
    'a favorite returns to the same page of results');
check(favoriteReturnUrl('property', 7, ['from' => 'index'] + $input, 'en')
    === 'property.php?id=7&lang=en&city=Amman&sort=rating&page=2&from=index', 'a favorite on the property page keeps the page of results');
foreach (['abc', '-1', '0', ['2']] as $wrong) {
    check(favoriteReturnUrl('index', 7, ['results_page' => $wrong], 'ar') === 'index.php?lang=ar#stay-7', 'a wrong page is left out');
}
$showButton = static function (array $filters): string {
    $lang = require __DIR__ . '/../languages/en.php';
    $locale = 'en';
    $favoritePage = 'index';
    $favoriteProperty = ['id' => 7, 'name_en' => 'Chalet'];
    $_SESSION['csrf'] = 'test';
    ob_start();
    require __DIR__ . '/../includes/favorites/favorite-button.php';
    unset($_SESSION['csrf']);
    return ob_get_clean();
};
check(str_contains($showButton(['page' => 2]), 'name="results_page" value="2"')
    && str_contains($showButton(['page' => 2]), 'name="page" value="index"')
    && !str_contains($showButton([]), 'results_page'), 'the favorite button sends the page of results');
