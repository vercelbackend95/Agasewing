<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/google.php';

start_session();
require_login();

if (!google_client()) {
    flash('error', 'Najpierw uzupełnij dane aplikacji Google (Ustawienia techniczne).');
    redirect('/panel/#google');
}

$_SESSION['oauth_state'] = bin2hex(random_bytes(16));
redirect(google_auth_url($_SESSION['oauth_state']));
