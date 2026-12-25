<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/check.php';
require_once __DIR__ . '/../classes/properties/UploadedPhoto.php';

check(extension_loaded('gd') && extension_loaded('exif'), 'PHP has the extensions gd and exif (turn them on in php.ini)');

$file = tempnam(sys_get_temp_dir(), 'lamma');
// The hidden details of a phone photo: how to turn it, and a GPS part.
$details = static fn (int $orientation): string => "II*\0" . pack('Vv', 8, 2)
    . pack('vvVvv', 0x0112, 3, 1, $orientation, 0) . pack('vvVV', 0x8825, 4, 1, 38) . pack('V', 0)
    . pack('vvvV', 1, 1, 2, 2) . "N\0\0\0" . pack('V', 0);
// A photo with four colours: red, green, blue and yellow, clockwise from the top left.
$draw = static function (): GdImage {
    $image = imagecreatetruecolor(64, 32);
    imagefilledrectangle($image, 0, 0, 31, 15, 0xff0000);
    imagefilledrectangle($image, 32, 0, 63, 15, 0x00ff00);
    imagefilledrectangle($image, 32, 16, 63, 31, 0x0000ff);
    imagefilledrectangle($image, 0, 16, 31, 31, 0xffff00);
    return $image;
};
$bytes = static function (callable $save, GdImage $image): string {
    ob_start();
    $save($image);
    return ob_get_clean();
};
$jpeg = static function (int $orientation) use ($draw, $bytes, $details): string {
    $part = "Exif\0\0" . $details($orientation);
    // Some phones also add more data after the end of the photo.
    return "\xff\xd8\xff\xe1" . pack('n', strlen($part) + 2) . $part . substr($bytes('imagejpeg', $draw()), 2) . 'after the photo';
};
$png = static function (int $orientation) use ($draw, $bytes, $details): string {
    $part = 'eXIf' . $details($orientation);
    $text = "tEXtComment\0private note";
    $photo = $bytes('imagepng', $draw());
    // The first 33 bytes hold the size of the picture. Other parts can follow.
    return substr($photo, 0, 33) . pack('N', strlen($part) - 4) . $part . pack('N', crc32($part))
        . pack('N', strlen($text) - 4) . $text . pack('N', crc32($text)) . substr($photo, 33);
};
// The colours of the four corners, clockwise from the top left.
$corners = static function () use ($file): string {
    $image = imagecreatefromstring(file_get_contents($file));
    [$right, $bottom] = [imagesx($image) - 5, imagesy($image) - 5];
    $names = '';
    foreach ([[4, 4], [$right, 4], [$right, $bottom], [4, $bottom]] as [$x, $y]) {
        $color = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        $names .= ['100' => 'R', '010' => 'G', '001' => 'B', '110' => 'Y'][
            (int) ($color['red'] > 128) . (int) ($color['green'] > 128) . (int) ($color['blue'] > 128)];
    }
    return $names;
};

