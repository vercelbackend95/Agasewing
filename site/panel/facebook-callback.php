<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/google.php';
require __DIR__ . '/lib/facebook.php';

start_session();
$user = require_login();

$expected = $_SESSION['fb_oauth_state'] ?? '';
unset($_SESSION['fb_oauth_state']);
$state = (string) ($_GET['state'] ?? '');

if ($expected === '' || !hash_equals($expected, $state)) {
    flash('error', 'Połączenie z Facebookiem nie powiodło się (nieprawidłowa sesja). Spróbuj jeszcze raz.');
    redirect('/panel/#facebook');
}

if (!empty($_GET['error'])) {
    flash('error', ($_GET['error_reason'] ?? '') === 'user_denied'
        ? 'Anulowano łączenie z Facebookiem.'
        : 'Facebook zwrócił błąd: ' . (string) ($_GET['error_description'] ?? $_GET['error']));
    redirect('/panel/#facebook');
}

try {
    $result = facebook_pages_from_code((string) ($_GET['code'] ?? ''));
    $pages = $result['pages'];
    if (!$pages) {
        throw new RuntimeException('Nie znaleziono strony na Facebooku, którą to konto może zarządzać. Przy łączeniu zaznacz stronę „Sewing at Aga’s” i zezwól na publikowanie.');
    }
    if (count($pages) === 1) {
        facebook_save_state([
            'page_id' => $pages[0]['id'],
            'page_name' => $pages[0]['name'],
            'page_token' => $pages[0]['token'],
            'fb_user' => $result['user'],
            'connected_by' => $user['name'],
            'connected_at' => date('c'),
        ]);
        flash('success', 'Połączono ze stroną „' . $pages[0]['name'] . '” na Facebooku.');
    } else {
        $_SESSION['fb_pages'] = $pages;
        $_SESSION['fb_user'] = $result['user'];
        flash('success', 'Połączono z Facebookiem. Wybierz stronę, na której mają się pojawiać posty.');
    }
} catch (Throwable $e) {
    flash('error', $e->getMessage());
}

redirect('/panel/#facebook');
