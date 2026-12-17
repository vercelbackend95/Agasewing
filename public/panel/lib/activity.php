<?php
declare(strict_types=1);

// "Co nowego" feed under the greeting, the change log behind it, and Google sync status with automatic retry.

const ACTIVITY_FILE = DATA_DIR . '/activity.json';
const VISITS_FILE = DATA_DIR . '/visits.json';
const SYNC_FILE = DATA_DIR . '/google-sync.json';
const NOSTAT_COOKIE = 'aga_nostat';

/** Remembers a change made in the panel (shown to the other person on their next visit). */
function log_activity(?array $user, string $type, string $text, string $tab): void
{
    try {
        update_json(ACTIVITY_FILE, function (array &$log) use ($user, $type, $text, $tab) {
            array_unshift($log, [
                'at' => date('c'),
                'user' => $user['username'] ?? '',
                'name' => $user ? explode(' ', trim($user['name']))[0] : '',
                'type' => $type,
                'text' => $text,
                'tab' => $tab,
            ]);
            $log = array_slice($log, 0, 300);
        });
    } catch (Throwable $e) {
        // the log is a nice-to-have
    }
}

/**
 * Start of "since your last visit": the previous session's start, kept for 30 minutes of
 * inactivity so refreshing the page does not wipe the list.
 */
function visit_since(array $user): ?string
{
    $now = time();
    return update_json(VISITS_FILE, function (array &$visits) use ($user, $now) {
        $v = $visits[$user['username']] ?? [];
        $last = isset($v['last']) ? strtotime($v['last']) : null;
        if ($last !== null && $now - $last > 30 * 60) {
            $v['prev'] = $v['last'];
        }
        $v['last'] = date('c', $now);
        $visits[$user['username']] = $v;
        return $v['prev'] ?? null;
    });
}

/** Marks this browser so the owners' own visits to the website are not counted in the statistics. */
function mark_device_as_owner(): void
{
    if (($_COOKIE[NOSTAT_COOKIE] ?? '') === '1' || headers_sent()) {
        return;
    }
    setcookie(NOSTAT_COOKIE, '1', [
        'expires' => time() + 400 * 86400,
        'path' => '/',
        'secure' => str_starts_with(base_url(), 'https://'),
        'httponly' => false, // the website script reads it to skip counting
        'samesite' => 'Lax',
    ]);
}

/** Was this statistics hit made by one of the owners (or from the panel itself)? */
function is_owner_hit(): bool
{
    if (($_COOKIE[NOSTAT_COOKIE] ?? '') === '1') {
        return true;
    }
    $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if ($referer !== '' && preg_match('#^https?://[^/]+/panel(/|$|\?)#i', $referer)) {
        return true;
    }
    if (isset($_COOKIE['aga_panel'])) {
        start_session();
        return !empty($_SESSION['user']);
    }
    return false;
}

/* ---------- Google sync status ---------- */

function sync_status(): array
{
    return read_json(SYNC_FILE, []);
}

/**
 * Runs a Google update and remembers whether it worked. When it fails, the panel retries on its own
 * (see google_retry_pending) until Google accepts it.
 */
function google_sync_tracked(string $kind, callable $sync): ?string
{
    try {
        $result = $sync();
        if ($result !== null) {
            update_json(SYNC_FILE, function (array &$s) use ($kind) {
                $s[$kind] = ['ok' => true, 'at' => date('c'), 'tries' => 0];
            });
        }
        return $result;
    } catch (Throwable $e) {
        update_json(SYNC_FILE, function (array &$s) use ($kind, $e) {
            $tries = (int) ($s[$kind]['tries'] ?? 0) + 1;
            $s[$kind] = ['ok' => false, 'at' => date('c'), 'error' => $e->getMessage(), 'tries' => $tries];
        });
        throw $e;
    }
}

/** Quietly retries Google updates that failed earlier (at most every 15 minutes). */
function google_retry_pending(array $settings): void
{
    $google = google_state();
    if (empty($google['refresh_token']) || empty($google['location'])) {
        return;
    }
    $jobs = [
        'banner' => fn () => google_sync_closure($settings['banner']),
        'hours' => fn () => google_sync_hours($settings['hours']),
    ];
    foreach (sync_status() as $kind => $s) {
        if (!isset($jobs[$kind]) || !empty($s['ok']) || strtotime($s['at'] ?? 'now') > time() - 15 * 60) {
            continue;
        }
        try {
            google_sync_tracked($kind, $jobs[$kind]);
            log_activity(null, 'google', $kind === 'banner'
                ? 'Google przyjął zmianę baneru (ponowna próba się udała)'
                : 'Google przyjął nowe godziny otwarcia (ponowna próba się udała)', 'google');
        } catch (Throwable $e) {
            // stays pending; shown on the tab
        }
    }
}

/** Friendly Polish explanation of a Google API error. */
function google_error_hint(string $error): string
{
    if (preg_match('/has not been used|is disabled|SERVICE_DISABLED|accessNotConfigured/i', $error)) {
        return 'W Google Cloud trzeba włączyć „My Business Business Information API”.';
    }
    if (preg_match('/\b429\b|quota|RESOURCE_EXHAUSTED/i', $error)) {
        return 'Google jeszcze nie zatwierdził dostępu do API, albo chwilowo blokuje zbyt wiele zapytań.';
    }
    if (preg_match('/invalid_grant|\b401\b|UNAUTHENTICATED/i', $error)) {
        return 'Połączenie z Google wygasło — połącz panel ponownie w zakładce Google.';
    }
    return mb_strimwidth($error, 0, 160, '…');
}

