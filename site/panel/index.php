<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/google.php';
require __DIR__ . '/lib/facebook.php';
require __DIR__ . '/lib/features.php';
require __DIR__ . '/lib/activity.php';
require __DIR__ . '/lib/layout.php';

start_session();

if (!load_users()) {
    redirect('/panel/setup.php');
}

/* =====================================================================
 * Actions (POST → redirect → GET)
 * ===================================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'login') {
        require_csrf();
        $locked = login_locked_for();
        if ($locked > 0) {
            flash('error', 'Za dużo nieudanych prób. Spróbuj ponownie za ' . ceil($locked / 60) . ' min.');
            redirect('/panel/');
        }
        $user = attempt_login((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''));
        record_login_attempt($user !== null);
        if (!$user) {
            flash('error', 'Nieprawidłowy login lub hasło.');
            redirect('/panel/');
        }
        session_regenerate_id(true);
        $_SESSION['user'] = $user['username'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        mark_device_as_owner();
        redirect('/panel/');
    }

    $user = require_login();
    require_csrf();

    try {
        switch ($action) {
            case 'logout':
                $_SESSION = [];
                session_destroy();
                redirect('/panel/');

            case 'save_banner':
                $settings = load_settings();
                $template = in_array($_POST['template'] ?? '', ['christmas', 'holiday'], true) ? $_POST['template'] : 'holiday';
                $from = trim((string) ($_POST['closedFrom'] ?? ''));
                $to = trim((string) ($_POST['closedTo'] ?? ''));
                $enabled = !empty($_POST['enabled']);
                if ($enabled) {
                    if (!valid_date($from) || !valid_date($to)) {
                        flash('error', 'Wybierz obie daty: od kiedy i do kiedy sklep jest zamknięty.');
                        redirect('/panel/#baner');
                    }
                    if ($to < $from) {
                        flash('error', 'Data „do” nie może być wcześniejsza niż data „od”.');
                        redirect('/panel/#baner');
                    }
                    if ($to < date('Y-m-d')) {
                        flash('error', 'Te daty już minęły — baner i tak by się nie pokazał. Sprawdź daty.');
                        redirect('/panel/#baner');
                    }
                }
                $settings['banner'] = [
                    'enabled' => $enabled,
                    'template' => $template,
                    'closedFrom' => valid_date($from) ? $from : '',
                    'closedTo' => valid_date($to) ? $to : '',
                ];
                $settings['updatedAt'] = date('c');
                $settings['updatedBy'] = $user['name'];
                write_json(SETTINGS_FILE, $settings);
                flash('success', $enabled
                    ? 'Opublikowano! Baner i dni zamknięcia są już widoczne na całej stronie.'
                    : 'Baner został wyłączony. Strona pokazuje znów zwykłe godziny.');
                log_activity($user, 'banner', $enabled
                    ? 'opublikowany baner „' . ($template === 'christmas' ? 'Święta' : 'Urlop') . '” (' . date('j.m', strtotime($settings['banner']['closedFrom'])) . '–' . date('j.m', strtotime($settings['banner']['closedTo'])) . ')'
                    : 'wyłączony baner', 'baner');
                unset($_SESSION['google_offer'], $_SESSION['fb_offer']);
                if ($enabled) {
                    // asked one after another: first Google, then Facebook (each only when connected)
                    $_SESSION['google_offer'] = google_is_ready();
                    $_SESSION['fb_offer'] = facebook_is_ready();
                } elseif (google_is_ready() && sync_needed('banner', $settings)) {
                    // the closed days the panel put on Google must go away together with the banner
                    try {
                        flash('success', (string) google_sync_tracked('banner', $settings));
                    } catch (Throwable $e) {
                        flash('error', 'Strona zaktualizowana, ale Google jeszcze nie przyjął zmiany (' . google_error_hint($e->getMessage()) . ') Panel sam spróbuje ponownie.');
                    }
                }
                redirect('/panel/#baner');

            case 'save_hours':
                $settings = load_settings();
                $posted = $_POST['hours'] ?? [];
                $hours = [];
                $openDays = 0;
                foreach (WEEK_DAYS as $key => $label) {
                    $row = is_array($posted[$key] ?? null) ? $posted[$key] : [];
                    $isOpen = !empty($row['isOpen']);
                    $open = trim((string) ($row['open'] ?? ''));
                    $close = trim((string) ($row['close'] ?? ''));
                    $previous = $settings['hours'][$key];
                    if ($isOpen) {
                        if (!valid_time($open) || !valid_time($close)) {
                            flash('error', $label . ': wpisz godzinę otwarcia i zamknięcia (np. 09:00 i 17:00).');
                            redirect('/panel/#godziny');
                        }
                        if ($close <= $open) {
                            flash('error', $label . ': godzina zamknięcia musi być później niż godzina otwarcia.');
                            redirect('/panel/#godziny');
                        }
                        $openDays++;
                    }
                    $hours[$key] = [
                        'closed' => !$isOpen,
                        'open' => valid_time($open) ? $open : $previous['open'],
                        'close' => valid_time($close) && $close > $open ? $close : $previous['close'],
                    ];
                }
                if ($openDays === 0) {
                    flash('error', 'Zaznacz przynajmniej jeden dzień, w którym sklep jest otwarty. Na dłuższe zamknięcie użyj zakładki „Baner”.');
                    redirect('/panel/#godziny');
                }
                $settings['hours'] = $hours;
                $settings['updatedAt'] = date('c');
                $settings['updatedBy'] = $user['name'];
                write_json(SETTINGS_FILE, $settings);
                flash('success', 'Zapisano! Nowe godziny otwarcia są już widoczne na stronie.');
                log_activity($user, 'hours', 'nowe godziny otwarcia', 'godziny');
                try {
                    $result = google_sync_tracked('hours', $settings);
                    if ($result) {
                        flash('success', $result);
                    }
                } catch (Throwable $e) {
                    flash('error', 'Strona zaktualizowana, ale Google jeszcze nie przyjął zmiany (' . google_error_hint($e->getMessage()) . ') Panel sam spróbuje ponownie.');
                }
                redirect('/panel/#godziny');

            case 'save_pricing':
                $settings = load_settings();
                $posted = $_POST['pricing'] ?? [];
                $categories = $settings['pricing'];
                $changes = [];
                $now = date('c');
                foreach ($categories as $ci => &$category) {
                    $rows = $posted[$ci]['items'] ?? [];
                    $oldItems = $category['items'];
                    $kept = [];
                    $items = [];
                    foreach (is_array($rows) ? $rows : [] as $row) {
                        $name = trim(preg_replace('/\s+/u', ' ', (string) ($row['name'] ?? '')));
                        $rawPrice = str_replace([',', '£', ' '], ['.', '', ''], (string) ($row['price'] ?? ''));
                        if ($name === '' && $rawPrice === '') {
                            continue; // empty new row
                        }
                        if ($name === '' || mb_strlen($name) > 80) {
                            flash('error', 'Każda usługa w „' . $category['title'] . '” musi mieć nazwę (max 80 znaków).');
                            redirect('/panel/#cennik');
                        }
                        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $rawPrice)) {
                            flash('error', 'Nieprawidłowa cena przy „' . $name . '”. Wpisz samą liczbę, np. 14 albo 12.50.');
                            redirect('/panel/#cennik');
                        }
                        $price = (float) $rawPrice;
                        $item = [
                            'name' => $name,
                            'price' => floor($price) == $price ? (int) $price : round($price, 2),
                            'from' => !empty($row['from']),
                        ];
                        $items[] = $item;

                        // history
                        $base = ['at' => $now, 'by' => $user['name'], 'category' => $category['title'], 'name' => $name];
                        $orig = (string) ($row['orig'] ?? '');
                        if ($orig !== '' && ctype_digit($orig) && isset($oldItems[(int) $orig]) && !isset($kept[(int) $orig])) {
                            $kept[(int) $orig] = true;
                            $old = $oldItems[(int) $orig];
                            if ($old['name'] !== $name) {
                                $changes[] = $base + ['type' => 'renamed', 'oldName' => $old['name']];
                            }
                            $oldLabel = price_label($old['price'], !empty($old['from']));
                            $newLabel = price_label($item['price'], $item['from']);
                            if ($oldLabel !== $newLabel) {
                                $changes[] = $base + ['type' => 'price', 'old' => $oldLabel, 'new' => $newLabel];
                            }
                        } else {
                            $changes[] = $base + ['type' => 'added', 'new' => price_label($item['price'], $item['from'])];
                        }
                    }
                    foreach ($oldItems as $oi => $old) {
                        if (!isset($kept[$oi])) {
                            $changes[] = ['at' => $now, 'by' => $user['name'], 'category' => $category['title'], 'name' => $old['name'], 'type' => 'removed', 'old' => price_label($old['price'], !empty($old['from']))];
                        }
                    }
                    $category['items'] = $items;
                }
                unset($category);
                $settings['pricing'] = $categories;
                $settings['updatedAt'] = $now;
                $settings['updatedBy'] = $user['name'];
                write_json(SETTINGS_FILE, $settings);
                append_price_history($changes);
                if ($changes) {
                    log_activity($user, 'pricing', count($changes) === 1
                        ? 'cennik — „' . mb_strimwidth((string) ($changes[0]['name'] ?? ''), 0, 40, '…') . '”: ' . describe_price_change($changes[0])
                        : 'zmiany w cenniku: ' . count($changes) . ' ' . polish_plural(count($changes), 'pozycja', 'pozycje', 'pozycji'), 'cennik');
                }
                flash('success', $changes
                    ? 'Zapisano! Nowe ceny są już widoczne na stronie.'
                    : 'Zapisano — nic się nie zmieniło.');
                redirect('/panel/#cennik');

            case 'google_publish':
                $settings = load_settings();
                unset($_SESSION['google_offer']);
                if (!banner_active($settings)) {
                    redirect('/panel/#baner');
                }
                if (($_POST['answer'] ?? '') !== 'yes') {
                    if (sync_needed('banner', $settings)) {
                        banner_google_approve($settings, false); // stop retrying what was just declined
                    }
                    redirect('/panel/#baner');
                }
                if (!google_is_ready()) {
                    flash('error', 'Najpierw połącz panel z Google.');
                    redirect('/panel/#google');
                }
                banner_google_approve($settings, true);
                try {
                    flash('success', (string) google_sync_tracked('banner', $settings));
                    log_activity($user, 'google', 'dni zamknięcia opublikowane w Google', 'baner');
                } catch (Throwable $e) {
                    flash('error', 'Google jeszcze nie przyjął zmiany (' . google_error_hint($e->getMessage()) . ') Panel sam spróbuje ponownie.');
                }
                redirect('/panel/#baner');

            case 'fb_publish':
                $message = trim(str_replace("\r\n", "\n", (string) ($_POST['message'] ?? '')));
                if ($message === '' || mb_strlen($message) > 5000) {
                    flash('error', 'Treść posta jest pusta albo za długa.');
                    redirect('/panel/#baner');
                }
                try {
                    $_SESSION['fb_posted'] = facebook_publish($message);
                    flash('success', 'Opublikowano post na Facebooku.');
                    log_activity($user, 'facebook', 'post opublikowany na Facebooku', 'facebook');
                } catch (Throwable $e) {
                    flash('error', 'Nie udało się opublikować na Facebooku: ' . $e->getMessage());
                }
                redirect('/panel/#baner');

            case 'facebook_config':
                $config = load_config();
                $id = trim((string) ($_POST['facebook_app_id'] ?? ''));
                $secret = trim((string) ($_POST['facebook_app_secret'] ?? ''));
                if ($id !== '') {
                    $config['facebook_app_id'] = $id;
                }
                if ($secret !== '') {
                    $config['facebook_app_secret'] = $secret;
                }
                write_json(CONFIG_FILE, $config);
                flash('success', 'Zapisano dane aplikacji Facebook.');
                redirect('/panel/#facebook');

            case 'facebook_page':
                $choice = (string) ($_POST['page'] ?? '');
                $found = null;
                foreach ($_SESSION['fb_pages'] ?? [] as $page) {
                    if ($page['id'] === $choice) {
                        $found = $page;
                    }
                }
                if (!$found) {
                    flash('error', 'Wybierz stronę z listy.');
                    redirect('/panel/#facebook');
                }
                facebook_save_state([
                    'page_id' => $found['id'],
                    'page_name' => $found['name'],
                    'page_token' => $found['token'],
                    'fb_user' => $_SESSION['fb_user'] ?? '',
                    'connected_by' => $user['name'],
                    'connected_at' => date('c'),
                ]);
                unset($_SESSION['fb_pages'], $_SESSION['fb_user']);
                flash('success', 'Wybrano stronę „' . $found['name'] . '” na Facebooku.');
                redirect('/panel/#facebook');

            case 'facebook_disconnect':
                facebook_save_state([]);
                unset($_SESSION['fb_pages'], $_SESSION['fb_user']);
                flash('success', 'Rozłączono z Facebookiem.');
                redirect('/panel/#facebook');

            case 'message_status':
                $status = ($_POST['status'] ?? '') === 'replied' ? 'replied' : 'new';
                update_message((string) ($_POST['id'] ?? ''), $status);
                if (!empty($_POST['ajax'])) {
                    header('Content-Type: application/json');
                    echo json_encode(['ok' => true]);
                    exit;
                }
                flash('success', $status === 'replied' ? 'Oznaczono jako odpisane.' : 'Oznaczono jako nowe.');
                redirect('/panel/#wiadomosci');

            case 'message_delete':
                update_message((string) ($_POST['id'] ?? ''), null, true);
                flash('success', 'Wiadomość usunięta.');
                redirect('/panel/#wiadomosci');

            case 'gallery_upload':
                $files = $_FILES['photos'] ?? null;
                if (!$files || !is_array($files['name'] ?? null) || !array_filter($files['name'])) {
                    flash('error', 'Wybierz co najmniej jedno zdjęcie.');
                    redirect('/panel/#galeria');
                }
                $settings = load_settings();
                $gallery = gallery_items($settings);
                $added = 0;
                $alt = trim((string) ($_POST['alt'] ?? ''));
                foreach ($files['name'] as $i => $originalName) {
                    if ($originalName === '') {
                        continue;
                    }
                    try {
                        $saved = save_gallery_upload([
                            'tmp_name' => $files['tmp_name'][$i],
                            'error' => $files['error'][$i],
                            'size' => $files['size'][$i],
                        ]);
                        array_unshift($gallery, $saved + ['alt' => mb_substr($alt, 0, 140), 'at' => date('c'), 'by' => $user['name']]);
                        $added++;
                    } catch (Throwable $e) {
                        flash('error', $originalName . ': ' . $e->getMessage());
                    }
                }
                $settings['gallery'] = $gallery;
                $settings['updatedAt'] = date('c');
                $settings['updatedBy'] = $user['name'];
                write_json(SETTINGS_FILE, $settings);
                if ($added) {
                    log_activity($user, 'gallery', 'dodane do galerii: ' . $added . ' ' . polish_plural($added, 'zdjęcie', 'zdjęcia', 'zdjęć'), 'galeria');
                    flash('success', $added === 1 ? 'Zdjęcie jest już w galerii na stronie.' : 'Dodano ' . $added . ' ' . polish_plural($added, 'zdjęcie', 'zdjęcia', 'zdjęć') . ' — są już w galerii na stronie.');
                }
                redirect('/panel/#galeria');

            case 'gallery_update':
            case 'gallery_delete':
            case 'gallery_move':
                $settings = load_settings();
                $src = (string) ($_POST['src'] ?? '');
                $list = 'gallery';
                $index = array_search($src, array_column(gallery_items($settings), 'src'), true);
                if ($index === false) {
                    $list = 'galleryBase';
                    $index = array_search($src, array_column($settings['galleryBase'], 'src'), true);
                }
                if ($index === false) {
                    flash('error', 'Nie znaleziono tego zdjęcia.');
                    redirect('/panel/#galeria');
                }
                $items = array_values($settings[$list] ?? []);
                if ($action === 'gallery_update') {
                    $items[$index]['alt'] = mb_substr(trim((string) ($_POST['alt'] ?? '')), 0, 140);
                    flash('success', 'Zapisano opis zdjęcia.');
                    log_activity($user, 'gallery', 'nowy opis zdjęcia w galerii', 'galeria');
                } elseif ($action === 'gallery_delete') {
                    delete_gallery_file($src); // only removes files uploaded in the panel
                    array_splice($items, $index, 1);
                    flash('success', 'Zdjęcie usunięte z galerii na stronie.');
                    log_activity($user, 'gallery', 'usunięte zdjęcie z galerii', 'galeria');
                } elseif ($list === 'gallery') {
                    $to = $index + (($_POST['dir'] ?? '') === 'up' ? -1 : 1);
                    if (isset($items[$to])) {
                        [$items[$index], $items[$to]] = [$items[$to], $items[$index]];
                    }
                }
                $settings[$list] = $items;
                $settings['updatedAt'] = date('c');
                $settings['updatedBy'] = $user['name'];
                write_json(SETTINGS_FILE, $settings);
                redirect('/panel/#galeria');

            case 'gallery_restore':
                $settings = load_settings();
                $defaults = read_json(DEFAULTS_FILE, []);
                $current = array_column($settings['galleryBase'], null, 'src');
                $restored = [];
                foreach ($defaults['galleryBase'] ?? [] as $photo) {
                    $restored[] = $current[$photo['src']] ?? $photo; // keep edited descriptions
                }
                $settings['galleryBase'] = $restored;
                $settings['updatedAt'] = date('c');
                $settings['updatedBy'] = $user['name'];
                write_json(SETTINGS_FILE, $settings);
                flash('success', 'Przywrócono usunięte zdjęcia ze strony.');
                redirect('/panel/#galeria');

            case 'reviews_refresh':
                try {
                    $cache = refresh_reviews();
                    flash('success', 'Pobrano opinie z Google (' . count($cache['reviews']) . ').');
                } catch (Throwable $e) {
                    update_json(REVIEWS_FILE, function (array &$c) use ($e) {
                        $c['error'] = $e->getMessage();
                        $c['errorAt'] = date('c');
                    });
                    flash('error', 'Nie udało się pobrać opinii: ' . $e->getMessage());
                }
                redirect('/panel/#opinie');

            case 'reviews_seen':
                update_json(REVIEWS_FILE, function (array &$c) {
                    $c['seen'] = array_values(array_unique(array_merge($c['seen'] ?? [], array_column($c['reviews'] ?? [], 'id'))));
                });
                header('Content-Type: application/json');
                echo json_encode(['ok' => true]);
                exit;

            case 'review_reply':
                $reviewName = (string) ($_POST['review'] ?? '');
                $comment = trim((string) ($_POST['comment'] ?? ''));
                if (!preg_match('#^accounts/\d+/locations/\d+/reviews/[\w-]+$#', $reviewName) || $comment === '') {
                    flash('error', 'Wpisz treść odpowiedzi.');
                    redirect('/panel/#opinie');
                }
                try {
                    reply_to_review($reviewName, mb_substr($comment, 0, 4000));
                    refresh_reviews();
                    flash('success', 'Odpowiedź opublikowana w Google.');
                    log_activity($user, 'review', 'odpowiedź na opinię w Google', 'opinie');
                } catch (Throwable $e) {
                    flash('error', 'Nie udało się wysłać odpowiedzi: ' . $e->getMessage());
                }
                redirect('/panel/#opinie');

            case 'google_config':
                $config = load_config();
                $id = trim((string) ($_POST['google_client_id'] ?? ''));
                $secret = trim((string) ($_POST['google_client_secret'] ?? ''));
                if ($id !== '') {
                    $config['google_client_id'] = $id;
                }
                if ($secret !== '') {
                    $config['google_client_secret'] = $secret;
                }
                write_json(CONFIG_FILE, $config);
                flash('success', 'Zapisano dane aplikacji Google.');
                redirect('/panel/#google');

            case 'google_location':
                $state = google_state();
                $choice = (string) ($_POST['location'] ?? '');
                $allowed = array_column($_SESSION['gbp_locations'] ?? [], 'title', 'name');
                if (!isset($allowed[$choice])) {
                    flash('error', 'Wybierz wizytówkę z listy.');
                    redirect('/panel/#google');
                }
                $state['location'] = $choice;
                $state['location_title'] = $allowed[$choice];
                google_save_state($state);
                unset($_SESSION['gbp_locations']);
                flash('success', 'Wybrano wizytówkę „' . $allowed[$choice] . '”.');
                $_SESSION['google_offer'] = banner_active(load_settings());
                redirect('/panel/#google');

            case 'google_sync':
                $current = load_settings();
                $back = in_array($_POST['back'] ?? '', ['baner', 'godziny', 'google'], true) ? $_POST['back'] : 'google';
                if (banner_active($current)) {
                    banner_google_approve($current, true); // the button says it sends the banner too
                }
                $result = google_sync_tracked('banner', $current);
                if ($result === null) {
                    flash('success', 'Najpierw połącz panel z Google.');
                    redirect('/panel/#google');
                }
                flash('success', $result);
                flash('success', google_sync_tracked('hours', $current) ?? '');
                redirect('/panel/#' . $back);

            case 'google_disconnect':
                $state = google_state();
                if (!empty($state['refresh_token'])) {
                    try {
                        http_request('POST', 'https://oauth2.googleapis.com/revoke', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['token' => $state['refresh_token']]));
                    } catch (Throwable $e) {
                        // ignore — we forget the token anyway
                    }
                }
                google_save_state(array_filter(['synced_period' => $state['synced_period'] ?? null]));
                flash('success', 'Rozłączono z Google.');
                redirect('/panel/#google');

            case 'change_password':
                $current = (string) ($_POST['current'] ?? '');
                $new = (string) ($_POST['new'] ?? '');
                $repeat = (string) ($_POST['repeat'] ?? '');
                if (!password_verify($current, $user['hash'])) {
                    flash('error', 'Obecne hasło jest nieprawidłowe.');
                } elseif (mb_strlen($new) < 8) {
                    flash('error', 'Nowe hasło musi mieć co najmniej 8 znaków.');
                } elseif ($new !== $repeat) {
                    flash('error', 'Nowe hasła nie są takie same.');
                } else {
                    $users = load_users();
                    foreach ($users as &$u) {
                        if ($u['username'] === $user['username']) {
                            $u['hash'] = password_hash($new, PASSWORD_DEFAULT);
                        }
                    }
                    unset($u);
                    save_users($users);
                    flash('success', 'Hasło zostało zmienione.');
                }
                redirect('/panel/#konto');
        }
    } catch (Throwable $e) {
        flash('error', 'Coś poszło nie tak: ' . $e->getMessage());
        redirect('/panel/');
    }
    redirect('/panel/');
}

/* =====================================================================
 * Views
 * ===================================================================== */

