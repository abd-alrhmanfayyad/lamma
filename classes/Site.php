<?php

// The settings that are different on a public server, such as its address and whether it is a demo.
class Site
{
    // XAMPP has no site.local.php, so it uses these.
    private const DEFAULTS = ['url' => 'http://localhost/reservation-system', 'demo' => false, 'esri_key' => ''];
    private static ?array $settings = null;

    // Only the tests call this, so they can try a demo without a settings file.
    public static function useSettings(array $settings): void
    {
        self::$settings = $settings;
    }

    private static function setting(string $name): mixed
    {
        if (self::$settings === null) {
            $file = __DIR__ . '/../config/site.local.php';
            self::$settings = is_file($file) ? require $file : [];
        }
        return self::$settings[$name] ?? self::DEFAULTS[$name];
    }

    // The full address of a page, for services outside the site such as Stripe.
    public static function url(string $page): string
    {
        return rtrim(self::setting('url'), '/') . '/' . $page;
    }

    public static function isDemo(): bool
    {
        return self::setting('demo') === true;
    }

    // Many visitors use the seeder's demo accounts, so nobody may change the name, phone or password there.
    public static function isSharedAccount(string $email): bool
    {
        return self::isDemo() && str_ends_with($email, '.demo@lamma.example.invalid');
    }

    public static function esriKey(): string
    {
        return self::setting('esri_key');
    }

    // Esri wants a key on a public site. XAMPP shows the satellite map without one.
    public static function hasSatelliteMap(): bool
    {
        return self::esriKey() !== '' || !self::isDemo();
    }
}
