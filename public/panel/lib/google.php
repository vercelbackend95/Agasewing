<?php
declare(strict_types=1);

/*
 * Google Business Profile integration.
 * OAuth 2.0 (web server flow) + Business Information API v1 (special hours).
 */

const GOOGLE_SCOPES = 'openid email https://www.googleapis.com/auth/business.manage';
const GBP_ACCOUNTS_URL = 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts';
const GBP_INFO_URL = 'https://mybusinessbusinessinformation.googleapis.com/v1/';

function google_redirect_uri(): string
{
    return base_url() . '/panel/google-callback.php';
}

function google_client(): ?array
{
    $config = load_config();
    $id = trim((string) ($config['google_client_id'] ?? ''));
    $secret = trim((string) ($config['google_client_secret'] ?? ''));
    return ($id !== '' && $secret !== '') ? ['id' => $id, 'secret' => $secret] : null;
}

function google_state(): array
{
    return read_json(GOOGLE_FILE, []);
}

function google_save_state(array $state): void
{
    write_json(GOOGLE_FILE, $state);
}

function google_is_connected(): bool
{
    return !empty(google_state()['refresh_token']);
}

/** Connected and a location is chosen: changes can be sent. */
function google_is_ready(): bool
{
    $state = google_state();
    return google_client() !== null && !empty($state['refresh_token']) && !empty($state['location']);
}

function google_auth_url(string $state): string
{
    $client = google_client();
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => $client['id'],
        'redirect_uri' => google_redirect_uri(),
        'response_type' => 'code',
        'scope' => GOOGLE_SCOPES,
        'access_type' => 'offline',
        'prompt' => 'consent',
        'include_granted_scopes' => 'true',
        'state' => $state,
    ]);
}

/** @return array{status:int, body:array, raw:string} */
function http_request(string $method, string $url, array $headers = [], ?string $body = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        throw new RuntimeException('Brak połączenia z Google: ' . $error);
    }
    $decoded = json_decode($raw, true);
    return ['status' => $status, 'body' => is_array($decoded) ? $decoded : [], 'raw' => $raw];
}

function google_error_message(array $response): string
{
    $message = $response['body']['error']['message']
        ?? $response['body']['error_description']
        ?? (is_string($response['body']['error'] ?? null) ? $response['body']['error'] : '')
        ?: substr($response['raw'], 0, 200);
    if ($response['status'] === 429 || str_contains((string) $message, 'Quota')) {
        $message .= ' (Google nie przyznał jeszcze dostępu do API Business Profile dla tego projektu.)';
    }
    return 'Google odpowiedział błędem ' . $response['status'] . ': ' . $message;
}

function google_exchange_code(string $code): array
{
    $client = google_client();
    $response = http_request('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'code' => $code,
        'client_id' => $client['id'],
        'client_secret' => $client['secret'],
        'redirect_uri' => google_redirect_uri(),
        'grant_type' => 'authorization_code',
    ]));
    if ($response['status'] !== 200) {
        throw new RuntimeException(google_error_message($response));
    }
    return $response['body'];
}

function google_access_token(): string
{
    $state = google_state();
    if (!empty($state['access_token']) && ($state['access_expires'] ?? 0) > time() + 60) {
        return $state['access_token'];
    }
    $client = google_client();
    if (!$client || empty($state['refresh_token'])) {
        throw new RuntimeException('Panel nie jest połączony z Google.');
    }
    $response = http_request('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'client_id' => $client['id'],
        'client_secret' => $client['secret'],
        'refresh_token' => $state['refresh_token'],
        'grant_type' => 'refresh_token',
    ]));
    if ($response['status'] !== 200) {
        if (($response['body']['error'] ?? '') === 'invalid_grant') {
            unset($state['refresh_token'], $state['access_token']);
            google_save_state($state);
            throw new RuntimeException('Połączenie z Google wygasło. Kliknij „Połącz z Google” jeszcze raz.');
        }
        throw new RuntimeException(google_error_message($response));
    }
    $state['access_token'] = $response['body']['access_token'];
    $state['access_expires'] = time() + (int) ($response['body']['expires_in'] ?? 3600);
    google_save_state($state);
    return $state['access_token'];
}

