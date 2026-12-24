<?php
declare(strict_types=1);

// Public, read-only: the live banner, opening hours + price list used by the website.
require __DIR__ . '/../lib/bootstrap.php';

$settings = load_settings();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
header('Access-Control-Allow-Origin: *');
header('X-Robots-Tag: noindex');

echo json_encode([
    'banner' => $settings['banner'],
    'hours' => $settings['hours'],
    'pricing' => $settings['pricing'],
    'gallery' => array_values(array_map(fn ($g) => ['src' => $g['src'], 'alt' => $g['alt'] ?? '', 'w' => $g['w'] ?? 0, 'h' => $g['h'] ?? 0], $settings['gallery'] ?? [])),
    'galleryBase' => array_values(array_map(fn ($g) => ['src' => $g['src'], 'alt' => $g['alt'] ?? '', 'height' => $g['height'] ?? '20rem', 'col' => (int) ($g['col'] ?? 1)], $settings['galleryBase'] ?? [])),
    'updatedAt' => $settings['updatedAt'] ?? null,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

// The visitor already has the answer; now send Google anything it is still missing.
if (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
} elseif (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    return; // never make a visitor wait for Google
}
try {
    require_once __DIR__ . '/../lib/google.php';
    require_once __DIR__ . '/../lib/features.php';
    require_once __DIR__ . '/../lib/activity.php';
    google_retry_pending($settings);
} catch (Throwable $e) {
    // stays pending; the panel shows it
}
