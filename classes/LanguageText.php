<?php

// The only rule for texts that people type in Arabic and in English. Listings and categories both use it.
// assets/js/language-fields.js shows the same errors before the form is sent, but this class decides.
class LanguageText
{
    private const SCRIPTS = ['ar' => 'Arabic', 'en' => 'Latin'];
    public const ERRORS = ['ar' => 'text_not_arabic', 'en' => 'text_not_english'];

    // Only letters count. Numbers, punctuation, tashkeel, emoji and new lines are fine in both languages.
    public static function fits(string $text, string $language): bool
    {
        // \P{L} is everything that is not a letter. \x{0640} is tatweel, which only stretches a word.
        $letters = preg_replace('/[\P{L}\x{0640}]+/u', '', $text) ?? '';
        return preg_match('/^\p{' . self::SCRIPTS[$language] . '}+$/Du', $letters) === 1;
    }

    // Returns the wrong fields, such as ['name_ar' => 'text_not_arabic']. Empty and broken texts have their own error.
    // $old holds the saved versions of the row. An old text that did not change stays allowed.
    public static function errors(array $fields, array $texts, ?array ...$old): array
    {
        $errors = [];
        foreach ($fields as $field) {
            foreach (self::ERRORS as $language => $error) {
                $key = $field . '_' . $language;
                $text = self::plain($texts[$key]);
                if ($text === '' || !mb_check_encoding($text, 'UTF-8') || self::fits($text, $language)) {
                    continue;
                }
                if (!in_array($text, self::oldTexts($key, ...$old), true)) {
                    $errors[$key] = $error;
                }
            }
        }
        return $errors;
    }

    public static function oldTexts(string $key, ?array ...$old): array
    {
        return array_map([self::class, 'plain'], array_column(array_filter($old), $key));
    }

    // Browsers send every new line as \r\n, but a saved text can have only \n.
    private static function plain(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", trim($text));
    }
}