try {
    // Which files are accepted. The name of a file is never used.
    foreach (['image/jpeg' => $jpeg(1), 'image/png' => $png(1), 'image/webp' => $bytes('imagewebp', $draw())] as $mime => $photo) {
        file_put_contents($file, $photo);
        check(UploadedPhoto::type($file) === $mime, "$mime is accepted");
    }
    foreach (['a GIF' => $bytes('imagegif', $draw()), 'a PHP file' => '<?php echo 1;', 'an empty file' => '',
        'only the start of a JPEG' => "\xff\xd8\xff\xe0"] as $label => $content) {
        file_put_contents($file, $content);
        clearstatcache();
        check(UploadedPhoto::type($file) === null, "$label is refused");
    }
    $photo = $jpeg(1);
    $most = 5 * 1024 * 1024;
    file_put_contents($file, str_pad($photo, $most, 'x'));
    clearstatcache();
    check(UploadedPhoto::type($file) === 'image/jpeg', 'a photo of exactly 5 MB is accepted');
    file_put_contents($file, str_pad($photo, $most + 1, 'x'));
    clearstatcache();
    check(UploadedPhoto::type($file) === null, 'a photo over 5 MB is refused');
    check(UploadedPhoto::limit(0) === 6 && UploadedPhoto::limit(6) === 6 && UploadedPhoto::limit(9) === 9,
        'a place can have six photos, or as many as it already has');
    check(preg_match('/^[a-f0-9]{32}\.webp$/D', UploadedPhoto::newName('image/webp')) === 1
        && UploadedPhoto::newName('image/png') !== UploadedPhoto::newName('image/png'), 'every photo gets a new random name');

    // Only a photo that the site saved itself can be deleted.
    $own = 'uploads/' . UploadedPhoto::newName('image/jpeg');
    $kept = 'uploads/' . bin2hex(random_bytes(8)) . '.jpg';
    foreach ([$own, $kept] as $path) {
        file_put_contents(dirname(__DIR__) . '/' . $path, 'test');
    }
    foreach ([$own, $own, $kept, 'uploads/../' . $own, 'assets/images/chalet.jpg'] as $path) {
        UploadedPhoto::remove($path);
    }
    $left = [is_file(dirname(__DIR__) . '/' . $own), is_file(dirname(__DIR__) . '/' . $kept)];
    unlink(dirname(__DIR__) . '/' . $kept);
    check($left === [false, true] && is_file(__DIR__ . '/../assets/images/chalet.jpg'), 'only photos with a random name are deleted');

    file_put_contents($file, $jpeg(6));
    check((exif_read_data($file, null, true)['GPS']['GPSLatitudeRef'] ?? '') === 'N', 'the test photo has a GPS part');
    check(UploadedPhoto::clean($file, 'image/jpeg'), 'a phone photo is accepted');
    $saved = file_get_contents($file);
    $left = @exif_read_data($file, null, true);
    check(!isset($left['GPS']) && !isset($left['IFD0']) && !str_contains($saved, 'Exif') && !str_contains($saved, 'after the photo'),
        'GPS, other details and extra data are gone');
    check(mime_content_type($file) === 'image/jpeg' && array_slice(getimagesize($file), 0, 2) === [32, 64],
        'a photo on its side is saved upright');

    // What the eight numbers mean for the four colours.
    $upright = [1 => 'RGBY', 2 => 'GRYB', 3 => 'BYRG', 4 => 'YBGR', 5 => 'RYBG', 6 => 'YRGB', 7 => 'BGRY', 8 => 'GBYR'];
    foreach (['image/jpeg' => $jpeg, 'image/png' => $png] as $mime => $make) {
        $seen = [];
        foreach ($upright as $orientation => $colors) {
            file_put_contents($file, $make($orientation));
            UploadedPhoto::clean($file, $mime);
            $seen[$orientation] = $corners();
        }
        check($seen === $upright, "$mime photos stay the right way up in all eight cases");
    }
    $saved = file_get_contents($file);
    check(mime_content_type($file) === 'image/png' && !str_contains($saved, 'eXIf') && !str_contains($saved, 'private note'),
        'a PNG loses its details and notes');

    foreach (['image/png' => 'imagepng', 'image/webp' => 'imagewebp'] as $mime => $save) {
        $image = $draw();
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefilledrectangle($image, 0, 0, 31, 15, imagecolorallocatealpha($image, 0, 0, 0, 127));
        $photo = $bytes($save, $image);
        if ($mime === 'image/webp') {
            // A WebP file is a list of parts, and the total length is written at the start.
            $photo .= 'EXIF' . pack('V', strlen($details(1))) . $details(1);
            $photo = 'RIFF' . pack('V', strlen($photo) - 8) . substr($photo, 8);
        }
        file_put_contents($file, $photo);
        check(UploadedPhoto::clean($file, $mime) && mime_content_type($file) === $mime
            && !str_contains(file_get_contents($file), 'EXIF')
            && imagecolorat(imagecreatefromstring(file_get_contents($file)), 4, 4) >> 24 === 127,
            "$mime photos keep their transparent parts");
    }

    $large = imagecreatetruecolor(3200, 1600);
    imagealphablending($large, false);
    imagesavealpha($large, true);
    imagefill($large, 0, 0, imagecolorallocatealpha($large, 0, 0, 0, 127));
    imagepng($large, $file);
    check(UploadedPhoto::clean($file, 'image/png') && array_slice(getimagesize($file), 0, 2) === [3000, 1500]
        && imagecolorat(imagecreatefromstring(file_get_contents($file)), 1500, 750) >> 24 >= 126,
        'a very large photo is made smaller, with the same shape and transparent parts');

    file_put_contents($file, substr($png(1), 0, 60));
    check(!UploadedPhoto::clean($file, 'image/png'), 'a broken photo is refused');
    $large = imagecreate(5001, 5000);
    imagecolorallocate($large, 0, 0, 0);
    imagepng($large, $file);
    clearstatcache();
    check(filesize($file) < 1024 * 1024 && !UploadedPhoto::clean($file, 'image/png'),
        'a small file with more than 25 million pixels is refused');
} finally {
    unlink($file);
}
