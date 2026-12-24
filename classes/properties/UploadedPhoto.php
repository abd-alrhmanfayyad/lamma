<?php

// Saves a photo again without its hidden details, such as the GPS location of the phone. It needs the PHP extensions gd and exif.
class UploadedPhoto
{
    // An open photo needs 4 bytes of memory for each pixel, so a very large one could stop a small server.
    private const MAX_PIXELS = 25_000_000;
    // Longer photos are made smaller. This is more than most screens show, and it keeps the clean copy under 5 MB.
    private const LONGEST_SIDE = 3000;
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const QUALITY = 85;

    // Replaces the file with a clean copy. Returns false if the photo is broken or too large.
    public static function clean(string $file, string $mime): bool
    {
        if (!extension_loaded('gd') || !extension_loaded('exif')) {
            throw new RuntimeException('Photos need the PHP extensions gd and exif. Turn them on in php.ini.');
        }
        [$width, $height] = getimagesize($file);
        if ($width * $height > self::MAX_PIXELS) {
            return false;
        }
        $image = @imagecreatefromstring(file_get_contents($file));
        if (!$image) {
            return false;
        }
        $scale = self::LONGEST_SIDE / max($width, $height);
        if ($scale < 1) {
            $image = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        }

        // Phones often save a photo on its side and note how to turn it. The note is removed, so turn the photo itself.
        $orientation = self::orientation($file, $mime);
        $angle = [3 => 180, 4 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0);
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        // Keep the transparent parts of PNG and WebP photos.
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $saved = match ($mime) {
            'image/jpeg' => imagejpeg($image, $file, self::QUALITY),
            'image/png' => imagepng($image, $file),
            'image/webp' => imagewebp($image, $file, self::QUALITY),
        };
        // PHP remembers the old size of a file.
        clearstatcache(true, $file);
        return $saved && filesize($file) <= self::MAX_BYTES;
    }

    // A number from 1 (already the right way up) to 8. Browsers follow it in JPEG and PNG, but not in WebP.
    private static function orientation(string $file, string $mime): int
    {
        $source = $file;
        if ($mime === 'image/webp') {
            return 1;
        }
        if ($mime === 'image/png') {
            // PHP cannot read these details from a PNG, but that part of the file has the same format as a TIFF.
            $details = strstr(file_get_contents($file), 'eXIf');
            if ($details === false) {
                return 1;
            }
            $source = fopen('php://memory', 'w+b');
            fwrite($source, substr($details, 4));
            rewind($source);
        }
        return (int) (@exif_read_data($source, null, true)['IFD0']['Orientation'] ?? 1);
    }
}
