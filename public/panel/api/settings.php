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
