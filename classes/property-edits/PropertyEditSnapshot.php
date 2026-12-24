<?php

require_once __DIR__ . '/../properties/MapLocation.php';

class PropertyEditSnapshot
{
    private const TEXT_LIMITS = ['name' => 150, 'description' => 5000, 'city' => 80, 'address' => 255];
    private const BOOKING_TYPES = ['day_use', 'overnight'];

    public static function normalize(array $input): array|string
    {
        $place = $input['place'] ?? null;
        if (!is_array($place)) {
            return 'invalid_proposal';
        }

        $data = [];
        foreach (self::TEXT_LIMITS as $field => $limit) {
            foreach (['ar', 'en'] as $locale) {
                $key = $field . '_' . $locale;
                $value = $place[$key] ?? null;
                if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                    return 'invalid_text';
                }
                $value = trim($value);
                // New listings have no address, so only the address can be empty.
                if (($value === '' && $field !== 'address') || mb_strlen($value, 'UTF-8') > $limit) {
                    return 'invalid_text';
                }
                $data[$key] = $value;
            }
        }
        $data['category_id'] = self::id($place['category_id'] ?? null);
        if ($data['category_id'] === null) {
            return 'invalid_category';
        }
        $data['capacity'] = self::id($place['capacity'] ?? null);
        if ($data['capacity'] === null || $data['capacity'] > 2147483647) {
            return 'invalid_capacity';
        }
        $deposit = self::decimal($place['deposit_percentage'] ?? null, 3, 2);
        if ($deposit === null || $deposit > 100) {
            return 'invalid_deposit';
        }
        $data['deposit_percentage'] = $deposit;
        $location = MapLocation::read((string) ($place['latitude'] ?? ''), (string) ($place['longitude'] ?? ''));
        if ($location === null) {
            return 'invalid_location';
        }
        $data += $location;

        $options = self::options($input['options'] ?? null);
        if (is_string($options)) {
            return $options;
        }
        $amenities = $input['amenities'] ?? null;
        if (!is_array($amenities) || !array_is_list($amenities)) {
            return 'invalid_amenities';
        }
        $amenityIds = [];
        foreach ($amenities as $amenity) {
            $amenityId = self::id($amenity);
            if ($amenityId === null || isset($amenityIds[$amenityId])) {
                return 'invalid_amenities';
            }
            $amenityIds[$amenityId] = $amenityId;
        }
        ksort($amenityIds);

        // The cover has to come from the photos kept in this revision.
        $photos = $input['photos'] ?? null;
        $cover = self::photo($input['cover'] ?? null);
        if (!is_array($photos) || !array_is_list($photos) || !array_key_exists('cover', $input)) {
            return 'invalid_photos';
        }
        $references = [];
        foreach ($photos as $photo) {
            $reference = self::photo($photo);
            if ($reference === null || in_array($reference, $references, true)) {
                return 'invalid_photos';
            }
            $references[] = $reference;
        }
        if (($references && !in_array($cover, $references, true)) || (!$references && $input['cover'] !== null)) {
            return 'invalid_photos';
        }

        // An explicit projection keeps owner, status and booking calendar fields out of the proposal.
        return [
            'place' => $data,
            'options' => $options,
            'amenities' => array_values($amenityIds),
            'photos' => $references,
            'cover' => $cover,
        ];
    }

    public static function fingerprint(array $snapshot): string
    {
        return hash('sha256', json_encode(self::forComparison($snapshot), JSON_THROW_ON_ERROR));
    }

    public static function matches(array $left, array $right): bool
    {
        return self::forComparison($left) === self::forComparison($right);
    }

    private static function forComparison(array $snapshot): array
    {
        // Requests written before the map existed have no coordinates.
        $snapshot['place'] += ['latitude' => null, 'longitude' => null];
        // The published row can use different decimal or time precision from a proposal.
        $deposit = $snapshot['place']['deposit_percentage'];
        $snapshot['place']['deposit_percentage'] = self::decimal($deposit, 3, 2) ?? $deposit;
        ksort($snapshot['place']);
        foreach ($snapshot['options'] as &$option) {
            $option['price'] = self::decimal($option['price'], 7, 3) ?? $option['price'];
            $option['in'] = self::time($option['in']) ?? $option['in'];
            $option['out'] = self::time($option['out']) ?? $option['out'];
            ksort($option);
        }
        unset($option);
        ksort($snapshot['options']);
        ksort($snapshot);
        return $snapshot;
    }

    private static function options(mixed $input): array|string
    {
        if (!is_array($input) || !$input || array_diff(array_keys($input), self::BOOKING_TYPES)) {
            return 'invalid_options';
        }
        $options = [];
        foreach (self::BOOKING_TYPES as $type) {
            if (!array_key_exists($type, $input)) {
                continue;
            }
            $option = $input[$type];
            if (!is_array($option)) {
                return 'invalid_options';
            }
            $price = self::decimal($option['price'] ?? null, 7, 3);
            $in = self::time($option['in'] ?? null);
            $out = self::time($option['out'] ?? null);
            // Same rule as the form: two decimals, so the third digit is always 0.
            if ($price === null || !str_ends_with($price, '0') || $in === null || $out === null
                || ($type === 'day_use' && $out <= $in)) {
                return 'invalid_options';
            }
            $options[$type] = ['price' => $price, 'in' => $in, 'out' => $out];
        }
        return $options;
    }

    private static function photo(mixed $value): ?array
    {
        if (!is_array($value) || !in_array($value['kind'] ?? null, ['existing', 'upload'], true)) {
            return null;
        }
        $id = self::id($value['id'] ?? null);
        return $id === null ? null : ['kind' => $value['kind'], 'id' => $id];
    }

    private static function id(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = filter_var($value, FILTER_VALIDATE_INT);
        }
        return is_int($value) && $value > 0 ? $value : null;
    }

    private static function decimal(mixed $value, int $digits, int $scale): ?string
    {
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/^[0-9]{1,' . $digits . '}(\.[0-9]{1,' . $scale . '})?$/D', (string) $value)
            || $value <= 0) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');
        return (int) $whole . '.' . str_pad($fraction, $scale, '0');
    }

    private static function time(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/D', $value)) {
            return null;
        }
        return strlen($value) === 5 ? $value . ':00' : $value;
    }
}