$user = current_user();

if (!$user) {
    render_head('Logowanie');
    $locked = login_locked_for();
    ?>
    <main class="login">
      <div class="login-card">
        <div class="brand brand-center">
          <span class="brand-mark">✂</span>
          <span class="brand-name">Sewing at Aga's</span>
        </div>
        <h1>Witaj w panelu</h1>
        <p class="muted">Zaloguj się, aby zmienić baner, godziny otwarcia lub ceny na stronie.</p>
        <?php render_flashes(); ?>
        <form method="post" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="login">
          <label class="field">
            <span>Login</span>
            <input type="text" name="username" autocomplete="username" autocapitalize="none" required autofocus <?= $locked ? 'disabled' : '' ?>>
          </label>
          <label class="field">
            <span>Hasło</span>
            <input type="password" name="password" autocomplete="current-password" required <?= $locked ? 'disabled' : '' ?>>
          </label>
          <button class="btn btn-primary btn-lg" type="submit" <?= $locked ? 'disabled' : '' ?>>Zaloguj się</button>
        </form>
      </div>
      <a class="back-link" href="/">← Wróć na stronę</a>
    </main>
    <?php
    render_foot();
    exit;
}

$settings = load_settings();
$banner = $settings['banner'];
$priceHistory = load_price_history();
$messages = load_messages();
$newMessages = count(array_filter($messages, fn ($m) => ($m['status'] ?? 'new') === 'new'));
$gallery = gallery_items($settings);
$facebook = facebook_state();
$facebookApp = facebook_app();
$facebookPages = $_SESSION['fb_pages'] ?? [];
$fbPosted = (string) ($_SESSION['fb_posted'] ?? '');
unset($_SESSION['fb_posted']);
$google = google_state();
$googleClient = google_client();

