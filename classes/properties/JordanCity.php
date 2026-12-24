<?php

// The cities a host can choose from. The form, the server check and the nearest city in the browser all use this list.
class JordanCity
{
    // The 12 governorate centres, then three places guests search for by name.
    // Amman uses the middle of the whole city, not its old centre. Otherwise Dabouq in the west is closer to Salt.
    public const ALL = [
        'Amman' => ['ar' => 'عمّان', 'en' => 'Amman', 'latitude' => 31.9600, 'longitude' => 35.8800],
        'Irbid' => ['ar' => 'إربد', 'en' => 'Irbid', 'latitude' => 32.5556, 'longitude' => 35.8500],
        'Zarqa' => ['ar' => 'الزرقاء', 'en' => 'Zarqa', 'latitude' => 32.0728, 'longitude' => 36.0880],
        'Mafraq' => ['ar' => 'المفرق', 'en' => 'Mafraq', 'latitude' => 32.3429, 'longitude' => 36.2080],
        'Ajloun' => ['ar' => 'عجلون', 'en' => 'Ajloun', 'latitude' => 32.3326, 'longitude' => 35.7517],
        'Jerash' => ['ar' => 'جرش', 'en' => 'Jerash', 'latitude' => 32.2747, 'longitude' => 35.8961],
        'Salt' => ['ar' => 'السلط', 'en' => 'Salt', 'latitude' => 32.0392, 'longitude' => 35.7272],
        'Madaba' => ['ar' => 'مادبا', 'en' => 'Madaba', 'latitude' => 31.7167, 'longitude' => 35.8000],
        'Karak' => ['ar' => 'الكرك', 'en' => 'Karak', 'latitude' => 31.1847, 'longitude' => 35.7047],
        'Tafilah' => ['ar' => 'الطفيلة', 'en' => 'Tafilah', 'latitude' => 30.8375, 'longitude' => 35.6042],
        'Maan' => ['ar' => 'معان', 'en' => 'Maan', 'latitude' => 30.1962, 'longitude' => 35.7341],
        'Aqaba' => ['ar' => 'العقبة', 'en' => 'Aqaba', 'latitude' => 29.5321, 'longitude' => 35.0063],
        'Dead Sea' => ['ar' => 'البحر الميت', 'en' => 'Dead Sea', 'latitude' => 31.7200, 'longitude' => 35.5900],
        'Petra' => ['ar' => 'البترا', 'en' => 'Petra', 'latitude' => 30.3285, 'longitude' => 35.4444],
        'Wadi Rum' => ['ar' => 'وادي رم', 'en' => 'Wadi Rum', 'latitude' => 29.5764, 'longitude' => 35.4199],
    ];

    // Old listings keep their own names. "As-Salt" keeps its spelling, and a city outside the list is added at the end.
    public static function choices(?array ...$savedPlaces): array
    {
        $choices = self::ALL;
        foreach (array_filter($savedPlaces) as $place) {
            $key = self::keyOf($place);
            $choices[$key] = ['ar' => $place['city_ar'], 'en' => $place['city_en']]
                + ($choices[$key] ?? ['latitude' => null, 'longitude' => null]);
        }
        return $choices;
    }

    // One matching name is enough, because older listings spell some cities differently in the other language.
    public static function keyOf(array $place): string
    {
        foreach (self::ALL as $key => $city) {
            if ($city['ar'] === $place['city_ar'] || $city['en'] === $place['city_en']) {
                return $key;
            }
        }
        return $place['city_en'];
    }
}
