<?php
declare(strict_types=1);

/*
 * Brings the website up to date with GitHub. No passwords involved: the server itself downloads the
 * finished build that GitHub Actions put on the "deploy" branch of the public repository.
 *
 * GitHub Actions calls this address after every push to main. Anyone may call it, because the request
 * carries no instructions: what gets installed depends only on what is on that branch.
 *
 * It only adds and replaces files. It never deletes site files and never touches update_protected().
 */

require __DIR__ . '/lib/bootstrap.php';

const UPDATE_REPO = 'vercelbackend95/Agasewing';
const UPDATE_BRANCH = 'deploy';
const UPDATE_FILE = DATA_DIR . '/deploy.json';

function update_protected(string $path): bool
{
    return str_starts_with($path, 'panel/data/')   // logins, settings, messages, Google connection
        || $path === 'panel/setup-key.php'
        || str_starts_with($path, 'uploads/')      // photos added in the panel
        || str_starts_with($path, 'api/');         // contact form
}

function update_safe_path(string $path): bool
{
    return $path !== '' && $path[0] !== '/' && !preg_match('#(^|/)\.\.?(/|$)|[\\\\\x00-\x1f:]#', $path);
}

function update_download(string $url, ?string $toFile = null): string
{
    $ch = curl_init($url);
    $fh = $toFile !== null ? fopen($toFile, 'wb') : null;
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 180,
        CURLOPT_USERAGENT => 'site-updater',
    ] + ($fh ? [CURLOPT_FILE => $fh] : [CURLOPT_RETURNTRANSFER => true]));
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    if ($fh) {
        fclose($fh);
    }
    if ($body === false || $status !== 200) {
        throw new RuntimeException('Download failed (' . $status . ') ' . $error);
    }
    return $fh ? '' : (string) $body;
}

/** The newest commit on the deploy branch, asked from GitHub itself and never taken from the request. */
function update_latest(): string
{
    $refs = update_download('https://github.com/' . UPDATE_REPO . '.git/info/refs?service=git-upload-pack');
    if (!preg_match('#([0-9a-f]{40}) refs/heads/' . UPDATE_BRANCH . '\n#', $refs, $m)) {
        throw new RuntimeException('The deploy branch was not found.');
    }
    return $m[1];
}

/** @return array{source:string, changed:int} */
function update_install(string $sha, string $root, string $work): array
{
    $zipFile = $work . '/site.zip';
    update_download('https://codeload.github.com/' . UPDATE_REPO . '/zip/' . $sha, $zipFile);
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException('The downloaded package is damaged.');
    }
    $prefix = explode('/', (string) $zip->getNameIndex(0))[0] . '/';
    $manifest = json_decode((string) $zip->getFromName($prefix . 'manifest.json'), true);
    $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
    if (!isset($files['index.html'], $files['panel/index.php'])) {
        throw new RuntimeException('The package is not a complete website.');
    }

    // Unpack and check everything first; the live site is touched only when all of it is right.
    $todo = [];
    foreach ($files as $path => $hash) {
        $path = (string) $path;
        if (!update_safe_path($path)) {
            throw new RuntimeException('Unexpected file name in the package.');
        }
        if (update_protected($path)) {
            continue;
        }
        $target = $root . '/' . $path;
        if (is_file($target) && hash_file('sha256', $target) === $hash) {
            continue;
        }
        $staged = $work . '/' . count($todo);
        $in = $zip->getStream($prefix . 'site/' . $path);
        if (!$in || file_put_contents($staged, $in) === false || hash_file('sha256', $staged) !== $hash) {
            throw new RuntimeException('Damaged file in the package: ' . $path);
        }
        $todo[$path] = $staged;
    }
    $zip->close();

    // bundles and pictures first, then the panel, pages last
    $rank = fn (string $p): int => str_ends_with($p, '.html') ? 2 : (str_starts_with($p, 'panel/') ? 1 : 0);
    uksort($todo, fn ($a, $b) => [$rank($a), $a] <=> [$rank($b), $b]);
    foreach ($todo as $path => $staged) {
        $target = $root . '/' . $path;
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) {
            throw new RuntimeException('Could not create a folder for ' . $path);
        }
        chmod($staged, 0644);
        if (!rename($staged, $target)) {
            throw new RuntimeException('Could not replace ' . $path);
        }
        if (function_exists('opcache_invalidate') && str_ends_with($path, '.php')) {
            @opcache_invalidate($target, true);
        }
    }
    return ['source' => (string) ($manifest['commit'] ?? ''), 'changed' => count($todo)];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('{"error":"POST only"}');
}
ignore_user_abort(true);
@set_time_limit(300);

$lock = fopen(DATA_DIR . '/deploy.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    http_response_code(409);
    exit('{"error":"An update is already running"}');
}
$state = read_json(UPDATE_FILE, []);
$work = null;
try {
    if (time() - (int) ($state['checked'] ?? 0) < 10) {
        http_response_code(429);
        exit(json_encode(['error' => 'Try again in 10 seconds', 'commit' => $state['commit'] ?? null]));
    }
    $state['checked'] = time();
    write_json(UPDATE_FILE, $state);
    $sha = update_latest();
    $changed = 0;
    if (($state['deployed'] ?? '') !== $sha) {
        $work = DATA_DIR . '/deploy-' . bin2hex(random_bytes(6));
        if (!mkdir($work, 0700)) {
            throw new RuntimeException('Could not create a working folder.');
        }
        $done = update_install($sha, dirname(__DIR__), $work);
        $changed = $done['changed'];
        $state = ['checked' => time(), 'deployed' => $sha, 'commit' => $done['source'], 'at' => date('c')];
        write_json(UPDATE_FILE, $state);
    }
    echo json_encode(['ok' => true, 'commit' => $state['commit'] ?? '', 'changed' => $changed]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage(), 'commit' => $state['commit'] ?? null]);
} finally {
    if ($work !== null) {
        array_map('unlink', glob($work . '/*') ?: []);
        @rmdir($work);
    }
}
