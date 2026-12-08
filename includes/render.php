<?php
defined('BMC') || exit;

require_once __DIR__ . '/content.php';

/*
 * `sizes` hints for responsive photos. On phones they deliberately describe the photo as a bit
 * narrower than it is, so 3x-density screens pick the 960 px file instead of the 1600 px one:
 * about half the data, and the difference can't be seen on a phone (or under the hero's dark overlay).
 */
const SIZES_HERO = '(max-width: 700px) 62vw, 100vw';
const SIZES_CAROUSEL = '(max-width: 700px) 62vw, (max-width: 1160px) 90vw, 1044px';
const SIZES_POSTER = '(max-width: 760px) 70vw, 420px';
const SIZES_CARD = '(max-width: 700px) 62vw, (max-width: 1100px) 46vw, 360px';

/**
 * <img> for an uploaded photo with responsive sizes.
 * Options: eager (first, above-the-fold image), defer (src kept in data-* until a carousel
 * shows the slide), decorative (empty alt), class.
 */
function render_img(array $img, string $sizes, array $opt = []): string
{
    $eager = !empty($opt['eager']);
    $defer = !empty($opt['defer']) && !$eager;
    $alt = !empty($opt['decorative']) ? '' : (string) $img['alt'];
    $src = image_pick($img, 960);
    $srcset = image_srcset($img);
    $attrs = [];
    if ($defer) {
        $attrs[] = 'data-src="' . e($src) . '"';
        $attrs[] = 'data-srcset="' . e($srcset) . '"';
    } else {
        $attrs[] = 'src="' . e($src) . '"';
        $attrs[] = 'srcset="' . e($srcset) . '"';
    }
    $attrs[] = 'sizes="' . e($sizes) . '"';
    $attrs[] = 'width="' . (int) $img['width'] . '" height="' . (int) $img['height'] . '"';
    $attrs[] = 'alt="' . e($alt) . '"';
    $attrs[] = $eager ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';
    $attrs[] = 'decoding="async"';
    if (!empty($opt['class'])) {
        $attrs[] = 'class="' . e($opt['class']) . '"';
    }
    return '<img ' . implode(' ', $attrs) . '>';
}

/** Carousel slides. Only the first slide's photo loads up front; the rest load as they come up. */
function render_slides(array $images, string $sizes, bool $eagerFirst = false, bool $decorative = false): string
{
    $html = '';
    foreach ($images as $i => $img) {
        $html .= '<div class="carousel-slide" data-image-id="' . (int) $img['id'] . '" style="background-color:' . e($img['color']) . '">'
            . render_img($img, $sizes, ['eager' => $eagerFirst && $i === 0, 'defer' => $i > 0, 'decorative' => $decorative])
            . '</div>';
    }
    return $html;
}

/** Inline SVG icons (stroke style, 24px grid). */
function icon(string $name, string $class = 'icon'): string
{
    $paths = [
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'photos'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-9 9"/>',
        'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/>',
        'trash'    => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'grip'     => '<circle cx="9" cy="6" r="1.2"/><circle cx="15" cy="6" r="1.2"/><circle cx="9" cy="12" r="1.2"/><circle cx="15" cy="12" r="1.2"/><circle cx="9" cy="18" r="1.2"/><circle cx="15" cy="18" r="1.2"/>',
        'up'       => '<path d="M6 15l6-6 6 6"/>',
        'down'     => '<path d="M6 9l6 6 6-6"/>',
        'close'    => '<path d="M6 6l12 12M18 6L6 18"/>',
        'check'    => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'phone'    => '<rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M10.5 18.5h3"/>',
        'coins'    => '<ellipse cx="9" cy="7" rx="6" ry="3"/><path d="M3 7v4c0 1.7 2.7 3 6 3s6-1.3 6-3V7"/><path d="M9 14v3c0 1.7 2.7 3 6 3s6-1.3 6-3v-4c0-1.6-2.4-2.9-5.5-3"/>',
        'eye'      => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'logout'   => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>',
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'building' => '<path d="M3 21h18M5 21V10l7-5 7 5v11"/><path d="M10 21v-5h4v5"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'spark'    => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M5.6 18.4l2.8-2.8M15.6 8.4l2.8-2.8"/>',
        'upload'   => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
    ];
    $body = $paths[$name] ?? '';
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
}

