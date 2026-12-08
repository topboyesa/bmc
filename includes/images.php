<?php
defined('BMC') || exit;

/**
 * Photo pipeline.
 * Every upload is re-encoded (which also strips EXIF data such as GPS location from phone
 * photos) into up to three widths. Browsers then pick the smallest one that looks sharp:
 * phones get the 480/960 px files, big screens the 1600 px one.
 */
const IMAGE_WIDTHS = [480, 960, 1600];
const IMAGE_WEBP_QUALITY = 78;
const IMAGE_JPEG_QUALITY = 82;
const IMAGE_MAX_PIXELS = 40000000; // 40 megapixels

function uploads_dir(): string
{
    return BMC_ROOT . '/uploads';
}

function image_support(): array
{
    return [
        'gd'   => extension_loaded('gd'),
        'webp' => function_exists('imagewebp') && function_exists('imagecreatefromwebp'),
        'exif' => function_exists('exif_read_data'),
    ];
}

/**
 * Validates an uploaded file from $_FILES and turns it into web-ready variants.
 * @throws RuntimeException with a message that can be shown to the admin.
 */
function process_uploaded_photo(array $file): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new RuntimeException('The upload did not arrive. Please try again.');
    }
    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            throw new RuntimeException('That photo is bigger than the server allows (' . ini_get('upload_max_filesize') . ').');
        case UPLOAD_ERR_NO_FILE:
            throw new RuntimeException('Choose a photo to upload.');
        default:
            throw new RuntimeException('The upload did not finish. Please try again.');
    }
    if ((int) $file['size'] > MAX_UPLOAD_MB * 1024 * 1024) {
        throw new RuntimeException('That photo is over ' . MAX_UPLOAD_MB . ' MB. Choose a smaller one.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The upload did not arrive. Please try again.');
    }
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Only JPG, PNG or WebP photos can be uploaded.');
        }
    }
    return make_image_variants($file['tmp_name']);
}

/**
 * Creates the resized files under uploads/YYYY-MM/ and returns the details to store.
 * @return array{file_base: string, ext: string, widths: string, width: int, height: int, color: string}
 */
function make_image_variants(string $src): array
{
    $info = @getimagesize($src);
    if (!$info) {
        throw new RuntimeException('That file is not a photo we can read. Use JPG, PNG or WebP.');
    }
    [$w, $h, $type] = $info;
    if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        throw new RuntimeException('Only JPG, PNG or WebP photos can be uploaded.');
    }
    if ($w * $h > IMAGE_MAX_PIXELS) {
        throw new RuntimeException('That photo is too large (over 40 megapixels).');
    }

    $dir = date('Y-m');
    $absDir = uploads_dir() . '/' . $dir;
    if (!is_dir($absDir) && !mkdir($absDir, 0775, true) && !is_dir($absDir)) {
        throw new RuntimeException('The uploads folder is not writable. Check its permissions.');
    }
    $key = random_hex(8);
    $base = $dir . '/' . $key;

    $support = image_support();
    $canDecode = $support['gd'] && ($type !== IMAGETYPE_WEBP || $support['webp']);
    if (!$canDecode) {
        // No GD: keep the original file untouched (still validated above). Works, just heavier.
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$type];
        if (!copy($src, uploads_dir() . "/$base-$w.$ext")) {
            throw new RuntimeException('Could not save the photo. Check the uploads folder permissions.');
        }
        return ['file_base' => $base, 'ext' => $ext, 'widths' => (string) $w, 'width' => $w, 'height' => $h, 'color' => '#1c2c45'];
    }

    raise_memory_for_image($w, $h);
    switch ($type) {
        case IMAGETYPE_JPEG:
            $im = @imagecreatefromjpeg($src);
            break;
        case IMAGETYPE_PNG:
            $im = @imagecreatefrompng($src);
            break;
        default:
            $im = @imagecreatefromwebp($src);
    }
    if (!$im) {
        throw new RuntimeException('That photo looks damaged and could not be opened.');
    }
    if ($type === IMAGETYPE_JPEG) {
        $im = apply_exif_orientation($im, $src);
    }
    $w = imagesx($im);
    $h = imagesy($im);

    $ext = $support['webp'] ? 'webp' : 'jpg';
    $targets = array_values(array_filter(IMAGE_WIDTHS, fn ($t) => $t < $w));
    $targets[] = min($w, max(IMAGE_WIDTHS));
    $targets = array_values(array_unique($targets));
    sort($targets);

    $written = [];
    foreach ($targets as $tw) {
        $th = max(1, (int) round($h * $tw / $w));
        $dst = imagecreatetruecolor($tw, $th);
        if ($ext === 'webp') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        } else {
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imageinterlace($dst, true); // progressive JPEG: shows a preview while loading
        }
        imagecopyresampled($dst, $im, 0, 0, 0, 0, $tw, $th, $w, $h);
        $path = uploads_dir() . "/$base-$tw.$ext";
        $ok = $ext === 'webp' ? imagewebp($dst, $path, IMAGE_WEBP_QUALITY) : imagejpeg($dst, $path, IMAGE_JPEG_QUALITY);
        imagedestroy($dst);
        if (!$ok) {
            foreach ($written as $done) {
                @unlink(uploads_dir() . "/$base-$done.$ext");
            }
            throw new RuntimeException('Could not save the photo. Check the uploads folder permissions.');
        }
        $written[] = $tw;
    }

    $color = average_color($im);
    imagedestroy($im);

    $maxW = max($written);
    return [
        'file_base' => $base,
        'ext'       => $ext,
        'widths'    => implode(',', $written),
        'width'     => $maxW,
        'height'    => max(1, (int) round($h * $maxW / $w)),
        'color'     => $color,
    ];
}

