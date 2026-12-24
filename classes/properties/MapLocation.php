<?php

// All the rules about property coordinates are here.
class MapLocation
{
    // A simple rectangle around Jordan. The map in the browser reads the same four numbers.
    public const JORDAN = ['south' => 29.18, 'north' => 33.38, 'west' => 34.95, 'east' => 39.31];

    // Returns null when the coordinates are wrong. Two empty values are fine: the property has no location yet.
    public static function read(string $latitude, string $longitude): ?array
    {
        if ($latitude === '' && $longitude === '') {
            return ['latitude' => null, 'longitude' => null];
        }
        if (!self::isNumber($latitude) || !self::isNumber($longitude)
            || !self::insideJordan((float) $latitude, (float) $longitude)) {
            return null;
        }
        return ['latitude' => self::format($latitude), 'longitude' => self::format($longitude)];
    }

    public static function text(array $place): ?string
    {
        return isset($place['latitude'], $place['longitude'])
            ? $place['latitude'] . ', ' . $place['longitude'] : null;
    }

    public static function googleMapsUrl(array $place): string
    {
        return 'https://www.google.com/maps/search/?' . http_build_query([
            'api' => 1, 'query' => $place['latitude'] . ',' . $place['longitude'],
        ]);
    }

    private static function isNumber(string $value): bool
    {
        return preg_match('/^[0-9]{1,2}(\.[0-9]{1,15})?$/D', $value) === 1;
    }

    private static function insideJordan(float $latitude, float $longitude): bool
    {
        return $latitude >= self::JORDAN['south'] && $latitude <= self::JORDAN['north']
            && $longitude >= self::JORDAN['west'] && $longitude <= self::JORDAN['east'];
    }

    // Use the same six decimals as the database column, so equal places compare as equal text.
    private static function format(string $value): string
    {
        return number_format((float) $value, 6, '.', '');
    }
}
