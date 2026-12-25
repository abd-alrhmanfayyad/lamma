<?php
if (PHP_SAPI !== 'cli' || !isset($pdo)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../classes/LanguageText.php';
require_once __DIR__ . '/../classes/properties/Category.php';
require_once __DIR__ . '/../classes/properties/HostProperty.php';
require_once __DIR__ . '/../classes/admin/AdminProperty.php';
require_once __DIR__ . '/../classes/property-edits/PropertyEditRequest.php';
require_once __DIR__ . '/../includes/forms/listing-input.php';
require_once __DIR__ . '/../includes/helpers.php';

foreach (['شاليه' => 'one word', 'شاليه 5 نجوم' => 'numbers', 'شاليه ٥ نجوم' => 'Arabic numbers', 'مَزْرَعَةُ الزَّيْتُون' => 'tashkeel',
    'شـــاليه' => 'tatweel', "بيت كبير.\r\nقريب من البحر؟ (نعم)، 100%!" => 'new lines and punctuation', 'مسبح 🏊‍♀️🇯🇴' => 'emoji',
    'واي فاي' => 'a foreign word in Arabic letters', 'چاليه ڤيلا' => 'letters for foreign sounds'] as $text => $label) {
    check(LanguageText::fits($text, 'ar'), "Arabic text with $label");
}
foreach (['Chalet' => 'one word', 'Café Olé' => 'é', "Cafe\u{0301}" => 'é in two parts', 'Villa ٥' => 'Arabic numbers', 'Room 5' => 'numbers',
    "Big house.\nNear the sea? (Yes), 100%!" => 'new lines and punctuation', 'Pool 🏊‍♀️🇯🇴' => 'emoji',
    "Chalet \u{064E}" => 'tashkeel'] as $text => $label) {
    check(LanguageText::fits($text, 'en'), "English text with $label");
}
foreach (['Chalet' => 'the other language', 'شاليه WiFi' => 'mixed languages', 'شاليهA' => 'one Latin letter', 'شاليه é' => 'é',
    '123' => 'only numbers', '٤٥٦' => 'only Arabic numbers', '!!! ---' => 'only symbols', '🏊‍♀️' => 'only emoji', "\u{064E}\u{0651}" => 'only tashkeel',
    'ـــ' => 'only tatweel', 'شاليه Дом' => 'Cyrillic', 'شاليه 家' => 'Chinese', 'شاليه βήτα' => 'Greek', "شاليه\xff" => 'broken text',
    '' => 'no text'] as $text => $label) {
    // PHP turns array keys such as "123" into integers.
    check(!LanguageText::fits((string) $text, 'ar'), "refuse Arabic text with $label");
}
foreach (['شاليه' => 'the other language', 'Chalet شاليه' => 'mixed languages', 'Chaletش' => 'one Arabic letter', '123' => 'only numbers',
    '٤٥٦' => 'only Arabic numbers', '!!! ---' => 'only symbols', '🏊‍♀️' => 'only emoji', 'Дом' => 'Cyrillic', 'Chalet 家' => 'Chinese',
    'Chalet β' => 'Greek', "Chalet\xff" => 'broken text', '' => 'no text'] as $text => $label) {
    check(!LanguageText::fits((string) $text, 'en'), "refuse English text with $label");
}

// The browser must not refuse a text that the server accepts, so both files use the same two rules.
$script = file_get_contents(__DIR__ . '/../assets/js/language-fields.js');
check(str_contains($script, '[\P{L}\u0640]') && str_contains($script, 'Script_Extensions=Arabic') && str_contains($script, 'Script_Extensions=Latin'),
    'the browser counts the same letters as the server');

foreach (require __DIR__ . '/../database/seeders/data/properties.php' as $key => $demo) {
    check(LanguageText::errors(['name', 'description', 'city', 'address'], $demo) === [], "the demo listing $key fits the rule");
}
foreach (JordanCity::ALL as $key => $city) {
    check(LanguageText::errors(['city'], ['city_ar' => $city['ar'], 'city_en' => $city['en']]) === [], "the city $key fits the rule");
}
foreach (['categories', 'amenities'] as $table) {
    foreach ($pdo->query("SELECT name_ar, name_en FROM $table", PDO::FETCH_ASSOC) as $row) {
        check(LanguageText::errors(['name'], $row) === [], "{$row['name_en']} in $table fits the rule");
    }
}

// The add form of the host and of the admin.
$form = ['category_id' => '1', 'capacity' => '6', 'deposit' => '20', 'latitude' => '32.336789', 'longitude' => '35.754321',
    'name_ar' => 'بيت', 'name_en' => 'House', 'description_ar' => 'وصف', 'description_en' => 'Text', 'city' => 'Ajloun'];
$read = static function (array $changes, ?array $saved = null, ?array $draft = null) use ($form): array {
    $errors = [];
    $data = readListingPlace($changes + $form, [['id' => 1]], JordanCity::choices($saved), $saved, $errors, $draft);
    return [$data + ['booking_window_days' => 30], $errors];
};
check($read([])[1] === [], 'a new listing in the right languages is accepted');
$allWrong = ['name_ar' => 'House', 'name_en' => 'بيت', 'description_ar' => 'فيه WiFi', 'description_en' => '100%'];
check($read($allWrong)[1] === ['name_ar' => 'text_not_arabic', 'name_en' => 'text_not_english',
    'description_ar' => 'text_not_arabic', 'description_en' => 'text_not_english'], 'every wrong field has its own error');
check($read(['name_ar' => ''])[1] === ['missing_text'], 'an empty field keeps its own error');
check($read(['name_ar' => 'House', 'city' => 'Cairo'])[1] === ['name_ar' => 'text_not_arabic', 0 => 'bad_city'],
    'other errors stay in the list');

$addUser = static function (string $role) use ($pdo): int {
    $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Language user', ?, 'x', ?)")
        ->execute([bin2hex(random_bytes(8)) . '@example.test', $role]);
    return (int) $pdo->lastInsertId();
};
$owner = $addUser('user');
$adminId = $addUser('admin');
$host = new HostProperty($pdo);
$admin = new AdminProperty($pdo);
$options = ['day_use' => ['price' => '100', 'in' => '10:00', 'out' => '18:00']];

// A listing from before the rule. Its Arabic description has an English word and a new line.
$pdo->prepare("INSERT INTO properties (owner_id, category_id, name_ar, name_en, description_ar, description_en,
    city_ar, city_en, address_ar, address_en, latitude, longitude, capacity, deposit_percentage)
    VALUES (?, 1, 'شاليه VIP', 'House', ?, 'Text', 'عجلون', 'Ajloun', '', '', 32.33, 35.75, 6, 20)")
    ->execute([$owner, "فيه WiFi\nومسبح"]);
$id = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO booking_options (property_id, booking_type, price, check_in, check_out)
    VALUES ($id, 'day_use', 100, '10:00', '18:00')");
$old = $admin->find($id);
$same = ['name_ar' => ' شاليه VIP ', 'description_ar' => "فيه WiFi\r\nومسبح", 'latitude' => '32.33', 'longitude' => '35.75'];

[$data, $errors] = $read($same + ['capacity' => '9'], $old);
check($errors === [] && $host->save($owner, $data, $options, [], [], $id) === null && (int) $admin->find($id)['capacity'] === 9
    && $admin->find($id)['name_ar'] === 'شاليه VIP', 'an old wrong text that did not change does not block a host edit');
check($read(['name_ar' => 'شاليه VIP 2'] + $same, $old)[1] === ['name_ar' => 'text_not_arabic'],
    'a changed text must follow the rule, even when the old one was wrong');
check($read(['name_en' => 'شاليه VIP'] + $same, $old)[1] === ['name_en' => 'text_not_english'],
    'an old text is only allowed in its own field');
[$data, $errors] = $read($same + ['capacity' => '7'], $admin->find($id));
check($errors === [] && $admin->update($id, $adminId, $data, $options, []) === null && (int) $admin->find($id)['capacity'] === 7,
    'an old wrong text does not block an admin edit');
check($read($allWrong, $old)[1] !== [] && count($read($allWrong, $old)[1]) === 4, 'editing checks all four fields');

// The edit request of a published listing, and a second version of the same request.
$pdo->exec("UPDATE properties SET approval_status = 'approved' WHERE id = $id");
$edits = new PropertyEditRequest($pdo);
$published = $edits->getPublishedForOwner($id, $owner);
[$data, $errors] = $read($same + ['capacity' => '8'], $published['place']);
unset($data['booking_window_days']);
$request = $edits->submit($id, $owner, ['place' => $data] + $published);
check($errors === [] && is_array($request), 'an old wrong text does not block an edit request');
$draft = ['name_ar' => 'بيت VIP'] + $data;
check($read(['name_ar' => 'بيت VIP'] + $same, $published['place'])[1] === ['name_ar' => 'text_not_arabic']
    && $read(['name_ar' => 'بيت VIP'] + $same, $published['place'], $draft)[1] === [],
    'a request sent before the rule can be opened and changed too');

$categories = new Category($pdo);
check($categories->create('Tents', 'Tents') === 'category_wrong_language' && $categories->create('خيم', 'خيم') === 'category_wrong_language'
    && $categories->create('خيم VIP', 'Tents') === 'category_wrong_language' && $categories->create('123', '456') === 'category_wrong_language',
    'a category needs the right language in both fields');
check($categories->languageErrors('Tents', 'خيم') === ['name_ar' => 'text_not_arabic', 'name_en' => 'text_not_english'],
    'both category names can be wrong');
check($categories->create('خيم', 'Tents') === null, 'a category in the right languages is added');
$tents = (int) $pdo->lastInsertId();
check($categories->update($tents, 'Camps', 'Camps') === 'category_wrong_language' && $categories->find($tents)['name_ar'] === 'خيم',
    'renaming a category follows the rule');
$pdo->exec("UPDATE categories SET name_ar = 'خيم VIP' WHERE id = $tents");
check($categories->update($tents, 'خيم VIP', 'Camps') === null && $categories->update($tents, 'خيم VIPs', 'Camps') === 'category_wrong_language',
    'an old wrong category name stays until it changes');
$categories->delete($tents);

// What the forms print for the browser.
foreach (['ar', 'en'] as $locale) {
    $before = $GLOBALS['lang'] ?? null;
    $GLOBALS['lang'] = $text = require __DIR__ . "/../languages/host_$locale.php";
    check(str_contains($text['text_not_arabic'], '"واي فاي"') && str_contains($text['text_not_arabic'], '"WiFi"'),
        "the message in $locale gives an example");
    ob_start();
    languageAttributes('name_ar', ['name_ar' => 'text_not_arabic'], $old);
    languageError('name_ar', ['name_ar' => 'text_not_arabic']);
    languageError('name_en', ['name_ar' => 'text_not_arabic']);
    $html = ob_get_clean();
    check(str_contains($html, 'data-language="ar"') && str_contains($html, 'aria-invalid="true"')
        && str_contains($html, 'aria-describedby="name_ar-error"') && substr_count($html, 'role="alert"') === 1
        && str_contains($html, 'data-old-texts="[&quot;شاليه VIP&quot;]"'), "the error is linked to its field in $locale");
    ob_start();
    languageAttributes('name_en', [], $old);
    check(!str_contains(ob_get_clean(), 'data-old-texts'), "a correct old text needs no exception in $locale");
    $GLOBALS['lang'] = $before;
}