function raise_memory_for_image(int $w, int $h): void
{
    $needed = (int) ($w * $h * 5 * 1.8) + 32 * 1024 * 1024; // decoded image + one resize buffer
    $limit = ini_get('memory_limit');
    if ($limit === '-1') {
        return;
    }
    $bytes = (int) $limit;
    $unit = strtolower(substr((string) $limit, -1));
    if ($unit === 'g') {
        $bytes *= 1024 * 1024 * 1024;
    } elseif ($unit === 'm') {
        $bytes *= 1024 * 1024;
    } elseif ($unit === 'k') {
        $bytes *= 1024;
    }
    if ($bytes < $needed) {
        @ini_set('memory_limit', (string) (int) ceil($needed / 1048576) . 'M');
    }
}

/** Phones often store photos sideways with an "orientation" flag; turn them upright. */
function apply_exif_orientation($im, string $path)
{
    if (!function_exists('exif_read_data')) {
        return $im;
    }
    $exif = @exif_read_data($path);
    $orientation = (int) ($exif['Orientation'] ?? 1);
    switch ($orientation) {
        case 2: imageflip($im, IMG_FLIP_HORIZONTAL); break;
        case 3: $im = imagerotate($im, 180, 0); break;
        case 4: imageflip($im, IMG_FLIP_VERTICAL); break;
        case 5: imageflip($im, IMG_FLIP_HORIZONTAL); $im = imagerotate($im, 90, 0); break;
        case 6: $im = imagerotate($im, -90, 0); break;
        case 7: imageflip($im, IMG_FLIP_HORIZONTAL); $im = imagerotate($im, -90, 0); break;
        case 8: $im = imagerotate($im, 90, 0); break;
    }
    return $im;
}

/** Average colour, shown behind a photo while it loads. */
function average_color($im): string
{
    $px = imagecreatetruecolor(1, 1);
    imagecopyresampled($px, $im, 0, 0, 0, 0, 1, 1, imagesx($im), imagesy($im));
    $rgb = imagecolorat($px, 0, 0);
    imagedestroy($px);
    return sprintf('#%02x%02x%02x', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
}

// ---------------------------------------------------------------------------
// URLs
// ---------------------------------------------------------------------------

function image_widths(array $img): array
{
    return array_map('intval', explode(',', (string) $img['widths']));
}

function image_url(array $img, int $width): string
{
    return url('uploads/' . $img['file_base'] . '-' . $width . '.' . $img['ext']);
}

/** The smallest variant at least $want pixels wide (or the largest available). */
function image_pick(array $img, int $want): string
{
    $widths = image_widths($img);
    foreach ($widths as $w) {
        if ($w >= $want) {
            return image_url($img, $w);
        }
    }
    return image_url($img, (int) end($widths));
}

function image_srcset(array $img): string
{
    return implode(', ', array_map(fn ($w) => image_url($img, $w) . ' ' . $w . 'w', image_widths($img)));
}

/** Removes the files for an image once no other row (e.g. a photo used in two galleries) points at them. */
function delete_image_files_if_unused(string $fileBase, string $ext, string $widths): void
{
    $still = (int) db_val('SELECT COUNT(*) FROM images WHERE file_base = ?', [$fileBase]);
    if ($still > 0) {
        return;
    }
    foreach (explode(',', $widths) as $w) {
        $path = uploads_dir() . '/' . $fileBase . '-' . (int) $w . '.' . preg_replace('/[^a-z]/', '', $ext);
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/** Public data for one image, used by the admin tools. */
function image_payload(array $img): array
{
    return [
        'id'     => (int) $img['id'],
        'alt'    => (string) $img['alt'],
        'thumb'  => image_pick($img, 480),
        'src'    => image_pick($img, 960),
        'srcset' => image_srcset($img),
        'width'  => (int) $img['width'],
        'height' => (int) $img['height'],
        'color'  => (string) $img['color'],
    ];
}
