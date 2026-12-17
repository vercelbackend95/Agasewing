<?php
declare(strict_types=1);

/*
 * Sewing at Aga's — admin panel core.
 * Plain PHP, no database: everything is stored as JSON in ../data (denied over HTTP).
 */

const PANEL_ROOT = __DIR__ . '/..';
const DATA_DIR = PANEL_ROOT . '/data';
const SETTINGS_FILE = DATA_DIR . '/settings.json';
const USERS_FILE = DATA_DIR . '/users.json';
const CONFIG_FILE = DATA_DIR . '/config.json';
const GOOGLE_FILE = DATA_DIR . '/google.json';
const FACEBOOK_FILE = DATA_DIR . '/facebook.json';
const ATTEMPTS_FILE = DATA_DIR . '/login-attempts.json';
const PRICE_HISTORY_FILE = DATA_DIR . '/price-history.json';
const MESSAGES_FILE = DATA_DIR . '/messages.json';
const STATS_FILE = DATA_DIR . '/stats.json';
const REVIEWS_FILE = DATA_DIR . '/reviews.json';
const RATE_FILE = DATA_DIR . '/rate-limit.json';
const GALLERY_DIR = PANEL_ROOT . '/../uploads/gallery';
const GALLERY_URL = '/uploads/gallery/';
const DEFAULTS_FILE = PANEL_ROOT . '/defaults.json';

const MAX_LOGIN_ATTEMPTS = 5;
const LOCKOUT_SECONDS = 900;

date_default_timezone_set('Europe/London');

/* ---------- storage ---------- */

function read_json(string $file, $fallback = null)
{
    if (!is_file($file)) {
        return $fallback;
    }
    $raw = file_get_contents($file);
    if ($raw === false) {
        return $fallback;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $fallback;
}

function write_json(string $file, array $data): void
{
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true)) {
        throw new RuntimeException('Nie można utworzyć katalogu danych.');
    }
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false || !rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('Nie udało się zapisać pliku na serwerze.');
    }
    @chmod($file, 0640);
}

/** Monday-first week: key => Polish name. */
const WEEK_DAYS = [
    'monday' => 'Poniedziałek',
    'tuesday' => 'Wtorek',
    'wednesday' => 'Środa',
    'thursday' => 'Czwartek',
    'friday' => 'Piątek',
    'saturday' => 'Sobota',
    'sunday' => 'Niedziela',
];

function default_hours(): array
{
    $open = fn (string $close) => ['closed' => false, 'open' => '09:00', 'close' => $close];
    $closed = ['closed' => true, 'open' => '09:00', 'close' => '17:00'];
    return [
        'monday' => $open('17:00'),
        'tuesday' => $open('17:00'),
        'wednesday' => $open('17:00'),
        'thursday' => $closed,
        'friday' => $open('17:00'),
        'saturday' => $open('14:00'),
        'sunday' => $closed,
    ];
}

function valid_time(string $value): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value);
}

function valid_hours($hours): bool
{
    if (!is_array($hours)) {
        return false;
    }
    foreach (array_keys(WEEK_DAYS) as $key) {
        $day = $hours[$key] ?? null;
        if (!is_array($day) || !isset($day['closed'], $day['open'], $day['close'])
            || !valid_time((string) $day['open']) || !valid_time((string) $day['close'])) {
            return false;
        }
    }
    return true;
}

function load_settings(): array
{
    $defaults = read_json(DEFAULTS_FILE);
    $settings = null;
    $saved = read_json(SETTINGS_FILE);
    if (is_array($saved) && isset($saved['banner'], $saved['pricing'])) {
        $settings = $saved;
    } elseif (is_array($defaults) && isset($defaults['banner'], $defaults['pricing'])) {
        $settings = $defaults;
    } else {
        $settings = [
            'banner' => ['enabled' => false, 'template' => 'holiday', 'closedFrom' => '', 'closedTo' => ''],
            'pricing' => [],
        ];
    }
    // Opening hours were added later: fall back to the built-in defaults when missing.
    if (!valid_hours($settings['hours'] ?? null)) {
        $settings['hours'] = valid_hours($defaults['hours'] ?? null) ? $defaults['hours'] : default_hours();
    }
    // Built-in gallery photos were added to the settings later: start from the defaults.
    if (!isset($settings['galleryBase']) || !is_array($settings['galleryBase'])) {
        $settings['galleryBase'] = is_array($defaults['galleryBase'] ?? null) ? $defaults['galleryBase'] : [];
    }
    return $settings;
}

function load_config(): array
{
    return read_json(CONFIG_FILE, []);
}

/* ---------- output helpers ---------- */

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): void
{
    header('Location: ' . $to, true, 303);
    exit;
}

function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
        $host = 'localhost';
    }
    return ($https ? 'https' : 'http') . '://' . $host;
}

