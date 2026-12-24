<?php
declare(strict_types=1);

/*
 * Messages from the contact form, visit statistics, gallery uploads and Google reviews.
 */

/* ---------- shared: locked read-modify-write of a JSON file ---------- */

function update_json(string $file, callable $change, $fallback = [])
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0750, true);
    }
    $lock = fopen($file . '.lock', 'c');
    if ($lock) {
        flock($lock, LOCK_EX);
    }
    try {
        $data = read_json($file, $fallback);
        $result = $change($data);
        write_json($file, $data);
        return $result;
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/** Simple per-IP limit (hashed IP, nothing personal kept). Returns false when over the limit. */
function rate_limit_ok(string $bucket, int $max, int $seconds): bool
{
    $key = $bucket . ':' . substr(hash('sha256', client_ip() . '|' . $bucket), 0, 16);
    return update_json(RATE_FILE, function (array &$data) use ($key, $max, $seconds) {
        $now = time();
        foreach ($data as $k => $times) {
            $data[$k] = array_values(array_filter((array) $times, fn ($t) => $now - (int) $t < 3600));
            if (!$data[$k]) {
                unset($data[$k]);
            }
        }
        $recent = array_filter($data[$key] ?? [], fn ($t) => $now - (int) $t < $seconds);
        if (count($recent) >= $max) {
            return false;
        }
        $data[$key][] = $now;
        return true;
    });
}

/* ---------- messages ---------- */

function load_messages(): array
{
    return read_json(MESSAGES_FILE, []);
}

function store_message(string $name, string $email, string $message): void
{
    update_json(MESSAGES_FILE, function (array &$messages) use ($name, $email, $message) {
        array_unshift($messages, [
            'id' => bin2hex(random_bytes(8)),
            'at' => date('c'),
            'name' => $name,
            'email' => $email,
            'message' => $message,
            'status' => 'new',
        ]);
        // keep the last 12 months, max 2000 messages
        $cutoff = date('c', strtotime('-12 months'));
        $messages = array_slice(array_values(array_filter($messages, fn ($m) => ($m['at'] ?? '') >= $cutoff)), 0, 2000);
    });
}

function update_message(string $id, ?string $status, bool $delete = false): bool
{
    return update_json(MESSAGES_FILE, function (array &$messages) use ($id, $status, $delete) {
        foreach ($messages as $i => $m) {
            if (($m['id'] ?? '') === $id) {
                if ($delete) {
                    array_splice($messages, $i, 1);
                } else {
                    $messages[$i]['status'] = $status;
                    $messages[$i]['statusAt'] = date('c');
                }
                return true;
            }
        }
        return false;
    });
}

/* ---------- statistics ---------- */

const STAT_EVENTS = ['view', 'call', 'email', 'whatsapp', 'directions', 'form'];

function is_bot(string $ua): bool
{
    return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|monitor|curl|wget|python|java\//i', $ua);
}

function record_event(string $event): void
{
    if (!in_array($event, STAT_EVENTS, true)) {
        return;
    }
    $today = date('Y-m-d');
    // a daily-salted hash only counts unique visitors for today; it is thrown away tomorrow
    $visitor = substr(hash('sha256', client_ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . $today . '|' . stats_salt()), 0, 16);
    update_json(STATS_FILE, function (array &$stats) use ($event, $today, $visitor) {
        $stats['days'] = $stats['days'] ?? [];
        $day = $stats['days'][$today] ?? [];
        $day[$event] = ($day[$event] ?? 0) + 1;
        if ($event === 'view') {
            if (($stats['visitorsDay'] ?? '') !== $today) {
                $stats['visitorsDay'] = $today;
                $stats['visitors'] = [];
            }
            if (!in_array($visitor, $stats['visitors'], true)) {
                $stats['visitors'][] = $visitor;
                $day['visitors'] = ($day['visitors'] ?? 0) + 1;
            }
        }
        $stats['days'][$today] = $day;
        ksort($stats['days']);
        $stats['days'] = array_slice($stats['days'], -400, null, true);
    });
}

function stats_salt(): string
{
    $config = load_config();
    if (empty($config['stats_salt'])) {
        $config['stats_salt'] = bin2hex(random_bytes(16));
        write_json(CONFIG_FILE, $config);
    }
    return $config['stats_salt'];
}

/** Totals for the last $days days and the period before it. */
function stats_summary(int $days): array
{
    $all = read_json(STATS_FILE, [])['days'] ?? [];
    $sum = function (int $fromAgo, int $toAgo) use ($all) {
        $totals = array_fill_keys(array_merge(['visitors'], STAT_EVENTS), 0);
        for ($i = $fromAgo; $i < $toAgo; $i++) {
            $day = $all[date('Y-m-d', strtotime("-$i days"))] ?? [];
            foreach ($totals as $k => $_) {
                $totals[$k] += (int) ($day[$k] ?? 0);
            }
        }
        return $totals;
    };
    $series = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $series[] = ['date' => $date, 'visitors' => (int) ($all[$date]['visitors'] ?? 0), 'view' => (int) ($all[$date]['view'] ?? 0)];
    }
    return ['current' => $sum(0, $days), 'previous' => $sum($days, $days * 2), 'series' => $series, 'since' => array_key_first($all)];
}

