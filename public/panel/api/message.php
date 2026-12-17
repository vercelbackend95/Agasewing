<?php
declare(strict_types=1);

// Public: saves a contact-form message so it shows up in the panel (the e-mail is sent separately by /api/contact.php).
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/features.php';
require __DIR__ . '/../lib/activity.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$payload = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid request']);
    exit;
}

// honeypot: pretend success for bots
if (trim((string) ($payload['website'] ?? '')) !== '') {
    echo json_encode(['ok' => true]);
    exit;
}

$name = trim((string) ($payload['name'] ?? ''));
$email = trim((string) ($payload['email'] ?? ''));
$message = trim((string) ($payload['message'] ?? ''));

if ($name === '' || $email === '' || $message === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please fill in your name, e-mail and message.']);
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid e-mail address.']);
    exit;
}
if (mb_strlen($name) > 120 || mb_strlen($email) > 200 || mb_strlen($message) > 5000) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Your message is too long.']);
    exit;
}
if (!rate_limit_ok('message', 5, 600)) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many messages. Please try again later.']);
    exit;
}

try {
    store_message($name, $email, $message);
    if (!is_owner_hit()) {
        record_event('form');
    }
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not save the message.']);
}
