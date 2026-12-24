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
    'ward' => [
        'host04', 'Chalets', 'شاليه لون الورد', 'Rose Tint Chalet', 'البترا', 'Petra', 'طلعة الشباك الأزرق', 'Blue Shutter Rise', 6, 105, 20,
        'من باب الصالة المقوّس بتطلع على قعدة مظللة بالقصب. خذ كاسة شاي واقعد برا قبل المغرب بشوي، بتشوف كيف الجبال بتصير وردية.',
        'Arched doors lead from the lounge to a reed-shaded terrace. Take your tea outside just before sunset to watch the mountains turn pink.',
        ['Wi-Fi', 'Air Conditioning'], '30.337000', '35.484000',
    ],
    'raml' => [
        'host02', 'Cabins', 'كوخ خط الرمل', 'Sandline Cabin', 'وادي رم', 'Wadi Rum', 'درب ظل الصخر', 'Rock Shadow Trail', 2, 65, 15,
        'كوخ خشبي لشخصين بواجهة زجاجية بتخلّيك تشوف الرمل الأحمر والجبال وإنت عالتخت. عالشرفة في كرسيين وطاولة صغيرة لقهوة الصبح.',
        'In this timber cabin for two, you can see the red sand and sandstone cliffs right from bed. Two chairs and a little table on the deck make a good spot for morning coffee.',
        ['Air Conditioning'], '29.612000', '35.439000',
    ],
    'tin' => [
        'host03', 'Farms', 'مزرعة ظل التينة', 'Fig Shade Farm', 'الكرك', 'Karak', 'مصاطب القمح', 'Wheat Terraces', 18, 135, 25,
        'تحت التينة في طاولة غدا بتطلّ على حقول القمح. الشواية الحجرية جنبها، واللي بالمطبخ بيقدر يناولكم الصحون من الشباك.',
        'A big fig tree shades the lunch table beside the stone grill. Pass plates straight through the kitchen window to the courtyard overlooking the fields.',
        ['Garden', 'BBQ Area', 'TV'], '31.202000', '35.732000',
    ],
    'louz' => [
        'host05', 'Villas', 'فيلا لوز الجبل', 'Mountain Almond Villa', 'الطفيلة', 'Tafilah', 'ربوة اللوزتين', 'Twin Almond Rise', 12, 195, 30,
        'فيلا من طابقين بين شجر اللوز، وصالتها بتفتح عالمسبح الخاص. في قعدة بالظل جنب المي، ومنها بتشوف جبال الطفيلة ورا بعض.',
        'The lounge of this two-storey villa opens onto a private pool among almond trees. Settle into the shade by the water for a view across the hills of Tafilah.',
        ['Swimming Pool', 'Garden', 'Wi-Fi', 'Air Conditioning', 'TV'], '30.851000', '35.589000',
    ],
    'fanous' => [
        'host01', 'Chalets', 'شاليه ضو الفانوس', 'Lantern Glow Chalet', 'الزرقاء', 'Zarqa', 'ساحة الطوب الأحمر', 'Red Brick Court', 8, 90, 20,
        'بالساحة مسبح صغير وشجرة ليمون. أحلى وقت للقعدة برا بعد المغرب، لما يمرّ الضو من فتحات الطوب وتنعكس النقشة على ميّ المسبح.',
        'A potted lemon tree sits beside the courtyard plunge pool. At dusk, light shines through the brick screen and casts patterns on the water.',
        ['Swimming Pool', 'Air Conditioning', 'TV'], '32.112000', '36.108000',
    ],
    'hajar' => [
        'host04', 'Farms', 'مزرعة الباب الأصفر', 'Yellow Door Farm', 'المفرق', 'Mafraq', 'درب الحجر الأسود', 'Black Stone Track', 16, 80, 15,
        'بيت من حجر البازلت الأسود، بتعرفه من بابه الأصفر. الشواية برا قبال صفوف الزيتون، وإذا هبّ الهوا الديوان جوّا بيوسع الكل.',
        'Look for the yellow door on the black basalt farmhouse. Grill lunch by the olive rows, then gather on the striped cushions in the diwan if the wind picks up.',
        ['Garden', 'BBQ Area', 'TV'], '32.378000', '36.247000',
    ],
    'mawj' => [
        'host02', 'Villas', 'فيلا درج الموج', 'Wave Steps Villa', 'العقبة', 'Aqaba', 'طلعة الجهنمية', 'Bougainvillea Rise', 10, 165, 25,
        'من جنب الباب الأزرق بيلفّ الدرج حوالين الفيلا لحدّ السطح. خذوا عشاكم لفوق، من هناك بتشوفوا الخليج والجبال عالجهة الثانية.',
        'Follow the curved stairs beside the blue door up to the roof terrace. Bring dinner upstairs for a view across the Gulf of Aqaba to the mountains on the far shore.',
        ['Wi-Fi', 'Air Conditioning', 'TV'], '29.544000', '35.022000',
    ],
    'qaws' => [
        'host01', 'Cabins', 'كوخ قوس الصنوبر', 'Pine Arch Cabin', 'جرش', 'Jerash', 'ممر الكوزتين', 'Twin Pinecone Path', 3, 70, 15,
        'كوخ بسقف مقوّس بين الصنوبر. جنب الشباك المدوّر في قعدة صغيرة للقراءة، وبرا طاولة خشب للفطور بتطلّ على مصاطب الزيتون.',
        'This curved-roof cabin sits among the pines. Read by the round window or take breakfast out to the picnic table overlooking terraced olive groves.',
        ['Wi-Fi', 'Garden'], '32.300000', '35.863000',
    ],
    'shaquq' => [
        'host05', 'Farms', 'مزرعة شقائق الربيع', 'Spring Poppy Farm', 'إربد', 'Irbid', 'سهل الأراجيح', 'Swing Meadow', 20, 125, 20,
        'بيت قرميده أحمر وعالبرندة مرجيحة بتطلّ عالحقول. بالربيع بيزهّر الشجر على طول الممر وبتطلع شقائق النعمان بين السنابل.',
        'The porch swing under the red tile roof looks out over the fields. In spring, fruit trees blossom along the path and red poppies dot the edges of the wheat.',
        ['Garden', 'BBQ Area', 'TV', 'Wi-Fi'], '32.597000', '35.816000',
    ],
    'fayrouz' => [
        'host03', 'Villas', 'فيلا حوش الفيروز', 'Turquoise Court Villa', 'مادبا', 'Madaba', 'حارة الأقواس الثلاثة', 'Three Arches Lane', 9, 155, 25,
        'من باب الصالون الفيروزي بتطلع على حوش بنصّه رسمة فسيفساء ملوّنة. تحت القناطر في كراسي خيزران لقعدة القهوة جنب شجرة النارنج.',
        'Turquoise doors open onto a courtyard with a colourful mosaic set into the paving. Pull up a cane chair under the arches for coffee by the bitter orange tree.',
        ['Wi-Fi', 'Air Conditioning', 'TV'], '31.704000', '35.818000',
    ],
    'ballout' => [
        'host04', 'Cabins', 'كوخ غصن البلوط', 'Oak Bough Cabin', 'عجلون', 'Ajloun', 'منحدر الغصنين', 'Twin Branch Slope', 2, 98, 20,
        'ممر خشبي بيوصّلك للكوخ بين شجر البلوط. الشرفة عالية بمستوى الأغصان، وإذا شتّت بتقدر تتفرّج عالمطر من شباك غرفة النوم الكبير.',
        'A wooden walkway leads to a cabin for two with a deck level with the oak branches. The wide bedroom window lets you watch the rain in the trees without getting out of bed.',
        ['Wi-Fi', 'Air Conditioning'], '32.358000', '35.732000',
    ],
    'milh' => [
        'host02', 'Chalets', 'شاليه رشّة ملح', 'Pinch of Salt Chalet', 'البحر الميت', 'Dead Sea', 'شرفة الطين', 'Clay Terrace', 5, 145, 30,
        'شاليه بلون الطين، قدّامه مسبح بيضاوي صغير وقعدة مبنيّة مع لفّة الحيط. من مطرحك عالكنبة بتشوف البحر الميت من الشباك العريض.',
        'A curved bench wraps around one side of the terrace beside a small oval pool. Back inside the clay-coloured chalet, you can see the Dead Sea from the sofa.',
        ['Swimming Pool', 'Wi-Fi', 'Air Conditioning'], '31.686000', '35.598000',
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
    // Numbered photos sort in gallery order, with the exterior first.
    $photos = array_map(static fn (string $file) => 'images/' . basename($file), glob(__DIR__ . "/images/$key-[0-9].webp"));
    $properties[$key] = compact('host', 'category', 'name_ar', 'name_en', 'city_ar', 'city_en',
        'address_ar', 'address_en', 'latitude', 'longitude', 'capacity', 'deposit_percentage', 'description_ar', 'description_en',
        'amenities', 'options', 'photos') + ['booking_window_days' => 90];
}
return $properties;