/* ---------- gallery ---------- */

function gallery_items(array $settings): array
{
    return array_values(array_filter($settings['gallery'] ?? [], 'is_array'));
}

/**
 * Saves one uploaded photo (already shrunk in the browser when possible) as a web-friendly file.
 * @return array{src:string,w:int,h:int}
 */
function save_gallery_upload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $code = $file['error'] ?? 0;
        throw new RuntimeException($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE
            ? 'Zdjęcie jest za duże.'
            : 'Nie udało się wysłać zdjęcia (kod ' . $code . ').');
    }
    $tmp = $file['tmp_name'];
    $info = @getimagesize($tmp);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        throw new RuntimeException('To nie jest zdjęcie JPG, PNG ani WebP.');
    }
    if (!is_dir(GALLERY_DIR) && !mkdir(GALLERY_DIR, 0755, true)) {
        throw new RuntimeException('Nie można utworzyć katalogu na zdjęcia.');
    }
    [$w, $h] = $info;
    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $max = 1800;

    $canResize = function_exists('imagecreatetruecolor') && (
        ($info[2] === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) ||
        ($info[2] === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) ||
        ($info[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp'))
    );

    if ($canResize) {
        $src = match ($info[2]) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG => imagecreatefrompng($tmp),
            IMAGETYPE_WEBP => imagecreatefromwebp($tmp),
        };
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($tmp);
            $rotate = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
            if ($rotate) {
                $src = imagerotate($src, $rotate, 0);
                [$w, $h] = [imagesx($src), imagesy($src)];
            }
        }
        $scale = min(1, $max / max($w, $h));
        $nw = (int) round($w * $scale);
        $nh = (int) round($h * $scale);
        $dst = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        if (function_exists('imagewebp')) {
            $name = $id . '.webp';
            imagewebp($dst, GALLERY_DIR . '/' . $name, 82);
        } else {
            $name = $id . '.jpg';
            imagejpeg($dst, GALLERY_DIR . '/' . $name, 85);
        }
        imagedestroy($src);
        imagedestroy($dst);
        [$w, $h] = [$nw, $nh];
    } else {
        if (filesize($tmp) > 6 * 1024 * 1024) {
            throw new RuntimeException('Zdjęcie jest za duże (max 6 MB).');
        }
        $name = $id . '.' . $types[$info[2]];
        if (!move_uploaded_file($tmp, GALLERY_DIR . '/' . $name)) {
            throw new RuntimeException('Nie udało się zapisać zdjęcia na serwerze.');
        }
    }
    @chmod(GALLERY_DIR . '/' . $name, 0644);
    return ['src' => GALLERY_URL . $name, 'w' => $w, 'h' => $h];
}