function google_api(string $method, string $url, ?array $payload = null): array
{
    $headers = ['Authorization: Bearer ' . google_access_token(), 'Accept: application/json'];
    $body = null;
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
    }
    $response = http_request($method, $url, $headers, $body);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException(google_error_message($response));
    }
    return $response['body'];
}

/** Lists every location the connected Google account can manage. */
function google_list_locations(): array
{
    $locations = [];
    $accounts = google_api('GET', GBP_ACCOUNTS_URL)['accounts'] ?? [];
    foreach ($accounts as $account) {
        $pageToken = '';
        do {
            $url = GBP_INFO_URL . $account['name'] . '/locations?' . http_build_query(array_filter([
                'readMask' => 'name,title,storefrontAddress',
                'pageSize' => 100,
                'pageToken' => $pageToken,
            ]));
            $page = google_api('GET', $url);
            foreach ($page['locations'] ?? [] as $location) {
                $address = $location['storefrontAddress'] ?? [];
                $locations[] = [
                    'name' => $location['name'],
                    'title' => $location['title'] ?? $location['name'],
                    'address' => trim(implode(', ', array_filter([
                        implode(' ', $address['addressLines'] ?? []),
                        $address['locality'] ?? '',
                        $address['postalCode'] ?? '',
                    ]))),
                ];
            }
            $pageToken = $page['nextPageToken'] ?? '';
        } while ($pageToken !== '');
    }
    return $locations;
}

function gbp_date(string $iso): array
{
    [$y, $m, $d] = array_map('intval', explode('-', $iso));
    return ['year' => $y, 'month' => $m, 'day' => $d];
}

function gbp_period_key(array $period): string
{
    $s = $period['startDate'] ?? [];
    $e = $period['endDate'] ?? $s;
    return sprintf('%04d-%02d-%02d/%04d-%02d-%02d', $s['year'] ?? 0, $s['month'] ?? 0, $s['day'] ?? 0, $e['year'] ?? 0, $e['month'] ?? 0, $e['day'] ?? 0);
}

/** [start, end] of a special-hours period as YYYY-MM-DD strings. */
function gbp_period_range(array $period): array
{
    $s = $period['startDate'] ?? [];
    $e = $period['endDate'] ?? $s;
    $fmt = fn ($d) => sprintf('%04d-%02d-%02d', $d['year'] ?? 0, $d['month'] ?? 0, $d['day'] ?? 0);
    return [$fmt($s), $fmt($e)];
}

/** Every date from $from to $to, inclusive. */
function iso_days(string $from, string $to): array
{
    $days = [];
    for ($d = $from; $d <= $to && count($days) < 800; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $days[] = $d;
    }
    return $days;
}

/**
 * Works out the special hours Google should have.
 *
 * - closed days somebody entered directly on Google are never changed or removed
 * - the panel adds only the days that are still missing, and remembers which ones are its own
 * - special opening hours inside the closure are replaced, because the shop is closed then
 * - periods that are over are dropped
 *
 * @param string[] $ours keys of the periods the panel added last time
 * @return array{periods:array, ours:string[], changed:bool}
 */
