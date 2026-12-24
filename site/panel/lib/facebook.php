<?php
declare(strict_types=1);

/*
 * Facebook Page integration: connect a Page (OAuth) and publish the closure banner as a post.
 * Uses the app owner's own Page, so the app can stay in development mode (no App Review).
 * Requires lib/google.php for http_request().
 */

const FB_GRAPH_VERSION = 'v26.0';
defined('FB_GRAPH_URL') || define('FB_GRAPH_URL', 'https://graph.facebook.com/' . FB_GRAPH_VERSION . '/');
const FB_SCOPES = 'pages_show_list,pages_manage_posts,pages_read_engagement';
const SITE_URL = 'https://sewingataga.co.uk/';

function facebook_redirect_uri(): string
{
    return base_url() . '/panel/facebook-callback.php';
}

function facebook_app(): ?array
{
    $config = load_config();
    $id = trim((string) ($config['facebook_app_id'] ?? ''));
    $secret = trim((string) ($config['facebook_app_secret'] ?? ''));
    return ($id !== '' && $secret !== '') ? ['id' => $id, 'secret' => $secret] : null;
}

function facebook_state(): array
{
    return read_json(FACEBOOK_FILE, []);
}

function facebook_save_state(array $state): void
{
    write_json(FACEBOOK_FILE, $state);
}

function facebook_is_ready(): bool
{
    $state = facebook_state();
    return facebook_app() !== null && !empty($state['page_id']) && !empty($state['page_token']);
}

function facebook_auth_url(string $state): string
{
    $app = facebook_app();
    return 'https://www.facebook.com/' . FB_GRAPH_VERSION . '/dialog/oauth?' . http_build_query([
        'client_id' => $app['id'],
        'redirect_uri' => facebook_redirect_uri(),
        'state' => $state,
        'scope' => FB_SCOPES,
        'response_type' => 'code',
    ]);
}

function facebook_error_message(array $response): string
{
    $error = $response['body']['error'] ?? [];
    $message = is_array($error) ? ($error['error_user_msg'] ?? $error['message'] ?? '') : (string) $error;
    if ($message === '') {
        $message = substr($response['raw'], 0, 200);
    }
    if (is_array($error) && (int) ($error['code'] ?? 0) === 190) {
        $message .= ' (Połączenie z Facebookiem wygasło — kliknij „Połącz z Facebookiem” jeszcze raz.)';
    }
    return 'Facebook odpowiedział błędem ' . $response['status'] . ': ' . $message;
}

function facebook_api(string $method, string $path, array $params = []): array
{
    $url = FB_GRAPH_URL . ltrim($path, '/');
    $body = null;
    $headers = ['Accept: application/json'];
    if ($method === 'GET') {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
    } else {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $body = http_build_query($params);
    }
    $response = http_request($method, $url, $headers, $body);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException(facebook_error_message($response));
    }
    return $response['body'];
}

/** Code → long-lived user token → list of Pages the user manages (with never-expiring Page tokens). */
function facebook_pages_from_code(string $code): array
{
    $app = facebook_app();
    $short = facebook_api('GET', 'oauth/access_token', [
        'client_id' => $app['id'],
        'client_secret' => $app['secret'],
        'redirect_uri' => facebook_redirect_uri(),
        'code' => $code,
    ]);
    $long = facebook_api('GET', 'oauth/access_token', [
        'grant_type' => 'fb_exchange_token',
        'client_id' => $app['id'],
        'client_secret' => $app['secret'],
        'fb_exchange_token' => $short['access_token'] ?? '',
    ]);
    $userToken = $long['access_token'] ?? ($short['access_token'] ?? '');
    $me = facebook_api('GET', 'me', ['fields' => 'name', 'access_token' => $userToken]);
    $accounts = facebook_api('GET', 'me/accounts', [
        'fields' => 'id,name,access_token,tasks',
        'limit' => 100,
        'access_token' => $userToken,
    ]);
    $pages = [];
    foreach ($accounts['data'] ?? [] as $page) {
        $tasks = $page['tasks'] ?? [];
        if (empty($page['access_token']) || ($tasks && !array_intersect(['CREATE_CONTENT', 'MANAGE'], $tasks))) {
            continue;
        }
        $pages[] = ['id' => (string) $page['id'], 'name' => (string) ($page['name'] ?? $page['id']), 'token' => (string) $page['access_token']];
    }
    return ['user' => (string) ($me['name'] ?? ''), 'pages' => $pages];
}

/* ---------- post templates ---------- */

function english_date(string $iso): string
{
    return date('l j F', strtotime($iso . ' 12:00:00'));
}

/** First day after the closure on which the shop is open (falls back to the day after). */
function reopening_date(array $banner, array $hours): string
{
    $day = $banner['closedTo'];
    for ($i = 1; $i <= 7; $i++) {
        $candidate = date('Y-m-d', strtotime($day . ' 12:00:00 +' . $i . ' day'));
        $key = strtolower(date('l', strtotime($candidate . ' 12:00:00')));
        if (empty($hours[$key]['closed'])) {
            return $candidate;
        }
    }
    return date('Y-m-d', strtotime($day . ' 12:00:00 +1 day'));
}

function facebook_post_text(array $banner, array $hours): string
{
    $from = english_date($banner['closedFrom']);
    $to = english_date($banner['closedTo']);
    $back = english_date(reopening_date($banner, $hours));
    $address = "📍 Sewing at Aga's, 4 Victoria Rd, Poole BH12 3BB";

    if (($banner['template'] ?? '') === 'christmas') {
        return "⭐🎄 Merry Christmas & a Happy New Year! 🎄⭐\n\n"
            . "Thank you so much for trusting us with your clothes this year — it means the world to us.\n\n"
            . "Our shop will be closed for the festive break from {$from} to {$to}. "
            . "We'll be back with needle and thread on {$back}.\n\n"
            . "Wishing you and your loved ones a warm, peaceful Christmas and a wonderful New Year! ✨\n\n"
            . $address;
    }

    return "📢 Holiday closure\n\n"
        . "Sewing at Aga's will be closed from {$from} to {$to}. "
        . "We'll be back on {$back} — see you then!\n\n"
        . "Thank you for your patience. 🧵\n\n"
        . $address;
}

/** Publishes a text post (with a link card to the website) on the connected Page. Returns the post URL. */
function facebook_publish(string $message): string
{
    $state = facebook_state();
    if (!facebook_is_ready()) {
        throw new RuntimeException('Panel nie jest połączony z Facebookiem.');
    }
    $result = facebook_api('POST', $state['page_id'] . '/feed', [
        'message' => $message,
        'link' => SITE_URL,
        'access_token' => $state['page_token'],
    ]);
    $postId = (string) ($result['id'] ?? '');
    if ($postId === '') {
        throw new RuntimeException('Facebook nie zwrócił identyfikatora posta.');
    }
    $url = '';
    try {
        $info = facebook_api('GET', $postId, ['fields' => 'permalink_url', 'access_token' => $state['page_token']]);
        $url = (string) ($info['permalink_url'] ?? '');
    } catch (Throwable $e) {
        // fall back to a constructed link below
    }
    if ($url === '') {
        [$pageId, $id] = array_pad(explode('_', $postId, 2), 2, '');
        $url = 'https://www.facebook.com/' . $pageId . '/posts/' . $id;
    }
    $state['last_post'] = ['id' => $postId, 'url' => $url, 'at' => date('c')];
    facebook_save_state($state);
    return $url;
}
