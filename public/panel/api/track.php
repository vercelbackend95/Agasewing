<?php
declare(strict_types=1);

// Public: anonymous counters (page views and clicks on phone / e-mail / WhatsApp / directions). No cookies.
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/features.php';
require __DIR__ . '/../lib/activity.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$event = (string) ($_POST['e'] ?? $_GET['e'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($event, STAT_EVENTS, true) && $event !== 'form'
    && !is_bot((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) && !is_owner_hit()) {
    try {
        if (rate_limit_ok('track', 120, 600)) {
            record_event($event);
        }
    } catch (Throwable $e) {
        // never break the website because of statistics
    }
}
http_response_code(204);