/**
 * Donut chart drawn on the server, so it shows instantly and works without JavaScript.
 * Slices sit in colour-slot order (the same order as everywhere else) with a 2px surface gap.
 */
function render_donut(array $slices, float $total): string
{
    $size = 240;
    $cx = $cy = $size / 2;
    $outer = 112;
    $inner = 80;
    $gapPx = 2;
    $svg = '<svg class="donut-svg" viewBox="0 0 ' . $size . ' ' . $size . '" role="img" aria-labelledby="donutTitle">';
    $svg .= '<title id="donutTitle">Share of ' . e(kes($total)) . ' raised, by project</title>';

    if ($total <= 0 || !$slices) {
        $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . (($outer + $inner) / 2) . '" fill="none" stroke="#ece6db" stroke-width="' . ($outer - $inner) . '"/>';
        return $svg . '</svg>';
    }
    if (count($slices) === 1) {
        $s = $slices[0];
        $svg .= '<circle class="donut-slice" tabindex="0" data-label="' . e($s['label']) . '" data-value="' . e(kes($s['value'])) . '" data-share="100%"'
            . ' cx="' . $cx . '" cy="' . $cy . '" r="' . (($outer + $inner) / 2) . '" fill="none" stroke="' . e($s['color']) . '" stroke-width="' . ($outer - $inner) . '">'
            . '<title>' . e($s['label'] . ': ' . kes($s['value']) . ' (100%)') . '</title></circle>';
        return $svg . '</svg>';
    }

    $angle = -M_PI / 2;
    foreach ($slices as $s) {
        $sweep = 2 * M_PI * ($s['value'] / $total);
        $share = $s['value'] / $total * 100;
        $shareTxt = $share < 1 ? '<1%' : round($share) . '%';
        $gapOuter = $gapPx / $outer / 2;
        $gapInner = $gapPx / $inner / 2;
        $a0o = $angle + $gapOuter;
        $a1o = $angle + $sweep - $gapOuter;
        $a0i = $angle + $gapInner;
        $a1i = $angle + $sweep - $gapInner;
        $angle += $sweep;
        if ($a1o <= $a0o || $a1i <= $a0i) {
            continue; // too thin to draw; still listed in the legend and table
        }
        $large = ($sweep > M_PI) ? 1 : 0;
        $p = fn ($r, $a) => round($cx + $r * cos($a), 2) . ' ' . round($cy + $r * sin($a), 2);
        $d = 'M' . $p($outer, $a0o) . ' A' . $outer . ' ' . $outer . ' 0 ' . $large . ' 1 ' . $p($outer, $a1o)
           . ' L' . $p($inner, $a1i) . ' A' . $inner . ' ' . $inner . ' 0 ' . $large . ' 0 ' . $p($inner, $a0i) . ' Z';
        $svg .= '<path class="donut-slice" tabindex="0" d="' . $d . '" fill="' . e($s['color']) . '"'
            . ' data-label="' . e($s['label']) . '" data-value="' . e(kes($s['value'])) . '" data-share="' . e($shareTxt) . '">'
            . '<title>' . e($s['label'] . ': ' . kes($s['value']) . ' (' . $shareTxt . ')') . '</title></path>';
    }
    return $svg . '</svg>';
}

/** Admin-only button cluster placed on top of a photo area. */
function render_photo_tools(array $gallery, string $label = 'Add photos', bool $manage = true, string $extraClass = ''): string
{
    $id = (int) $gallery['id'];
    $title = e($gallery['title']);
    $html = '<div class="photo-tools admin-only ' . e($extraClass) . '" data-gallery-id="' . $id . '" data-gallery-title="' . $title . '" data-gallery-kind="' . e($gallery['kind']) . '">';
    $html .= '<button type="button" class="tool-btn tool-btn-primary" data-action="upload">' . icon('plus') . '<span>' . e($label) . '</span></button>';
    if ($manage) {
        $hidden = count($gallery['images'] ?? []) > 0 ? '' : ' hidden';
        $html .= '<button type="button" class="tool-btn" data-action="manage"' . $hidden . '>' . icon('grid') . '<span>Manage</span></button>';
    }
    return $html . '</div>';
}