function gbp_plan_closure(array $current, array $ours, array $banner, string $today): array
{
    $active = !empty($banner['enabled']) && !empty($banner['closedFrom']) && !empty($banner['closedTo']) && $banner['closedTo'] >= $today;
    $from = $active ? max($banner['closedFrom'], $today) : '';
    $to = $active ? $banner['closedTo'] : '';

    $kept = [];
    $covered = [];
    foreach ($current as $period) {
        [$start, $end] = gbp_period_range($period);
        if (in_array(gbp_period_key($period), $ours, true) || $end < $today) {
            continue;
        }
        if ($active && empty($period['closed']) && $start >= $from && $start <= $to) {
            continue;
        }
        $kept[] = $period;
        if ($active && !empty($period['closed'])) {
            foreach (iso_days(max($start, $from), min($end, $to)) as $d) {
                $covered[$d] = true;
            }
        }
    }

    // the missing days, joined into as few periods as possible
    $segments = [];
    foreach ($active ? iso_days($from, $to) : [] as $d) {
        if (isset($covered[$d])) {
            continue;
        }
        $last = count($segments) - 1;
        if ($last >= 0 && date('Y-m-d', strtotime($segments[$last][1] . ' +1 day')) === $d) {
            $segments[$last][1] = $d;
        } else {
            $segments[] = [$d, $d];
        }
    }
    $added = array_map(fn ($s) => ['startDate' => gbp_date($s[0]), 'endDate' => gbp_date($s[1]), 'closed' => true], $segments);
    $periods = array_merge($kept, $added);

    $keys = function (array $list): array {
        $k = array_map(fn ($p) => gbp_period_key($p) . (empty($p['closed']) ? 'o' : 'c'), $list);
        sort($k);
        return $k;
    };
    $upcoming = array_values(array_filter($current, fn ($p) => gbp_period_range($p)[1] >= $today));
    return [
        'periods' => $periods,
        'ours' => array_map('gbp_period_key', $added),
        'changed' => $keys($upcoming) !== $keys($periods),
    ];
}

/**
 * Mirrors the closure banner on Google Business Profile as "special hours" (closed days).
 *
 * @return string|null human-readable result, or null when Google is not set up
 */
function google_sync_closure(array $banner): ?string
{
    $state = google_state();
    if (empty($state['refresh_token']) || empty($state['location'])) {
        return null;
    }
    $url = GBP_INFO_URL . $state['location'];
    $today = date('Y-m-d');
    $current = google_api('GET', $url . '?readMask=specialHours')['specialHours']['specialHourPeriods'] ?? [];
    $plan = gbp_plan_closure($current, array_filter((array) ($state['synced_period'] ?? [])), $banner, $today);

    if ($plan['changed']) {
        google_api('PATCH', $url . '?updateMask=specialHours', ['specialHours' => ['specialHourPeriods' => $plan['periods']]]);
    }

    $state = google_state(); // the calls above may have refreshed the access token
    $state['synced_period'] = $plan['ours'];
    $state['last_sync'] = date('c');
    google_save_state($state);

    if (!empty($banner['enabled']) && $banner['closedTo'] >= $today) {
        $range = polish_date($banner['closedFrom']) . ' – ' . polish_date($banner['closedTo']);
        return $plan['changed']
            ? 'Google: dni zamknięcia ustawione w wizytówce (' . $range . ').'
            : 'Google: wizytówka ma już te dni zamknięcia (' . $range . ').';
    }
    return $plan['changed'] ? 'Google: dni zamknięcia usunięte z wizytówki.' : 'Google: nic do zmiany.';
}

function gbp_time(string $hhmm): array
{
    [$h, $m] = array_map('intval', explode(':', $hhmm));
    $time = ['hours' => $h];
    if ($m) {
        $time['minutes'] = $m;
    }
    return $time;
}

/**
 * Sends the weekly opening hours to Google Business Profile ("regular hours").
 *
 * @return string|null human-readable result, or null when Google is not set up
 */
function google_sync_hours(array $hours): ?string
{
    $state = google_state();
    if (empty($state['refresh_token']) || empty($state['location'])) {
        return null;
    }
    $periods = [];
    foreach (array_keys(WEEK_DAYS) as $key) {
        $day = $hours[$key] ?? null;
        if (!$day || !empty($day['closed'])) {
            continue;
        }
        $periods[] = [
            'openDay' => strtoupper($key),
            'openTime' => gbp_time($day['open']),
            'closeDay' => strtoupper($key),
            'closeTime' => gbp_time($day['close']),
        ];
    }

    google_api(
        'PATCH',
        GBP_INFO_URL . $state['location'] . '?updateMask=regularHours',
        ['regularHours' => ['periods' => $periods]]
    );

    $state = google_state(); // the call above may have refreshed the access token
    $state['last_sync'] = date('c');
    $state['hours_synced'] = date('c');
    google_save_state($state);

    return 'Google: godziny otwarcia zaktualizowane w wizytówce.';
}