function delete_gallery_file(string $src): void
{
    if (str_starts_with($src, GALLERY_URL)) {
        $name = basename($src);
        if (preg_match('/^[\w.-]+$/', $name)) {
            @unlink(GALLERY_DIR . '/' . $name);
        }
    }
}

/* ---------- Google reviews (Business Profile API v4) ---------- */

const GBP_V4_URL = 'https://mybusiness.googleapis.com/v4/';

function google_account_for_location(): string
{
    $state = google_state();
    if (!empty($state['account'])) {
        return $state['account'];
    }
    $accounts = google_api('GET', GBP_ACCOUNTS_URL)['accounts'] ?? [];
    foreach ($accounts as $account) {
        $page = google_api('GET', GBP_INFO_URL . $account['name'] . '/locations?readMask=name&pageSize=100');
        foreach ($page['locations'] ?? [] as $location) {
            if ($location['name'] === ($state['location'] ?? '')) {
                $state['account'] = $account['name'];
                google_save_state($state);
                return $account['name'];
            }
        }
    }
    throw new RuntimeException('Nie znaleziono konta Google dla tej wizytówki.');
}

function reviews_cache(): array
{
    return read_json(REVIEWS_FILE, []);
}

/** Downloads all reviews (newest first) into the cache. */
function refresh_reviews(): array
{
    $state = google_state();
    if (empty($state['refresh_token']) || empty($state['location'])) {
        throw new RuntimeException('Najpierw połącz panel z Google (zakładka Google).');
    }
    $base = GBP_V4_URL . google_account_for_location() . '/' . $state['location'] . '/reviews';
    $reviews = [];
    $average = null;
    $total = null;
    $token = '';
    $stars = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];
    do {
        $page = google_api('GET', $base . '?' . http_build_query(array_filter(['pageSize' => 50, 'pageToken' => $token, 'orderBy' => 'updateTime desc'])));
        $average = $page['averageRating'] ?? $average;
        $total = $page['totalReviewCount'] ?? $total;
        foreach ($page['reviews'] ?? [] as $r) {
            $reviews[] = [
                'id' => $r['reviewId'] ?? $r['name'],
                'name' => $r['name'] ?? '',
                'author' => $r['reviewer']['displayName'] ?? 'Klient Google',
                'photo' => $r['reviewer']['profilePhotoUrl'] ?? '',
                'stars' => $stars[$r['starRating'] ?? ''] ?? 0,
                'comment' => $r['comment'] ?? '',
                'at' => $r['createTime'] ?? '',
                'reply' => $r['reviewReply']['comment'] ?? '',
            ];
        }
        $token = $page['nextPageToken'] ?? '';
    } while ($token !== '' && count($reviews) < 500);

    return update_json(REVIEWS_FILE, function (array &$cache) use ($reviews, $average, $total) {
        $firstSync = !isset($cache['seen']);
        $cache['fetchedAt'] = date('c');
        $cache['average'] = $average;
        $cache['total'] = $total;
        $cache['reviews'] = $reviews;
        $cache['error'] = null;
        if ($firstSync) {
            // reviews that existed before the panel started watching are not "new"
            $cache['seen'] = array_column($reviews, 'id');
        }
        return $cache;
    });
}

function reply_to_review(string $reviewName, string $comment): void
{
    google_api('PUT', GBP_V4_URL . $reviewName . '/reply', ['comment' => $comment]);
}

function unseen_reviews(array $cache): array
{
    $seen = array_flip($cache['seen'] ?? []);
    return array_values(array_filter($cache['reviews'] ?? [], fn ($r) => !isset($seen[$r['id']])));
}

/** Every day of the last $days days (oldest first) with all counters, for the chart. */
function stats_series(int $days): array
{
    $all = read_json(STATS_FILE, [])['days'] ?? [];
    $keys = array_merge(['visitors'], STAT_EVENTS);
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $row = ['d' => $date];
        foreach ($keys as $k) {
            $row[$k] = (int) ($all[$date][$k] ?? 0);
        }
        $out[] = $row;
    }
    return $out;
}