// Fetch the location list once after connecting, when no location is chosen yet
$locations = [];
$locationError = null;
if ($googleClient && !empty($google['refresh_token']) && empty($google['location'])) {
    try {
        $locations = google_list_locations();
        $_SESSION['gbp_locations'] = $locations;
        if (count($locations) === 1) {
            $google['location'] = $locations[0]['name'];
            $google['location_title'] = $locations[0]['title'];
            google_save_state($google);
            unset($_SESSION['gbp_locations']);
            $_SESSION['google_offer'] = banner_active($settings);
            $google = google_state();
        }
    } catch (Throwable $e) {
        $locationError = $e->getMessage();
    }
}

// Google reviews: refresh in the background at most every 6 hours (1 hour after an error)
$reviews = reviews_cache();
if ($googleClient && !empty($google['refresh_token']) && !empty($google['location'])) {
    $fresh = !empty($reviews['fetchedAt']) && strtotime($reviews['fetchedAt']) > time() - 6 * 3600;
    $recentError = !empty($reviews['errorAt']) && strtotime($reviews['errorAt']) > time() - 3600;
    if (!$fresh && !$recentError) {
        try {
            $reviews = refresh_reviews();
        } catch (Throwable $e) {
            $reviews = update_json(REVIEWS_FILE, function (array &$c) use ($e) {
                $c['error'] = $e->getMessage();
                $c['errorAt'] = date('c');
                return $c;
            });
        }
    }
}
$unseenReviews = unseen_reviews($reviews);

