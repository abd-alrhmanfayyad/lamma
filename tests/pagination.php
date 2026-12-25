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
    ob_start();
    require __DIR__ . '/../includes/layout/page-links.php';
    return ob_get_clean();
};
// Prints the page links of a reservation list. The host lists do not know the page count.
$showListLinks = static function (int $page, bool $hasNext, ?int $pageCount = null): string {
    $lang = array_merge(require __DIR__ . '/../languages/en.php', require __DIR__ . '/../languages/reservations_en.php');
    [$locale, $dir] = ['en', 'ltr'];
    $filters = ['filter' => 'all', 'page' => $page];
    [$pagesFile, $pagesLabel, $pagesClass] = ['reservations.php', 'Booking pages', 'host-pages'];
    ob_start();
    require __DIR__ . '/../includes/layout/page-links.php';
    return ob_get_clean();
};
$arrow = static function (string $name): string {
    ob_start();
    icon($name);
    return ob_get_clean();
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
    check($none === ['places' => [], 'page' => 1, 'page_count' => 1], 'an empty list has one empty page');

    $filters = ['category' => 1, 'city' => 'عمّان & "100%"', 'guests' => 2, 'date' => '2027-01-10', 'type' => 'day_use',
        'sort' => 'price_low', 'page' => 2];
    $middle = $showLinks(Property::pageOf($places, '2'), $filters, 'en');
    // A link holds text only, so compare the values as text.
    $expected = static fn (int $page, string $locale): array => array_map('strval', array_replace($filters, ['page' => $page, 'lang' => $locale]));
    check($linkQueries($middle) == [$expected(1, 'en'), $expected(3, 'en')], 'page links keep every filter, the category, the sort and the language');
    check(substr_count($middle, 'aria-current="page"') === 1 && str_contains($middle, '<bdi aria-current="page">2 / 3</bdi>'),
        'the current page is marked');
    check(str_contains($middle, $arrow('left') . ' Previous page') && str_contains($middle, 'Next page ' . $arrow('right')), 'English arrows');
    $middle = $showLinks(Property::pageOf($places, '2'), $filters, 'ar');
    check(str_contains($middle, $arrow('right') . ' الصفحة السابقة') && str_contains($middle, 'الصفحة التالية ' . $arrow('left')), 'Arabic arrows');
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
    check(str_contains($links, '<bdi aria-current="page">2</bdi>') && str_contains($links, 'class="d-flex flex-wrap host-pages" aria-label="Booking pages"')
        && !str_contains($links, 'icons.svg'), 'a host list shows only the page number and no arrows');
    check(substr_count($showListLinks(1, true), '<a ') === 1 && substr_count($showListLinks(3, false), '<a ') === 1
        && $showListLinks(1, false) === '', 'the first and last page of a host list have one link and a single page has none');
    check(str_contains($showListLinks(2, true, 3), '<bdi aria-current="page">2 / 3</bdi>'), 'a list that knows its page count shows it');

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
