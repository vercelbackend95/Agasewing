<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/google.php';

start_session();
$user = require_login();

$expected = $_SESSION['oauth_state'] ?? '';
unset($_SESSION['oauth_state']);
$state = (string) ($_GET['state'] ?? '');

if ($expected === '' || !hash_equals($expected, $state)) {
    flash('error', 'Połączenie z Google nie powiodło się (nieprawidłowa sesja). Spróbuj jeszcze raz.');
    redirect('/panel/#google');
}

if (!empty($_GET['error'])) {
    flash('error', $_GET['error'] === 'access_denied'
        ? 'Anulowano łączenie z Google.'
        : 'Google zwrócił błąd: ' . (string) $_GET['error']);
    redirect('/panel/#google');
}

try {
    $tokens = google_exchange_code((string) ($_GET['code'] ?? ''));
    if (empty($tokens['refresh_token'])) {
        throw new RuntimeException('Google nie zwrócił stałego dostępu. Usuń dostęp aplikacji na myaccount.google.com/permissions i spróbuj ponownie.');
    }
    $email = '';
    if (!empty($tokens['id_token'])) {
        $parts = explode('.', $tokens['id_token']);
        $claims = json_decode(base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
        $email = is_array($claims) ? (string) ($claims['email'] ?? '') : '';
    }
    // keep what the panel already set on Google, so that it can still update or remove it
    $before = google_state();
    $same = $email !== '' && ($before['email'] ?? '') === $email;
    google_save_state(array_filter([
        'synced_period' => $before['synced_period'] ?? null,
        'location' => $same ? ($before['location'] ?? null) : null,
        'location_title' => $same ? ($before['location_title'] ?? null) : null,
    ]) + [
        'refresh_token' => $tokens['refresh_token'],
        'access_token' => $tokens['access_token'] ?? null,
        'access_expires' => time() + (int) ($tokens['expires_in'] ?? 3600),
        'email' => $email,
        'connected_by' => $user['name'],
        'connected_at' => date('c'),
    ]);
    unset($_SESSION['gbp_locations']);
    flash('success', 'Połączono z Google' . ($email ? ' (' . $email . ')' : '') . '.');
} catch (Throwable $e) {
    flash('error', $e->getMessage());
}

redirect('/panel/#google');