/* ---------- feed ---------- */

function polish_when(int $ts): string
{
    $days = (int) floor((strtotime('today') - strtotime(date('Y-m-d', $ts))) / 86400);
    $time = date('H:i', $ts);
    if ($days <= 0) {
        return 'dziś ' . $time;
    }
    if ($days === 1) {
        return 'wczoraj ' . $time;
    }
    $months = ['sty', 'lut', 'mar', 'kwi', 'maj', 'cze', 'lip', 'sie', 'wrz', 'paź', 'lis', 'gru'];
    $date = (int) date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1];
    return $days < 7 ? $date . ', ' . $time : $date;
}

/**
 * Everything that happened since $since that this person did not do themselves.
 * Each item: at (timestamp), icon, text, tab, kind.
 */
function activity_feed(array $user, ?string $since, array $settings, array $messages, array $reviews): array
{
    $from = $since ? strtotime($since) : strtotime('-7 days');
    $items = [];

    foreach ($messages as $m) {
        $at = strtotime($m['at'] ?? '');
        if ($at && $at > $from) {
            $first = mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) ($m['message'] ?? ''))), 0, 60, '…');
            $items[] = ['at' => $at, 'icon' => '✉️', 'kind' => 'message', 'tab' => 'wiadomosci',
                'text' => 'Wiadomość od ' . ($m['name'] ?? 'klienta') . ($first !== '' ? ': „' . $first . '”' : '')];
        }
    }

    foreach ($reviews['reviews'] ?? [] as $r) {
        $at = strtotime($r['at'] ?? '');
        if ($at && $at > $from) {
            $stars = (int) ($r['stars'] ?? 0);
            $items[] = ['at' => $at, 'icon' => '⭐', 'kind' => 'review', 'tab' => 'opinie',
                'text' => 'Nowa opinia ' . str_repeat('★', $stars) . ' od ' . ($r['author'] ?? 'klienta')];
        }
    }

    foreach (read_json(ACTIVITY_FILE, []) as $a) {
        $at = strtotime($a['at'] ?? '');
        if (!$at || $at <= $from) {
            break; // newest first
        }
        if (($a['user'] ?? '') !== '' && $a['user'] === $user['username']) {
            continue; // you know what you did
        }
        $who = ($a['name'] ?? '') !== '' ? $a['name'] . ' · ' : '';
        $icons = ['banner' => '📢', 'hours' => '🕘', 'pricing' => '💷', 'gallery' => '🖼️', 'review' => '💬', 'facebook' => '👍', 'google' => '📍', 'messages' => '✉️'];
        $items[] = ['at' => $at, 'icon' => $icons[$a['type']] ?? '•', 'kind' => 'change', 'tab' => $a['tab'] ?? '',
            'text' => $who . $a['text']];
    }

    // The banner disappears on its own after the reopening day
    $banner = $settings['banner'] ?? [];
    if (!empty($banner['enabled']) && !empty($banner['closedTo'])) {
        $gone = strtotime($banner['closedTo'] . ' +1 day');
        if ($gone > $from && $gone <= time()) {
            $items[] = ['at' => $gone, 'icon' => '📢', 'kind' => 'change', 'tab' => 'baner',
                'text' => 'Baner sam zniknął ze strony — sklep znów otwarty'];
        }
    }

    // A Google update still waiting is worth knowing about
    foreach (sync_status() as $kind => $s) {
        if (empty($s['ok']) && in_array($kind, ['banner', 'hours'], true)) {
            $items[] = ['at' => strtotime($s['at'] ?? 'now'), 'icon' => '⚠️', 'kind' => 'warning', 'tab' => $kind === 'banner' ? 'baner' : 'godziny',
                'text' => ($kind === 'banner' ? 'Baner czeka' : 'Godziny czekają') . ' na wysłanie do Google — panel ponawia próbę sam'];
        }
    }

    usort($items, fn ($a, $b) => $b['at'] <=> $a['at']);
    return $items;
}

/** One short line summarising the feed, e.g. "2 wiadomości · 1 opinia · 3 zmiany". */
function activity_summary(array $items): string
{
    $count = ['message' => 0, 'review' => 0, 'change' => 0, 'warning' => 0];
    foreach ($items as $i) {
        $count[$i['kind']]++;
    }
    $parts = [];
    if ($count['message']) {
        $parts[] = $count['message'] . ' ' . polish_plural($count['message'], 'wiadomość', 'wiadomości', 'wiadomości');
    }
    if ($count['review']) {
        $parts[] = $count['review'] . ' ' . polish_plural($count['review'], 'opinia', 'opinie', 'opinii');
    }
    if ($count['change']) {
        $parts[] = $count['change'] . ' ' . polish_plural($count['change'], 'zmiana', 'zmiany', 'zmian');
    }
    if ($count['warning']) {
        $parts[] = '⚠️ Google';
    }
    return 'Nowe: ' . implode(' · ', $parts);
}