/* ---------- session, CSRF, flash ---------- */

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = str_starts_with(base_url(), 'https://');
    session_name('aga_panel');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/panel',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    // Idle timeout: 8 hours
    if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 8 * 3600) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function require_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        flash('error', 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.');
        redirect('/panel/');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/* ---------- users & login ---------- */

function load_users(): array
{
    return read_json(USERS_FILE, []);
}

function save_users(array $users): void
{
    write_json(USERS_FILE, array_values($users));
}

function current_user(): ?array
{
    $username = $_SESSION['user'] ?? null;
    if (!$username) {
        return null;
    }
    foreach (load_users() as $user) {
        if (hash_equals($user['username'], $username)) {
            return $user;
        }
    }
    return null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('/panel/');
    }
    return $user;
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

function login_locked_for(): int
{
    $attempts = read_json(ATTEMPTS_FILE, []);
    $entry = $attempts[client_ip()] ?? null;
    if (!$entry || $entry['count'] < MAX_LOGIN_ATTEMPTS) {
        return 0;
    }
    $remaining = $entry['last'] + LOCKOUT_SECONDS - time();
    return max(0, $remaining);
}

function record_login_attempt(bool $success): void
{
    $attempts = read_json(ATTEMPTS_FILE, []);
    $ip = client_ip();
    // Drop stale entries
    foreach ($attempts as $key => $entry) {
        if (time() - ($entry['last'] ?? 0) > LOCKOUT_SECONDS) {
            unset($attempts[$key]);
        }
    }
    if ($success) {
        unset($attempts[$ip]);
    } else {
        $attempts[$ip] = ['count' => ($attempts[$ip]['count'] ?? 0) + 1, 'last' => time()];
    }
    write_json(ATTEMPTS_FILE, $attempts);
}

function attempt_login(string $username, string $password): ?array
{
    $username = mb_strtolower(trim($username));
    foreach (load_users() as $user) {
        if (hash_equals($user['username'], $username) && password_verify($password, $user['hash'])) {
            return $user;
        }
    }
    // Spend comparable time when the user does not exist
    password_verify($password, '$2y$10$abcdefghijklmnopqrstuuJ6p1A9g8m3e2kq0nQe1Ckq7w0dJvW2e');
    return null;
}

/* ---------- validation ---------- */

function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

function polish_date(string $iso): string
{
    if (!valid_date($iso)) {
        return $iso;
    }
    $months = ['stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca', 'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'];
    $days = ['niedziela', 'poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota'];
    $d = new DateTime($iso);
    return $days[(int) $d->format('w')] . ', ' . (int) $d->format('j') . ' ' . $months[(int) $d->format('n') - 1] . ' ' . $d->format('Y');
}

function count_services(int $n): string
{
    if ($n === 1) {
        return '1 usługa';
    }
    $mod10 = $n % 10;
    $mod100 = $n % 100;
    $word = ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? 'usługi' : 'usług';
    return $n . ' ' . $word;
}


/* ---------- price history ---------- */

function price_label($price, bool $from): string
{
    $price = (float) $price;
    $amount = floor($price) == $price ? (string) (int) $price : number_format($price, 2, '.', '');
    return ($from ? 'od ' : '') . '£' . $amount;
}

function load_price_history(): array
{
    return read_json(PRICE_HISTORY_FILE, []);
}

function append_price_history(array $entries): void
{
    if (!$entries) {
        return;
    }
    $history = array_merge(load_price_history(), $entries);
    write_json(PRICE_HISTORY_FILE, array_slice($history, -2000));
}

/** History entries (newest first) for one service, following earlier names after renames. */
function price_history_for(array $history, string $category, string $name): array
{
    $names = [$name => true];
    $out = [];
    for ($i = count($history) - 1; $i >= 0; $i--) {
        $entry = $history[$i];
        if (($entry['category'] ?? '') !== $category || !isset($names[$entry['name'] ?? ''])) {
            continue;
        }
        $out[] = $entry;
        if (($entry['type'] ?? '') === 'renamed' && !empty($entry['oldName'])) {
            $names[$entry['oldName']] = true;
        }
    }
    return $out;
}

/** Polish one-line description of a history entry. */
function describe_price_change(array $entry): string
{
    switch ($entry['type'] ?? '') {
        case 'added':
            return 'Dodano usługę: ' . ($entry['new'] ?? '');
        case 'removed':
            return 'Usunięto usługę (było ' . ($entry['old'] ?? '') . ')';
        case 'renamed':
            return 'Zmiana nazwy: „' . ($entry['oldName'] ?? '') . '” → „' . ($entry['name'] ?? '') . '”';
        default:
            return ($entry['old'] ?? '') . ' → ' . ($entry['new'] ?? '');
    }
}

function polish_plural(int $n, string $one, string $few, string $many): string
{
    if ($n === 1) {
        return $one;
    }
    $mod10 = $n % 10;
    $mod100 = $n % 100;
    return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? $few : $many;
}
