<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/google.php';
require __DIR__ . '/lib/facebook.php';

start_session();
require_login();

if (!facebook_app()) {
    flash('error', 'Najpierw uzupełnij dane aplikacji Facebook (Ustawienia techniczne).');
    redirect('/panel/#facebook');
}

$_SESSION['fb_oauth_state'] = bin2hex(random_bytes(16));
redirect(facebook_auth_url($_SESSION['fb_oauth_state']));
