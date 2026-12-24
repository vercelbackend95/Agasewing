<?php
declare(strict_types=1);

function render_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('X-Robots-Tag: noindex, nofollow');
    ?><!doctype html>
<html lang="pl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= h($title) ?> · Sewing at Aga's</title>
  <link rel="icon" href="/favicon.ico" sizes="any">
  <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/panel/assets/panel.css?v=10">
</head>
<body>
<?php
}

function render_flashes(): void
{
    foreach (take_flashes() as $flash) {
        $icon = $flash['type'] === 'success' ? '✓' : ($flash['type'] === 'error' ? '!' : 'i');
        echo '<div class="flash flash-' . h($flash['type']) . '" role="status"><span class="flash-icon">' . $icon . '</span><span>' . h($flash['message']) . '</span></div>';
    }
}

function render_foot(): void
{
    ?>
<script src="/panel/assets/panel.js?v=10" defer></script>
</body>
</html>
<?php
}
