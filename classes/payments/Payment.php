<?php

require_once __DIR__ . '/../notifications/NotificationWriter.php';

require_once __DIR__ . '/../properties/Property.php';

class Payment
{
    public const HOST_METHODS = ['cash', 'cliq', 'bank_transfer', 'e_wallet', 'other'];

    public static function depositAvailable(array $reservation): bool
    {
        // When the deposit covers the whole stay, show just one payment option.
        return $reservation['deposit_amount'] > 0 && $reservation['deposit_amount'] < $reservation['total_price'];
    }

    public static function mills(string $value): ?int
    {
        $value = strtr($value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']);
        if (!preg_match('/\A([0-9]{1,7})(?:\.([0-9]{1,3}))?\z/', $value, $parts)) {
            return null;
        }
        // For example, 2.5 JOD is 2500 fils.
        return (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
    }

    public static function money(int $mills): string
    {
        return sprintf('%d.%03d', intdiv($mills, 1000), $mills % 1000);
    }

    public static function hostDetails(string $method, string $reference, string $notes): ?array
    {
        $reference = $method === 'cash' ? '' : trim($reference);
        $notes = trim($notes);
        if (!in_array($method, self::HOST_METHODS, true)
            || !mb_check_encoding($reference, 'UTF-8') || mb_strlen($reference, 'UTF-8') > 120
            || !mb_check_encoding($notes, 'UTF-8') || mb_strlen($notes, 'UTF-8') > 500) {
            return null;
        }
        return ['method' => $method, 'reference' => $reference === '' ? null : $reference,
            'payment_notes' => $notes === '' ? null : $notes];
    }
}
