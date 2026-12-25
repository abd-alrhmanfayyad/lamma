<?php

// The only rule for phone numbers. The profile and the manual reservation both use it.
class PhoneNumber
{
    private const ARABIC_DIGITS = ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];

    // The amounts and the admin searches use this too.
    public static function englishDigits(string $text): string
    {
        return strtr($text, self::ARABIC_DIGITS);
    }

    // Returns the number in one form, such as +962791234567, or null when it is not valid.
    public static function clean(string $input): ?string
    {
        $phone = self::englishDigits($input);
        // Spaces, hyphens and brackets do not matter. Broken text gives null here, so treat it as empty.
        $phone = preg_replace('/[\s()\[\]-]+/u', '', $phone) ?? '';
        // 00 and + mean the same thing before a country code.
        if (str_starts_with($phone, '00')) {
            $phone = '+' . substr($phone, 2);
        }

        // A Jordanian mobile: 079..., +96279... or +962079...
        if (preg_match('/\A(?:0|\+9620?)(7[789][0-9]{7})\z/', $phone, $parts)) {
            return '+962' . $parts[1];
        }
        if (str_starts_with($phone, '+962')) {
            return null;
        }
        // Another country: + and 8 to 15 digits. A country code never starts with 0.
        return preg_match('/\A\+[1-9][0-9]{7,14}\z/', $phone) ? $phone : null;
    }
}