// Questions after "Opublikuj baner": Google first (it stays until answered), then Facebook
$googleOffer = !empty($_SESSION['google_offer']) && google_is_ready() && banner_active($settings);
$fbOffer = false;
if (!$googleOffer) {
    $fbOffer = !empty($_SESSION['fb_offer']) && facebook_is_ready() && banner_active($settings);
    unset($_SESSION['google_offer'], $_SESSION['fb_offer']);
}

// Google updates that failed earlier are retried quietly; then the "what's new" feed
google_retry_pending($settings);
mark_device_as_owner();
$since = visit_since($user);
$feed = activity_feed($user, $since, $settings, $messages, $reviews);
$feedSummary = activity_summary($feed);
$sinceLabel = $since ? polish_when(strtotime($since)) : null;

$firstName = explode(' ', trim($user['name']))[0];
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Dzień dobry' : ($hour < 18 ? 'Cześć' : 'Dobry wieczór');

render_head('Panel');
?>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="/panel/">
      <span class="brand-mark">✂</span>
      <span class="brand-name">Sewing at Aga's</span>
      <span class="pill">Panel</span>
    </a>
    <div class="topbar-right">
      <a class="link" href="/" target="_blank" rel="noopener">Zobacz stronę ↗</a>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout">
        <button class="btn btn-ghost btn-sm" type="submit">Wyloguj</button>
      </form>
    </div>
  </div>
</header>

