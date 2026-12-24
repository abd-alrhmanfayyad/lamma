<?php

// The quoted base price is for day use, except for overnight-only cabins.
// The last two values are an approximate latitude and longitude.
$listings = [
    'sukun' => [
        'host01', 'Chalets', 'شاليه سكون', 'Sukun Chalet', 'السلط', 'Salt', 'تلال السرو', 'Cypress Hills', 8, 120, 20,
        'بيت حجري بأبواب مقوّسة بتفتح على مسبح خاص بين أشجار الزيتون. الجلسة الخارجية مناسبة لفطور هادي وإطلالة على تلال السلط.',
        'Arched doors open onto a private pool among olive trees. Start the morning on the terrace overlooking the hills of Salt.',
        ['Swimming Pool', 'Garden', 'Wi-Fi', 'Air Conditioning'], '32.045000', '35.735000',
    ],
    'yasmin' => [
        'host02', 'Farms', 'مزرعة الياسمين', 'Jasmine Farm', 'عمّان', 'Amman', 'طريق البساتين', 'Orchard Road', 16, 150, 25,
        'عريشة ياسمين جنب المسطح الأخضر، ومسبح وجلسة للشوي. مساحة واسعة للّمة العائلية مع مطبخ قريب من الحديقة.',
        'A jasmine-covered pergola borders a broad lawn. A pool, barbecue area and garden-side kitchen make family gatherings easy.',
        ['Swimming Pool', 'Garden', 'BBQ Area', 'TV', 'Air Conditioning'], '31.905000', '35.835000',
    ],
    'sindian' => [
        'host03', 'Cabins', 'أكواخ السنديان', 'Sindian Cabins', 'عجلون', 'Ajloun', 'درب السنديان', 'Oak Trail', 4, 85, 20,
        'كوخ خشبي بواجهة زجاجية مثلثة بين أشجار السنديان. اقعد على الشرفة مع قهوتك، أو حضّر العشا بالمطبخ الصغير.',
        'A timber A-frame tucked among oak trees, with a glass front, a deck for morning coffee and a compact kitchen.',
        ['Wi-Fi', 'Garden'], '32.345000', '35.735000',
    ],
    'ghurub' => [
        'host04', 'Chalets', 'شاليه الغروب', 'Sunset Chalet', 'البحر الميت', 'Dead Sea', 'مرتفعات الغروب', 'Sunset Heights', 10, 180, 30,
        'المسبح ممتد باتجاه البحر الميت، وقدامه جلسة مفتوحة للغروب. الصالة المكيّفة قريبة من التراس ومناسبة للاستراحة وقت الظهر.',
        'Watch the sun set over the Dead Sea from the infinity pool. The air-conditioned lounge opens directly onto the terrace.',
        ['Swimming Pool', 'Wi-Fi', 'Air Conditioning', 'TV'], '31.715000', '35.605000',
    ],
    'zaytoun' => [
        'host03', 'Farms', 'مزرعة الزيتون', 'Olive Grove Farm', 'جرش', 'Jerash', 'طريق المعصرة', 'Olive Press Road', 14, 110, 15,
        'بيت ريفي بشبابيك زرقاء وسط بستان زيتون. شواية حجرية وجلسة مظللة للغدا، ومساحة للمشي بين الشجر.',
        'Blue shutters frame a stone farmhouse in an olive grove. Grill lunch outdoors, dine in the shade and stroll among the trees.',
        ['Garden', 'BBQ Area', 'TV'], '32.290000', '35.880000',
    ],
    'marjan' => [
        'host05', 'Villas', 'فيلا المرجان', 'Coral Villa', 'العقبة', 'Aqaba', 'حي المرجان', 'Coral Quarter', 12, 220, 30,
        'فيلا من طابقين مع مسبح خاص محاط بالنخل وإطلالة على جبال العقبة. الصالة الواسعة بتجمع العيلة على طاولة سفرة وحدة.',
        'A two-storey villa with a palm-lined pool and views of the mountains of Aqaba. Gather for dinner in the spacious open living area.',
        ['Swimming Pool', 'Wi-Fi', 'TV', 'Air Conditioning', 'Garden'], '29.545000', '35.015000',
    ],
    'tilal' => [
        'host01', 'Chalets', 'شاليه تلال', 'Tilal Chalet', 'مادبا', 'Madaba', 'درب السنابل', 'Wheat Trail', 6, 95, 20,
        'شاليه حجري صغير على طرف الحقول. فيه مسبح صغير وتراس مظلل بالقصب مع مساحة للشوي وقعدة بعد العصر.',
        'A small stone chalet on the edge of the fields. Enjoy the plunge pool and a late afternoon barbecue on the reed-shaded terrace.',
        ['Swimming Pool', 'Air Conditioning', 'BBQ Area'], '31.700000', '35.775000',
    ],
    'layl' => [
        'host02', 'Chalets', 'شاليه ليل', 'Layl Chalet', 'عمّان', 'Amman', 'ضاحية التلال', 'Hills District', 8, 140, 25,
        'واجهة زجاجية بتطل على مسبح مضاء بالمساء. الصالة بطابع عصري وفيها تلفزيون، والمطبخ مفتوح على طاولة الطعام.',
        'A glass wall looks onto a private pool lit after dusk. The modern lounge has a TV, with an open kitchen beside the dining table.',
        ['Swimming Pool', 'TV', 'Wi-Fi', 'Air Conditioning'], '32.010000', '35.840000',
    ],
    'reef' => [
        'host03', 'Farms', 'مزرعة الريف', 'Countryside Farm', 'إربد', 'Irbid', 'سهل الحمضيات', 'Citrus Plain', 18, 100, 15,
        'مساحة خضراء واسعة بين أشجار الحمضيات وبيت ريفي بشبابيك خضرا. في مكان للشوي وتحضير الغدا وجلسات للعائلات الكبيرة.',
        'A broad picnic lawn and citrus trees surround a green-shuttered farmhouse. The outdoor grill and shaded seats suit larger groups.',
        ['Garden', 'BBQ Area', 'TV'], '32.570000', '35.800000',
    ],
    'dabab' => [
        'host01', 'Cabins', 'كوخ الضباب', 'Mist Cabin', 'عجلون', 'Ajloun', 'منحدر الصنوبر', 'Pine Slope', 3, 75, 20,
        'كوخ صغير بسقف أخضر وشرفة بتطل على الصنوبر. بالداخل جلسة دافئة جنب المدفأة ومطبخ بسيط لتحضير الفطور.',
        'A green-roofed log cabin overlooking pine trees. Settle in beside the stove or make breakfast in the little kitchen.',
        ['Wi-Fi'], '32.320000', '35.775000',
    ],
    'wadi' => [
        'host04', 'Farms', 'مزرعة الوادي', 'Valley Farm', 'السلط', 'Salt', 'طريق الكروم', 'Vineyard Road', 15, 130, 25,
        'بيت من الحجر الأصفر فوق الوادي مع عريشة عنب وجلسة عربية. المسبح قريب من مكان الشوي وبينهم مساحة مفتوحة.',
        'A yellow stone house above the valley with a grapevine pergola and patterned cushions. An open patio links the pool and grill.',
        ['Swimming Pool', 'Garden', 'BBQ Area', 'Air Conditioning'], '32.015000', '35.710000',
    ],
    'nakheel' => [
        'host05', 'Villas', 'فيلا النخيل', 'Palm Villa', 'البحر الميت', 'Dead Sea', 'ربوة النخيل', 'Palm Hill', 14, 250, 30,
        'فيلا واسعة حول ساحة مزروعة بالنخيل. من التراس بتشوف البحر من بعيد، وفي مسبح كبير وصالة داخلية مكيّفة.',
        'Set around a palm courtyard, this spacious villa has a large pool, a cool indoor lounge and distant sea views from the terrace.',
        ['Swimming Pool', 'Wi-Fi', 'Garden', 'TV', 'Air Conditioning', 'BBQ Area'], '31.735000', '35.610000',
    ],
];

$properties = [];
foreach ($listings as $key => $listing) {
    [$host, $category, $name_ar, $name_en, $city_ar, $city_en, $address_ar, $address_en,
        $capacity, $price, $deposit_percentage, $description_ar, $description_en, $extras, $latitude, $longitude] = $listing;
    // All demo listings include a kitchen and parking.
    $amenities = ['Kitchen', 'Parking', ...$extras];
    $options = [];
    if ($category !== 'Cabins') {
        $options['day_use'] = ['price' => $price, 'check_in' => '09:00:00', 'check_out' => '19:00:00'];
    }
    $options['overnight'] = [
        'price' => $category === 'Cabins' ? $price : $price + 45,
        'check_in' => '15:00:00', 'check_out' => '11:00:00',
    ];
    // Each listing key doubles as the prefix for its five photos.
    $photos = array_map(static fn (int $n) => "images/$key-$n.webp", range(1, 5));
    $properties[$key] = compact('host', 'category', 'name_ar', 'name_en', 'city_ar', 'city_en',
        'address_ar', 'address_en', 'latitude', 'longitude', 'capacity', 'deposit_percentage', 'description_ar', 'description_en',
        'amenities', 'options', 'photos') + ['booking_window_days' => 90];
}
return $properties;