<main class="container">
  <section class="hello">
    <div class="hello-row">
      <h1><?= h($greeting) ?>, <?= h($firstName) ?>! 👋</h1>
      <form method="post" class="hello-logout">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout">
        <button class="btn btn-ghost btn-sm" type="submit">Wyloguj</button>
      </form>
    </div>
    <?php if ($feed): ?>
      <details class="feed" id="feed">
        <summary>
          <span class="feed-dot" aria-hidden="true"></span>
          <span class="feed-text"><strong><?= h($feedSummary) ?></strong>
            <span class="feed-since"><?= $sinceLabel ? 'od Twojej wizyty ' . h($sinceLabel) : 'z ostatnich 7 dni' ?></span></span>
          <span class="feed-more" aria-hidden="true">▾</span>
        </summary>
        <ul class="feed-list">
          <?php foreach (array_slice($feed, 0, 8) as $item): ?>
            <li>
              <a href="#<?= h($item['tab']) ?>" class="feed-item feed-<?= h($item['kind']) ?>">
                <span class="feed-icon" aria-hidden="true"><?= $item['icon'] ?></span>
                <span class="feed-msg"><?= h($item['text']) ?></span>
                <time datetime="<?= h(date('c', $item['at'])) ?>"><?= h(polish_when($item['at'])) ?></time>
              </a>
            </li>
          <?php endforeach; ?>
          <?php if (count($feed) > 8): ?><li class="feed-rest muted">…i <?= count($feed) - 8 ?> więcej</li><?php endif; ?>
        </ul>
      </details>
    <?php else: ?>
      <p class="feed-none muted">✓ Nic nowego<?= $sinceLabel ? ' od Twojej wizyty ' . h($sinceLabel) : '' ?>.</p>
    <?php endif; ?>
  </section>

  <?php render_flashes(); ?>

  <?php require __DIR__ . '/lib/hub-view.php'; ?>

  <!-- ============ BANER ============ -->
  <section class="panel" id="panel-baner" data-panel="baner" hidden>
    <form method="post" class="card" id="banner-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_banner">
      <div class="card-head">
        <div>
          <h2>Baner o zamknięciu sklepu</h2>
          <p class="muted">Informacja na górze strony, gdy sklep jest zamknięty. Znika sama w dniu ponownego otwarcia.</p>
        </div>
        <label class="switch">
          <input type="checkbox" name="enabled" value="1" id="banner-enabled" <?= !empty($banner['enabled']) ? 'checked' : '' ?>>
          <span class="switch-track"><span class="switch-thumb"></span></span>
          <span class="switch-label" data-on="Włączony" data-off="Wyłączony"></span>
        </label>
      </div>

      <div class="banner-fields" id="banner-fields">
        <h3 class="step"><span>1</span> Jaki to wyjazd?</h3>
        <div class="choices">
          <label class="choice">
            <input type="radio" name="template" value="christmas" <?= ($banner['template'] ?? '') === 'christmas' ? 'checked' : '' ?>>
            <span class="choice-body">
              <span class="choice-icon">⭐</span>
              <span class="choice-title">Święta Bożego Narodzenia</span>
              <span class="choice-desc">Z gwiazdką i życzeniami świątecznymi dla klientów</span>
            </span>
          </label>
          <label class="choice">
            <input type="radio" name="template" value="holiday" <?= ($banner['template'] ?? 'holiday') !== 'christmas' ? 'checked' : '' ?>>
            <span class="choice-body">
              <span class="choice-icon">🌴</span>
              <span class="choice-title">Urlop / dni wolne</span>
              <span class="choice-desc">Prosta informacja, że sklep jest zamknięty w tych dniach</span>
            </span>
          </label>
        </div>

        <h3 class="step"><span>2</span> Kiedy sklep jest zamknięty?</h3>
        <div class="grid-2">
          <label class="field">
            <span>Zamknięte od (pierwszy dzień)</span>
            <input type="date" name="closedFrom" id="closed-from" value="<?= h($banner['closedFrom'] ?? '') ?>">
          </label>
          <label class="field">
            <span>Zamknięte do (ostatni dzień)</span>
            <input type="date" name="closedTo" id="closed-to" value="<?= h($banner['closedTo'] ?? '') ?>">
          </label>
        </div>
        <p class="reopen" id="reopen-info" hidden>Sklep otwiera się ponownie: <strong id="reopen-date"></strong></p>

        <h3 class="step"><span>3</span> Tak zobaczą to klienci</h3>
        <div class="preview-frame">
          <div id="banner-preview"></div>
        </div>
      </div>
      <p class="muted off-note" id="banner-off-note">Baner jest wyłączony — na stronie nic się nie pokaże.</p>

      <div class="card-foot">
        <span class="hint">
          <?php if ($googleClient && !empty($google['location'])): ?>📍 Po publikacji zapytam, czy pokazać te dni zamknięcia też w Google.
            <?= sync_line('banner', $settings) ?>
          <?php endif; ?>
          <?php if (facebook_is_ready()): ?><br>👍 Potem zapytam o post na Facebooku.<?php endif; ?>
        </span>
        <button class="btn btn-primary btn-lg" type="submit" id="banner-submit"><?= !empty($banner['enabled']) ? 'Opublikuj baner' : 'Wyłącz baner' ?></button>
      </div>
    </form>
  </section>

  <!-- ============ GODZINY ============ -->
  <section class="panel" id="panel-godziny" data-panel="godziny" hidden>
    <form method="post" class="card" id="hours-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_hours">
      <div class="card-head">
        <div>
          <h2>Godziny otwarcia</h2>
          <p class="muted">Zwykłe godziny w tygodniu. Pokazują się na stronie (na górze strony i w sekcji z mapą) i w wizytówce Google. Na urlop lub święta użyj zakładki <strong>Baner</strong>.</p>
        </div>
      </div>

      <div class="hours">
        <?php foreach (WEEK_DAYS as $key => $label): $day = $settings['hours'][$key]; $isOpen = empty($day['closed']); ?>
          <div class="hours-row<?= $isOpen ? '' : ' is-closed' ?>" data-day="<?= h($key) ?>">
            <span class="hours-day"><?= h($label) ?></span>
            <label class="switch switch-sm">
              <input type="checkbox" name="hours[<?= h($key) ?>][isOpen]" value="1" class="hours-toggle" <?= $isOpen ? 'checked' : '' ?>>
              <span class="switch-track"><span class="switch-thumb"></span></span>
              <span class="switch-label" data-on="Otwarte" data-off="Zamknięte"></span>
            </label>
            <span class="hours-times">
              <input class="input" type="time" step="900" name="hours[<?= h($key) ?>][open]" value="<?= h($day['open']) ?>" aria-label="<?= h($label) ?> – otwarcie" <?= $isOpen ? '' : 'disabled' ?>>
              <span class="hours-dash">–</span>
              <input class="input" type="time" step="900" name="hours[<?= h($key) ?>][close]" value="<?= h($day['close']) ?>" aria-label="<?= h($label) ?> – zamknięcie" <?= $isOpen ? '' : 'disabled' ?>>
            </span>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="card-foot">
        <?php if ($googleClient && !empty($google['location'])): ?>
          <span class="hint">📍 Zapis zaktualizuje też wizytówkę Google. <?= sync_line('hours', $settings) ?></span>
        <?php else: ?>
          <span class="hint"></span>
        <?php endif; ?>
        <button class="btn btn-primary btn-lg" type="submit">Zapisz godziny</button>
      </div>
    </form>
  </section>

  <!-- ============ CENNIK ============ -->
  <section class="panel" id="panel-cennik" data-panel="cennik" hidden>
    <form method="post" class="card" id="pricing-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_pricing">
      <div class="card-head">
        <div>
          <h2>Cennik</h2>
          <p class="muted">Kliknij kategorię, zmień cenę i kliknij <strong>Zapisz cennik</strong>. Zaznacz <em>„od”</em>, jeśli cena jest orientacyjna (na stronie pojawi się „from £20”).</p>
        </div>
      </div>

      <?php foreach ($settings['pricing'] as $ci => $category): ?>
        <details class="category" <?= $ci === 0 ? 'open' : '' ?>>
          <summary>
            <span class="category-thumb" style="background-image:url('<?= h($category['image']) ?>')"></span>
            <span class="category-title"><?= h($category['title']) ?></span>
            <span class="category-count"><?= h(count_services(count($category['items']))) ?></span>
            <span class="chevron">⌄</span>
          </summary>
          <div class="rows" data-category="<?= (int) $ci ?>">
            <div class="row row-head">
              <span>Usługa (kliknij, aby zmienić nazwę)</span><span>Cena</span><span class="center">od</span><span></span>
            </div>
            <?php foreach ($category['items'] as $ii => $item): $f = 'pricing[' . (int) $ci . '][items][' . (int) $ii . ']'; $itemHistory = price_history_for($priceHistory, $category['title'], $item['name']); ?>
              <div class="row">
                <input type="hidden" name="<?= $f ?>[orig]" value="<?= (int) $ii ?>">
                <input type="hidden" class="name-input" name="<?= $f ?>[name]" value="<?= h($item['name']) ?>">
                <button type="button" class="name-btn" title="Kliknij, aby zmienić nazwę"><span class="name-text"><?= h($item['name']) ?></span><span class="name-edit" aria-hidden="true">✎</span></button>
                <span class="money"><span>£</span><input class="input" type="text" inputmode="decimal" name="<?= $f ?>[price]" value="<?= h($item['price']) ?>" aria-label="Cena"></span>
                <label class="from-box" title="Cena „od”"><input type="checkbox" name="<?= $f ?>[from]" value="1" <?= !empty($item['from']) ? 'checked' : '' ?>><span>od</span></label>
                <span class="row-tools">
                  <?php if ($itemHistory): ?>
                    <button type="button" class="icon-btn history-btn" title="Historia ceny" aria-label="Historia ceny" data-history="<?= h(json_encode(array_map(fn ($e) => ['at' => date('d.m.Y H:i', strtotime($e['at'])), 'by' => $e['by'] ?? '', 'text' => describe_price_change($e), 'type' => $e['type'] ?? ''], $itemHistory), JSON_UNESCAPED_UNICODE)) ?>">🕘</button>
                  <?php endif; ?>
                  <button type="button" class="icon-btn remove-row" title="Usuń usługę" aria-label="Usuń usługę">✕</button>
                </span>
              </div>
            <?php endforeach; ?>
            <button type="button" class="btn btn-soft btn-sm add-row" data-category="<?= (int) $ci ?>">+ Dodaj usługę</button>
          </div>
        </details>
      <?php endforeach; ?>

      <details class="history-all">
        <summary>🕘 Historia zmian cen <span class="muted small">(<?= count($priceHistory) ?>)</span></summary>
        <?php if (!$priceHistory): ?>
          <p class="muted small">Na razie brak zmian. Od teraz każda zmiana ceny, nazwy, dodanie lub usunięcie usługi zapisze się tutaj z datą i osobą.</p>
        <?php else: ?>
          <ul class="history-list">
            <?php foreach (array_slice(array_reverse($priceHistory), 0, 100) as $entry): ?>
              <li class="history-item type-<?= h($entry['type'] ?? 'price') ?>">
                <span class="history-when"><?= h(date('d.m.Y H:i', strtotime($entry['at']))) ?><?= !empty($entry['by']) ? ' · ' . h($entry['by']) : '' ?></span>
                <span class="history-what"><strong><?= h($entry['name']) ?></strong> <span class="muted">(<?= h($entry['category']) ?>)</span></span>
                <span class="history-change"><?= h(describe_price_change($entry)) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </details>

      <div class="card-foot sticky-foot">
        <span class="hint" id="pricing-dirty" hidden>Masz niezapisane zmiany</span>
        <button class="btn btn-primary btn-lg" type="submit">Zapisz cennik</button>
      </div>
    </form>
  </section>

  <!-- ============ GALERIA ============ -->
  <section class="panel" id="panel-galeria" data-panel="galeria" hidden>
    <div class="card">
      <div class="card-head">
        <div>
          <h2>Galeria prac</h2>
          <p class="muted">Dodaj zdjęcie prosto z telefonu, a od razu pojawi się na górze galerii na stronie. Zdjęcia same się zmniejszają, żeby strona działała szybko.</p>
        </div>
      </div>

      <form method="post" enctype="multipart/form-data" class="upload" id="gallery-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="gallery_upload">
        <label class="upload-drop">
          <input type="file" name="photos[]" accept="image/*" multiple id="gallery-input">
          <span class="upload-icon">📷</span>
          <span class="upload-title">Zrób zdjęcie lub wybierz z galerii</span>
          <span class="muted small" id="gallery-picked">Możesz wybrać kilka naraz.</span>
        </label>
        <div class="upload-previews" id="gallery-previews"></div>
        <label class="field">
          <span>Krótki opis po angielsku (opcjonalnie)</span>
          <input type="text" name="alt" maxlength="140" placeholder="np. Wedding dress alteration">
        </label>
        <button class="btn btn-primary btn-lg" type="submit" id="gallery-submit" disabled>Dodaj do galerii</button>
      </form>

      <?php
        $basePhotos = $settings['galleryBase'];
        $defaultBase = read_json(DEFAULTS_FILE, [])['galleryBase'] ?? [];
        $removedBase = count($defaultBase) - count(array_intersect(array_column($defaultBase, 'src'), array_column($basePhotos, 'src')));
        $allPhotos = array_merge(
            array_map(fn ($p, $i) => $p + ['kind' => 'upload', 'pos' => $i], $gallery, array_keys($gallery)),
            array_map(fn ($p) => $p + ['kind' => 'base'], $basePhotos)
        );
      ?>
      <h3 class="step"><span><?= count($allPhotos) ?></span> Zdjęcia w galerii na stronie</h3>
      <p class="muted small">Najpierw Twoje nowe zdjęcia (pokazują się na górze galerii), potem zdjęcia, które były na stronie od początku. Opis jest po angielsku. Czytają go Google i osoby niewidome.</p>
      <?php if (!$allPhotos): ?>
        <p class="muted small">Galeria jest pusta.</p>
      <?php endif; ?>
      <div class="gallery-grid">
        <?php foreach ($allPhotos as $photo): $isUpload = $photo['kind'] === 'upload'; ?>
          <div class="gallery-item">
            <div class="gallery-thumb">
              <img src="<?= h($photo['src']) ?>" alt="<?= h($photo['alt'] ?? '') ?>" loading="lazy">
              <span class="gallery-tag <?= $isUpload ? 'tag-new' : '' ?>"><?= $isUpload ? 'Dodane ' . h(date('d.m.Y', strtotime($photo['at'] ?? 'now'))) : 'Ze strony' ?></span>
            </div>
            <form method="post" class="gallery-alt">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="gallery_update">
              <input type="hidden" name="src" value="<?= h($photo['src']) ?>">
              <textarea class="input" name="alt" rows="2" maxlength="140" placeholder="Opis (po angielsku)" aria-label="Opis zdjęcia"><?= h($photo['alt'] ?? '') ?></textarea>
              <button class="btn btn-soft btn-sm" type="submit">Zapisz opis</button>
            </form>
            <div class="gallery-actions">
              <?php if ($isUpload): ?>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="gallery_move">
                  <input type="hidden" name="src" value="<?= h($photo['src']) ?>">
                  <button class="icon-btn" type="submit" name="dir" value="up" title="Przesuń wcześniej" <?= $photo['pos'] === 0 ? 'disabled' : '' ?>>↑</button>
                  <button class="icon-btn" type="submit" name="dir" value="down" title="Przesuń później" <?= $photo['pos'] === count($gallery) - 1 ? 'disabled' : '' ?>>↓</button>
                </form>
              <?php else: ?>
                <span></span>
              <?php endif; ?>
              <form method="post" data-confirm="Usunąć to zdjęcie z galerii na stronie?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="gallery_delete">
                <input type="hidden" name="src" value="<?= h($photo['src']) ?>">
                <button class="btn btn-ghost btn-sm btn-danger" type="submit">🗑 Usuń</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($removedBase > 0): ?>
        <form method="post" class="inline-actions">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="gallery_restore">
          <button class="btn btn-ghost btn-sm" type="submit">↺ Przywróć usunięte zdjęcia ze strony (<?= $removedBase ?>)</button>
        </form>
      <?php endif; ?>
    </div>
  </section>

  <!-- ============ WIADOMOŚCI ============ -->
  <section class="panel" id="panel-wiadomosci" data-panel="wiadomosci" hidden>
    <div class="card">
      <div class="card-head">
        <div>
          <h2>Wiadomości ze strony</h2>
          <p class="muted">Wszystko, co klienci wysłali przez formularz kontaktowy. Kopia dalej przychodzi też na maila. Wiadomości starsze niż rok usuwają się same.</p>
        </div>
        <?php if ($messages): ?>
          <div class="segmented" role="group" aria-label="Filtr">
            <button type="button" class="seg active" data-filter="all">Wszystkie</button>
            <button type="button" class="seg" data-filter="new">Nowe (<?= $newMessages ?>)</button>
          </div>
        <?php endif; ?>
      </div>
      <?php if (!$messages): ?>
        <div class="empty">✉️<p>Na razie brak wiadomości. Pojawią się tutaj, gdy ktoś wyśle formularz na stronie.</p></div>
      <?php else: ?>
        <div class="messages">
          <?php foreach ($messages as $m): $isNew = ($m['status'] ?? 'new') === 'new'; ?>
            <article class="message<?= $isNew ? ' is-new' : '' ?>" data-status="<?= $isNew ? 'new' : 'replied' ?>">
              <header>
                <div>
                  <strong><?= h($m['name']) ?></strong>
                  <a class="muted small" href="mailto:<?= h($m['email']) ?>"><?= h($m['email']) ?></a>
                </div>
                <span class="message-meta">
                  <span class="status-pill <?= $isNew ? 'pill-new' : 'pill-done' ?>"><?= $isNew ? 'Nowa' : 'Odpisane' ?></span>
                  <span class="muted small"><?= h(date('d.m.Y H:i', strtotime($m['at']))) ?></span>
                </span>
              </header>
              <p class="message-body"><?= nl2br(h($m['message'])) ?></p>
              <footer>
                <a class="btn btn-soft btn-sm" href="mailto:<?= h($m['email']) ?>?subject=<?= rawurlencode("Re: your message to Sewing at Aga's") ?>&body=<?= rawurlencode("\n\n---\n" . $m['message']) ?>">↩ Odpisz mailem</a>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="message_status">
                  <input type="hidden" name="id" value="<?= h($m['id']) ?>">
                  <input type="hidden" name="status" value="<?= $isNew ? 'replied' : 'new' ?>">
                  <button class="btn btn-ghost btn-sm" type="submit"><?= $isNew ? '✓ Oznacz jako odpisane' : 'Oznacz jako nowe' ?></button>
                </form>
                <form method="post" data-confirm="Usunąć tę wiadomość na zawsze?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="message_delete">
                  <input type="hidden" name="id" value="<?= h($m['id']) ?>">
                  <button class="icon-btn" type="submit" title="Usuń wiadomość">🗑</button>
                </form>
              </footer>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- ============ OPINIE ============ -->
  <section class="panel" id="panel-opinie" data-panel="opinie" hidden>
    <div class="card">
      <div class="card-head">
        <div>
          <h2>Opinie Google</h2>
          <p class="muted">Opinie z wizytówki Google. Nowe są oznaczone, a na każdą możesz odpowiedzieć prosto stąd.</p>
        </div>
        <?php if ($googleClient && !empty($google['location'])): ?>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reviews_refresh">
            <button class="btn btn-soft btn-sm" type="submit">↻ Odśwież</button>
          </form>
        <?php endif; ?>
      </div>

      <?php if (!$googleClient || empty($google['location'])): ?>
        <div class="notice"><strong>Najpierw połącz panel z Google.</strong><p>Zakładka „Google” → „Połącz z Google”.</p></div>
      <?php elseif (empty($reviews['reviews'])): ?>
        <div class="notice">
          <?php if (empty($reviews['error'])): ?>
            <strong>Pobieram opinie…</strong><p>Kliknij „Odśwież”.</p>
          <?php else: $err = (string) $reviews['error']; ?>
            <strong>Opinie nie są jeszcze dostępne.</strong>
            <?php if (str_contains($err, 'has not been used') || str_contains($err, 'is disabled') || str_contains($err, 'SERVICE_DISABLED')): ?>
              <p>W Google Cloud trzeba raz włączyć „Google My Business API”. <a href="https://console.cloud.google.com/apis/library/mybusiness.googleapis.com" target="_blank" rel="noopener">Otwórz tę stronę ↗</a>, kliknij „Włącz”, odczekaj kilka minut i kliknij „Odśwież”.</p>
            <?php elseif (str_contains($err, '429') || str_contains($err, 'Quota') || str_contains($err, 'dostępu do API')): ?>
              <p>Google jeszcze nie zatwierdził dostępu do API wizytówek (wniosek złożony 17.12.2026, zwykle 7–10 dni roboczych). Gdy zatwierdzi, opinie pojawią się tu same.</p>
            <?php else: ?>
              <p><?= h($err) ?></p>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="review-summary">
          <span class="review-score"><?= h(number_format((float) ($reviews['average'] ?? 0), 1)) ?></span>
          <span><span class="stars"><?= str_repeat('★', (int) round((float) ($reviews['average'] ?? 0))) ?></span><br><span class="muted small"><?= (int) ($reviews['total'] ?? count($reviews['reviews'])) ?> opinii · odświeżono <?= h(date('d.m H:i', strtotime($reviews['fetchedAt']))) ?></span></span>
        </div>
        <?php $unseenIds = array_flip(array_column($unseenReviews, 'id')); ?>
        <div class="reviews">
          <?php foreach (array_slice($reviews['reviews'], 0, 50) as $r): ?>
            <article class="review<?= isset($unseenIds[$r['id']]) ? ' is-new' : '' ?>">
              <header>
                <?php if ($r['photo']): ?><img src="<?= h($r['photo']) ?>" alt="" referrerpolicy="no-referrer" loading="lazy"><?php else: ?><span class="avatar"><?= h(mb_substr($r['author'], 0, 1)) ?></span><?php endif; ?>
                <div>
                  <strong><?= h($r['author']) ?></strong>
                  <span class="stars"><?= str_repeat('★', $r['stars']) ?><span class="stars-off"><?= str_repeat('★', 5 - $r['stars']) ?></span></span>
                </div>
                <span class="muted small"><?= $r['at'] ? h(date('d.m.Y', strtotime($r['at']))) : '' ?><?= isset($unseenIds[$r['id']]) ? ' <b class="status-pill pill-new">Nowa</b>' : '' ?></span>
              </header>
              <?php if ($r['comment'] !== ''): ?><p class="review-text"><?= nl2br(h(preg_replace('/\(Translated by Google\).*$/s', '', $r['comment']))) ?></p><?php endif; ?>
              <?php if ($r['reply'] !== ''): ?>
                <div class="review-reply"><strong>Twoja odpowiedź:</strong> <?= nl2br(h($r['reply'])) ?></div>
              <?php else: ?>
                <details class="reply-box">
                  <summary>↩ Odpowiedz</summary>
                  <form method="post" class="stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="review_reply">
                    <input type="hidden" name="review" value="<?= h($r['name']) ?>">
                    <textarea class="input" name="comment" rows="3" maxlength="4000" placeholder="Thank you so much, <?= h(explode(' ', $r['author'])[0]) ?>!"></textarea>
                    <button class="btn btn-primary btn-sm" type="submit">Opublikuj odpowiedź w Google</button>
                  </form>
                </details>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- ============ STATYSTYKI ============ -->
  <section class="panel" id="panel-statystyki" data-panel="statystyki" hidden>
    <div class="card stats-card">
      <div class="card-head">
        <div>
          <h2>Statystyki strony</h2>
          <p class="muted">Ile osób odwiedza stronę i jak się z Wami kontaktują. Liczymy anonimowo, bez ciasteczek u klientów. Wasze własne wejścia (z telefonów i komputerów, na których logowaliście się do panelu) nie są liczone.</p>
        </div>
        <div class="segmented" role="group" aria-label="Okres" id="stats-range">
          <button type="button" class="seg" data-days="7">7 dni</button>
          <button type="button" class="seg active" data-days="30">30 dni</button>
          <button type="button" class="seg" data-days="90">90 dni</button>
        </div>
      </div>

      <div class="stat-grid" id="stat-cards"></div>

      <div class="chart-card">
        <div class="chart-head">
          <div class="chart-metrics" role="group" aria-label="Co pokazać na wykresie" id="stats-metric">
            <button type="button" class="chip active" data-metric="visitors">👀 Odwiedzający</button>
            <button type="button" class="chip" data-metric="view">📄 Wyświetlenia</button>
            <button type="button" class="chip" data-metric="contact">📞 Kontakty</button>
          </div>
          <div class="chart-total"><span id="chart-total">0</span><small id="chart-sub"></small></div>
        </div>
        <div class="chart-wrap" id="chart"></div>
        <p class="muted small chart-note" id="chart-note"></p>
      </div>

      <div class="breakdown" id="stats-breakdown"></div>
    </div>
    <script type="application/json" id="stats-data"><?= json_encode(['series' => stats_series(180), 'since' => stats_summary(1)['since']], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  </section>

  <!-- ============ GOOGLE ============ -->
  <section class="panel" id="panel-google" data-panel="google" hidden>
    <div class="card">
      <div class="card-head">
        <div>
          <h2>Wizytówka Google</h2>
          <p class="muted">Po połączeniu, godziny otwarcia i dni zamknięcia z banera trafiają automatycznie do wizytówki w Google i Mapach Google.</p>
        </div>
      </div>

      <?php if (!$googleClient): ?>
        <div class="notice">
          <strong>Integracja nie jest jeszcze skonfigurowana.</strong>
          <p>Bartek musi raz wpisać dane aplikacji Google (poniżej). Potem wystarczy kliknąć „Połącz z Google”.</p>
        </div>
      <?php elseif (empty($google['refresh_token'])): ?>
        <div class="connect">
          <a class="btn btn-google btn-lg" href="/panel/google-connect.php">
            <svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C36.9 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
            Połącz z Google
          </a>
          <p class="muted">Zaloguj się kontem Google, które zarządza wizytówką „Sewing at Aga's” (Twoim albo Bartka).</p>
        </div>
      <?php elseif (empty($google['location'])): ?>
        <?php if ($locationError): ?>
          <div class="notice notice-error"><strong>Nie udało się pobrać wizytówek.</strong><p><?= h($locationError) ?></p></div>
        <?php elseif (!$locations): ?>
          <div class="notice notice-error"><strong>To konto Google nie zarządza żadną wizytówką.</strong><p>Rozłącz i połącz ponownie, logując się właściwym kontem.</p></div>
        <?php else: ?>
          <form method="post" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="google_location">
            <p><strong>Którą wizytówkę aktualizować?</strong></p>
            <?php foreach ($locations as $i => $loc): ?>
              <label class="choice choice-row">
                <input type="radio" name="location" value="<?= h($loc['name']) ?>" <?= $i === 0 ? 'checked' : '' ?>>
                <span class="choice-body"><span class="choice-title"><?= h($loc['title']) ?></span><span class="choice-desc"><?= h($loc['address']) ?></span></span>
              </label>
            <?php endforeach; ?>
            <button class="btn btn-primary" type="submit">Wybierz</button>
          </form>
        <?php endif; ?>
      <?php else: ?>
        <div class="connected">
          <span class="connected-dot"></span>
          <div>
            <strong>Połączono z wizytówką „<?= h($google['location_title'] ?? '') ?>”</strong>
            <p class="muted">
              <?= !empty($google['email']) ? 'Konto: ' . h($google['email']) . ' · ' : '' ?>
              <?= !empty($google['last_sync']) ? 'Ostatnia aktualizacja: ' . h(date('d.m.Y H:i', strtotime($google['last_sync']))) : 'Jeszcze nie aktualizowano' ?>
            </p>
          </div>
        </div>
        <form method="post" class="inline-actions">
          <?= csrf_field() ?>
          <button class="btn btn-soft" type="submit" name="action" value="google_sync">Wyślij godziny i baner do Google teraz</button>
        </form>
      <?php endif; ?>

      <?php if ($googleClient && !empty($google['refresh_token'])): ?>
        <form method="post" class="inline-actions" data-confirm="Na pewno rozłączyć panel od Google?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="google_disconnect">
          <button class="btn btn-ghost btn-sm" type="submit">Rozłącz z Google</button>
        </form>
      <?php endif; ?>

      <details class="advanced" <?= !$googleClient ? 'open' : '' ?>>
        <summary>Ustawienia techniczne (dla Bartka)</summary>
        <form method="post" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="google_config">
          <p class="muted small">Google Cloud Console → APIs &amp; Services → Credentials → OAuth client ID (typ: Web application). Dodaj ten adres jako <em>Authorized redirect URI</em>:</p>
          <code class="copy" data-copy><?= h(google_redirect_uri()) ?></code>
          <label class="field">
            <span>Client ID</span>
            <input type="text" name="google_client_id" value="<?= h(load_config()['google_client_id'] ?? '') ?>" autocomplete="off" spellcheck="false">
          </label>
          <label class="field">
            <span>Client secret <?= $googleClient ? '(zapisany — wpisz tylko, by zmienić)' : '' ?></span>
            <input type="password" name="google_client_secret" value="" autocomplete="new-password" spellcheck="false">
          </label>
          <button class="btn btn-soft" type="submit">Zapisz dane aplikacji</button>
        </form>
      </details>
    </div>
  </section>

  <!-- ============ FACEBOOK ============ -->
  <section class="panel" id="panel-facebook" data-panel="facebook" hidden>
    <div class="card">
      <div class="card-head">
        <div>
          <h2>Strona na Facebooku</h2>
          <p class="muted">Po połączeniu, przy każdym zapisie banera panel zapyta, czy opublikować też post na Facebooku. Treść posta dobiera się sama do szablonu (Święta albo Urlop) i możesz ją jeszcze poprawić przed publikacją.</p>
        </div>
      </div>

      <?php if (!$facebookApp): ?>
        <div class="notice">
          <strong>Integracja nie jest jeszcze skonfigurowana.</strong>
          <p>Bartek musi raz wpisać dane aplikacji Facebook (poniżej). Potem wystarczy kliknąć „Połącz z Facebookiem”.</p>
        </div>
      <?php elseif ($facebookPages): ?>
        <form method="post" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="facebook_page">
          <p><strong>Na której stronie publikować posty?</strong></p>
          <?php foreach ($facebookPages as $i => $page): ?>
            <label class="choice choice-row">
              <input type="radio" name="page" value="<?= h($page['id']) ?>" <?= $i === 0 ? 'checked' : '' ?>>
              <span class="choice-body"><span class="choice-title"><?= h($page['name']) ?></span></span>
            </label>
          <?php endforeach; ?>
          <button class="btn btn-primary" type="submit">Wybierz</button>
        </form>
      <?php elseif (empty($facebook['page_id'])): ?>
        <div class="connect">
          <a class="btn btn-facebook btn-lg" href="/panel/facebook-connect.php">
            <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path fill="#fff" d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.33l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg>
            Połącz z Facebookiem
          </a>
          <p class="muted">Zaloguj się kontem Facebook, które jest administratorem strony „Sewing at Aga’s”, i zaznacz tę stronę na liście.</p>
        </div>
      <?php else: ?>
        <div class="connected">
          <span class="connected-dot"></span>
          <div>
            <strong>Połączono ze stroną „<?= h($facebook['page_name'] ?? '') ?>”</strong>
            <p class="muted">
              <?= !empty($facebook['fb_user']) ? 'Połączone przez: ' . h($facebook['fb_user']) : '' ?>
              <?php if (!empty($facebook['last_post']['url'])): ?>
                · Ostatni post: <a href="<?= h($facebook['last_post']['url']) ?>" target="_blank" rel="noopener"><?= h(date('d.m.Y H:i', strtotime($facebook['last_post']['at']))) ?> ↗</a>
              <?php endif; ?>
            </p>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($facebookApp && !empty($facebook['page_id'])): ?>
        <form method="post" class="inline-actions" data-confirm="Na pewno rozłączyć panel od Facebooka?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="facebook_disconnect">
          <button class="btn btn-ghost btn-sm" type="submit">Rozłącz z Facebookiem</button>
        </form>
      <?php endif; ?>

      <details class="advanced" <?= !$facebookApp ? 'open' : '' ?>>
        <summary>Ustawienia techniczne (dla Bartka)</summary>
        <form method="post" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="facebook_config">
          <p class="muted small">developers.facebook.com → Moje aplikacje → aplikacja z przypadkiem użycia „Zarządzaj wszystkim na stronie” (uprawnienia pages_show_list, pages_manage_posts, pages_read_engagement). W ustawieniach logowania przez Facebooka dodaj ten adres jako <em>Valid OAuth Redirect URI</em>:</p>
          <code class="copy" data-copy><?= h(facebook_redirect_uri()) ?></code>
          <label class="field">
            <span>App ID</span>
            <input type="text" name="facebook_app_id" value="<?= h(load_config()['facebook_app_id'] ?? '') ?>" autocomplete="off" spellcheck="false">
          </label>
          <label class="field">
            <span>App secret <?= $facebookApp ? '(zapisany — wpisz tylko, by zmienić)' : '' ?></span>
            <input type="password" name="facebook_app_secret" value="" autocomplete="new-password" spellcheck="false">
          </label>
          <button class="btn btn-soft" type="submit">Zapisz dane aplikacji</button>
        </form>
      </details>
    </div>
  </section>

  <!-- ============ KONTO ============ -->
  <section class="panel" id="panel-konto" data-panel="konto" hidden>
    <form method="post" class="card narrow">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="card-head">
        <div>
          <h2>Zmiana hasła</h2>
          <p class="muted">Zalogowano jako <strong><?= h($user['name']) ?></strong> (login: <?= h($user['username']) ?>).</p>
        </div>
      </div>
      <div class="stack">
        <label class="field"><span>Obecne hasło</span><input type="password" name="current" autocomplete="current-password" required></label>
        <label class="field"><span>Nowe hasło (min. 8 znaków)</span><input type="password" name="new" autocomplete="new-password" minlength="8" required></label>
        <label class="field"><span>Powtórz nowe hasło</span><input type="password" name="repeat" autocomplete="new-password" minlength="8" required></label>
      </div>
      <div class="card-foot">
        <span class="hint"></span>
        <button class="btn btn-primary" type="submit">Zmień hasło</button>
      </div>
    </form>
  </section>

  <p class="footnote">
    <?php if (!empty($settings['updatedAt'])): ?>
      Ostatnia zmiana: <?= h(date('d.m.Y H:i', strtotime($settings['updatedAt']))) ?><?= !empty($settings['updatedBy']) ? ' · ' . h($settings['updatedBy']) : '' ?>
    <?php endif; ?>
  </p>
</main>

<form method="post" id="google-publish" hidden>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="google_publish">
  <input type="hidden" name="answer" value="yes">
</form>
<?php if ($googleOffer): ?>
<dialog class="modal" id="google-offer" data-autoopen data-must-answer>
  <form method="post" class="modal-card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="google_publish">
    <div class="modal-icon modal-icon-google">G</div>
    <h2>Czy opublikować też na profilu firmy w Google?</h2>
    <p class="muted">W wizytówce „<?= h($google['location_title'] ?? '') ?>” i w Mapach Google sklep będzie oznaczony jako zamknięty:</p>
    <p class="modal-dates"><?= h(polish_date($banner['closedFrom'])) ?> – <?= h(polish_date($banner['closedTo'])) ?></p>
    <div class="modal-actions">
      <button class="btn btn-ghost btn-lg" type="submit" name="answer" value="no" data-dismiss>Nie</button>
      <button class="btn btn-primary btn-lg" type="submit" name="answer" value="yes">Tak, opublikuj</button>
    </div>
  </form>
</dialog>
<?php endif; ?>
<?php if ($fbOffer): ?>
<dialog class="modal" id="fb-offer" data-autoopen>
  <form method="post" class="modal-card">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="fb_publish">
    <div class="modal-icon modal-icon-fb">f</div>
    <h2>Czy opublikować też na Facebooku?</h2>
    <p class="muted">Post pojawi się na stronie „<?= h($facebook['page_name'] ?? '') ?>”. Możesz poprawić treść przed publikacją.</p>
    <textarea class="input modal-text" name="message" rows="11" maxlength="5000"><?= h(facebook_post_text($banner, $settings['hours'])) ?></textarea>
    <p class="muted small">Pod postem pojawi się też link do strony sewingataga.co.uk.</p>
    <div class="modal-actions">
      <button class="btn btn-ghost btn-lg" type="button" data-close>Nie</button>
      <button class="btn btn-facebook btn-lg" type="submit">Tak, opublikuj</button>
    </div>
  </form>
</dialog>
<?php endif; ?>
<?php if ($fbPosted !== ''): ?>
<dialog class="modal" id="fb-posted" data-autoopen>
  <div class="modal-card center">
    <div class="modal-icon modal-icon-ok">✓</div>
    <h2>Post jest na Facebooku!</h2>
    <p class="muted">Kliknij, żeby zobaczyć go na stronie Facebooka.</p>
    <div class="modal-actions">
      <button class="btn btn-ghost btn-lg" type="button" data-close>Zamknij</button>
      <a class="btn btn-facebook btn-lg" href="<?= h($fbPosted) ?>" target="_blank" rel="noopener">Zobacz post na Facebooku ↗</a>
    </div>
  </div>
</dialog>
<?php endif; ?>

<template id="row-template">
  <div class="row">
    <input type="hidden" class="name-input" data-field="name" value="">
    <button type="button" class="name-btn is-empty" title="Kliknij, aby wpisać nazwę"><span class="name-text">Wpisz nazwę usługi…</span><span class="name-edit" aria-hidden="true">✎</span></button>
    <span class="money"><span>£</span><input class="input" type="text" inputmode="decimal" data-field="price" placeholder="0" aria-label="Cena"></span>
    <label class="from-box" title="Cena „od”"><input type="checkbox" data-field="from" value="1"><span>od</span></label>
    <span class="row-tools"><button type="button" class="icon-btn remove-row" title="Usuń usługę" aria-label="Usuń usługę">✕</button></span>
  </div>
</template>

<dialog class="modal" id="name-dialog">
  <form method="dialog" class="modal-card">
    <h2>Nazwa usługi</h2>
    <p class="muted">Tak nazwa będzie wyglądać na stronie, np. „Jeans: Shorten”.</p>
    <textarea class="input modal-text name-area" rows="3" maxlength="80" aria-label="Nazwa usługi"></textarea>
    <p class="muted small"><span class="name-count">0</span>/80 znaków</p>
    <div class="modal-actions">
      <button class="btn btn-ghost btn-lg" type="button" data-close>Anuluj</button>
      <button class="btn btn-primary btn-lg name-ok" type="button">Gotowe</button>
    </div>
  </form>
</dialog>

<dialog class="modal" id="history-dialog">
  <div class="modal-card">
    <h2>Historia ceny</h2>
    <p class="muted history-title"></p>
    <ul class="history-list"></ul>
    <div class="modal-actions">
      <button class="btn btn-ghost btn-lg" type="button" data-close>Zamknij</button>
    </div>
  </div>
</dialog>
<?php
render_foot();
