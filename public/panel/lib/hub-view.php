<?php
/**
 * The "centrum dowodzenia": live bento tiles that lead to every section of the panel.
 * Included from index.php, so it uses that file's variables.
 */

$hubPhotos = array_values(array_filter(array_merge(
    array_map(fn ($p) => ['src' => $p['src'], 'alt' => $p['alt'] ?? ''], $gallery),
    array_map(fn ($p) => ['src' => $p['src'], 'alt' => $p['alt'] ?? ''], $settings['galleryBase'] ?? [])
), fn ($p) => is_string($p['src']) && $p['src'] !== ''));
shuffle($hubPhotos);
$hubUploads = count($gallery);

$serviceCount = 0;
foreach ($settings['pricing'] ?? [] as $cat) {
    $serviceCount += count($cat['items'] ?? []);
}
$lastPrice = null;
foreach (load_price_history() as $entry) {
    if (!$lastPrice || ($entry['at'] ?? '') > ($lastPrice['at'] ?? '')) {
        $lastPrice = $entry;
    }
}
$cheapest = null;
foreach ($settings['pricing'] ?? [] as $cat) {
    foreach ($cat['items'] ?? [] as $it) {
        if (is_numeric($it['price'] ?? null) && ($cheapest === null || $it['price'] < $cheapest)) {
            $cheapest = (float) $it['price'];
        }
    }
}

$hubMessages = array_slice($messages, 0, 3);
$reviewList = $reviews['reviews'] ?? [];
usort($reviewList, fn ($a, $b) => strcmp($b['at'] ?? '', $a['at'] ?? ''));
$hubReviews = array_slice($reviewList, 0, 3);
$unseenIds = array_flip(array_column($unseenReviews, 'id'));

$series90 = stats_series(90);
$visitors90 = array_sum(array_column($series90, 'visitors'));
$contacts90 = 0;
foreach ($series90 as $row) {
    $contacts90 += $row['call'] + $row['email'] + $row['whatsapp'] + $row['directions'] + $row['form'];
}
$firstHalf = array_sum(array_column(array_slice($series90, 0, 45), 'visitors'));
$secondHalf = array_sum(array_column(array_slice($series90, 45), 'visitors'));
$trend = $firstHalf > 0 ? (int) round(($secondHalf - $firstHalf) / $firstHalf * 100) : null;

$bannerOn = !empty($banner['enabled']) && ($banner['closedTo'] ?? '') >= date('Y-m-d');
$bannerNow = $bannerOn && ($banner['closedFrom'] ?? '') <= date('Y-m-d');
$googleOk = $googleClient && !empty($google['refresh_token']) && !empty($google['location']);
$fbOk = facebook_is_ready();

$short = fn (string $iso) => date('j.m', strtotime($iso));
$excerpt = fn (string $text, int $len) => mb_strimwidth(trim(preg_replace('/\s+/', ' ', $text)), 0, $len, '…');
?>
<section class="hub" id="hub" aria-label="Centrum panelu">

  <!-- BANER -->
  <a class="tile t-banner t-wide" href="#baner" style="--i:0">
    <span class="tile-top">
      <span class="tile-label">Baner</span>
      <span class="tchip <?= $bannerOn ? 'tchip-on' : '' ?>"><?= $bannerNow ? 'Widoczny teraz' : ($bannerOn ? 'Zaplanowany' : 'Wyłączony') ?></span>
    </span>
    <span class="banner-art" aria-hidden="true">
      <svg viewBox="0 0 120 90" class="megaphone">
        <path d="M18 38h14l40-22v58L32 52H18a6 6 0 0 1-6-6v-2a6 6 0 0 1 6-6z" fill="#fff"/>
        <path d="M24 52l6 20a5 5 0 0 0 5 4h4l-6-24z" fill="rgba(255,255,255,.75)"/>
        <rect x="72" y="14" width="7" height="62" rx="3.5" fill="#fff"/>
        <g class="waves" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round">
          <path d="M88 34q8 11 0 22"/><path d="M96 26q14 19 0 38"/>
        </g>
      </svg>
      <svg viewBox="0 0 40 40" class="b-star"><path d="M20 3l5 11 12 1.5-9 8 2.6 12L20 29.6 9.4 35.5 12 23.5l-9-8L15 14z" fill="#ffd84d"/></svg>
      <svg viewBox="0 0 48 48" class="b-palm"><path d="M23 46c1-9 1-17-1-25" stroke="#7a4a1d" stroke-width="3.2" fill="none" stroke-linecap="round"/><path d="M22 21c-6-6-14-6-19-1 6-1 12 0 19 3zM22 21c4-8 12-10 19-7-6 1-12 4-18 9zM22 21c-2-7-8-11-14-11 5 2 9 6 13 12zM22 21c6-3 14-2 19 4-6-2-12-2-18-1z" fill="#3ddc84"/></svg>
    </span>
    <span class="tile-main">
      <?php if ($bannerOn): ?>
        <b><?= ($banner['template'] ?? '') === 'christmas' ? 'Święta' : 'Urlop' ?> · <?= h($short($banner['closedFrom'])) ?>–<?= h($short($banner['closedTo'])) ?></b>
        <small>Zniknie sam <?= h(date('j.m', strtotime($banner['closedTo'] . ' +1 day'))) ?> · gdy wracacie</small>
      <?php else: ?>
        <b>Sklep otwarty normalnie</b>
        <small>Włącz baner na święta lub urlop</small>
      <?php endif; ?>
    </span>
  </a>

  <!-- GODZINY -->
  <a class="tile t-hours" href="#godziny" style="--i:1" data-hours='<?= h(json_encode($settings['hours'])) ?>' data-closed='<?= h(json_encode($bannerNow ? [$banner['closedFrom'], $banner['closedTo']] : null)) ?>'>
    <span class="tile-top"><span class="tile-label">Godziny</span></span>
    <svg class="clock" viewBox="0 0 100 100" aria-hidden="true">
      <circle cx="50" cy="50" r="46" class="clock-face"/>
      <g class="clock-ticks"><?php for ($i = 0; $i < 12; $i++): ?><line x1="50" y1="8" x2="50" y2="<?= $i % 3 ? 13 : 16 ?>" transform="rotate(<?= $i * 30 ?> 50 50)"/><?php endfor; ?></g>
      <line class="hand-h" x1="50" y1="50" x2="50" y2="28"/>
      <line class="hand-m" x1="50" y1="50" x2="50" y2="17"/>
      <line class="hand-s" x1="50" y1="58" x2="50" y2="13"/>
      <circle cx="50" cy="50" r="3.4" class="clock-pin"/>
    </svg>
    <span class="tile-main"><b class="hours-state">&nbsp;</b><small class="hours-next">&nbsp;</small></span>
  </a>

  <!-- CENNIK -->
  <a class="tile t-price" href="#cennik" style="--i:2">
    <span class="tile-top"><span class="tile-label">Cennik</span></span>
    <span class="coin-wrap" aria-hidden="true">
      <svg class="coin" viewBox="0 0 100 100">
        <defs><linearGradient id="coinG" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff6c8"/><stop offset=".55" stop-color="#f2c94c"/><stop offset="1" stop-color="#c8961e"/></linearGradient></defs>
        <circle cx="50" cy="50" r="44" fill="url(#coinG)"/>
        <circle cx="50" cy="50" r="36" fill="none" stroke="rgba(120,80,0,.35)" stroke-width="2" stroke-dasharray="2 4"/>
        <text x="50" y="66" text-anchor="middle" font-size="46" font-weight="800" fill="#8a5a00" font-family="Georgia, serif">£</text>
      </svg>
    </span>
    <span class="tile-main">
      <b><?= $serviceCount ?> <?= polish_plural($serviceCount, 'usługa', 'usługi', 'usług') ?></b>
      <small><?= $lastPrice ? 'Zmiana ' . h(polish_when(strtotime($lastPrice['at']))) : ($cheapest !== null ? 'Od £' . h(rtrim(rtrim(number_format($cheapest, 2), '0'), '.')) : 'Ceny na stronie') ?></small>
    </span>
  </a>

  <!-- GALERIA -->
  <a class="tile t-gallery t-big" href="#galeria" style="--i:3">
    <span class="slides" aria-hidden="true">
      <?php foreach (array_slice($hubPhotos, 0, 8) as $n => $p): ?>
        <img src="<?= h($p['src']) ?>" alt="" loading="<?= $n < 2 ? 'eager' : 'lazy' ?>" decoding="async" class="<?= $n === 0 ? 'on' : '' ?>">
      <?php endforeach; ?>
    </span>
    <span class="tile-top"><span class="tile-label">Galeria</span><span class="tchip tchip-glass"><?= count($hubPhotos) ?> <?= polish_plural(count($hubPhotos), 'zdjęcie', 'zdjęcia', 'zdjęć') ?></span></span>
    <span class="tile-main"><b>Dodaj nowe zdjęcie</b><small><?= $hubUploads ? 'Twoje: ' . $hubUploads . ' · reszta ze strony' : 'Prosto z telefonu' ?></small></span>
  </a>

  <!-- WIADOMOŚCI -->
  <div class="tile t-msg t-wide" style="--i:4" data-href="#wiadomosci">
    <a class="tile-link" href="#wiadomosci" aria-label="Wiadomości"></a>
    <span class="tile-top">
      <span class="tile-label">Wiadomości</span>
      <?php if ($newMessages): ?><span class="tchip tchip-on pulse"><?= $newMessages ?> <?= polish_plural($newMessages, 'nowa', 'nowe', 'nowych') ?></span><?php endif; ?>
    </span>
    <?php if ($hubMessages): ?>
      <span class="flip" data-flip>
        <?php foreach ($hubMessages as $n => $m): $isNew = ($m['status'] ?? 'new') === 'new'; ?>
          <span class="flip-item <?= $n === 0 ? 'on' : '' ?>">
            <span class="msg-head"><span class="avatar"><?= h(mb_strtoupper(mb_substr(trim($m['name'] ?? '?'), 0, 1))) ?></span>
              <span><b><?= h($m['name'] ?? '') ?></b><small><?= h(polish_when(strtotime($m['at'] ?? 'now'))) ?><?= $isNew ? ' · nowa' : '' ?></small></span></span>
            <span class="msg-body">„<?= h($excerpt((string) ($m['message'] ?? ''), 110)) ?>”</span>
            <?php if (!empty($m['email'])): ?>
              <a class="tile-btn" href="mailto:<?= h($m['email']) ?>?subject=<?= rawurlencode("Re: Sewing at Aga's") ?>">↩ Odpisz</a>
            <?php endif; ?>
          </span>
        <?php endforeach; ?>
      </span>
    <?php else: ?>
      <span class="tile-main"><b>Brak wiadomości</b><small>Wiadomości z formularza na stronie pojawią się tutaj</small></span>
    <?php endif; ?>
    <svg class="envelope" viewBox="0 0 64 48" aria-hidden="true"><rect x="2" y="2" width="60" height="44" rx="7" fill="none" stroke="currentColor" stroke-width="3"/><path d="M4 6l28 22L60 6" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round"/></svg>
  </div>

  <!-- OPINIE -->
  <div class="tile t-reviews t-wide" style="--i:5" data-href="#opinie">
    <a class="tile-link" href="#opinie" aria-label="Opinie"></a>
    <span class="tile-top">
      <span class="tile-label">Opinie Google</span>
      <?php if ($unseenReviews): ?><span class="tchip tchip-on pulse" id="reviews-badge"><?= count($unseenReviews) ?> <?= polish_plural(count($unseenReviews), 'nowa', 'nowe', 'nowych') ?></span><?php endif; ?>
    </span>
    <span class="rv-score">
      <b><?= isset($reviews['average']) ? h(number_format((float) $reviews['average'], 1, ',', '')) : '–' ?></b>
      <span class="rv-stars" style="--r:<?= h((string) (float) ($reviews['average'] ?? 0)) ?>" aria-hidden="true">★★★★★</span>
      <small><?= isset($reviews['total']) ? (int) $reviews['total'] . ' ' . polish_plural((int) $reviews['total'], 'opinia', 'opinie', 'opinii') : 'Opinie pojawią się po połączeniu z Google' ?></small>
    </span>
    <?php if ($hubReviews): ?>
      <span class="flip rv-flip" data-flip>
        <?php foreach ($hubReviews as $n => $r): ?>
          <span class="flip-item <?= $n === 0 ? 'on' : '' ?>">
            <span class="rv-line"><span class="rv-mini"><?= str_repeat('★', (int) $r['stars']) ?></span> <b><?= h($r['author']) ?></b>
              <small><?= h(polish_when(strtotime($r['at'] ?? 'now'))) ?><?= isset($unseenIds[$r['id']]) ? ' · nowa' : '' ?><?= empty($r['reply']) ? ' · bez odpowiedzi' : '' ?></small></span>
            <span class="msg-body"><?= ($r['comment'] ?? '') !== '' ? '„' . h($excerpt((string) $r['comment'], 120)) . '”' : '<i>(sama ocena, bez komentarza)</i>' ?></span>
          </span>
        <?php endforeach; ?>
      </span>
    <?php endif; ?>
  </div>

  <!-- STATYSTYKI -->
  <a class="tile t-stats t-wide" href="#statystyki" style="--i:6">
    <span class="tile-top"><span class="tile-label">Statystyki · 90 dni</span>
      <?php if ($trend !== null): ?><span class="tchip <?= $trend >= 0 ? 'tchip-up' : 'tchip-down' ?>"><?= $trend >= 0 ? '▲' : '▼' ?> <?= abs($trend) ?>%</span><?php endif; ?></span>
    <span class="tile-main stats-nums">
      <span><b data-count="<?= $visitors90 ?>"><?= $visitors90 ?></b><small>odwiedzających</small></span>
      <span><b data-count="<?= $contacts90 ?>"><?= $contacts90 ?></b><small>kontaktów</small></span>
    </span>
    <svg class="spark" viewBox="0 0 300 80" preserveAspectRatio="none" aria-hidden="true" data-series='<?= h(json_encode(array_column($series90, 'visitors'))) ?>'></svg>
  </a>

  <!-- ZAAWANSOWANE -->
  <div class="tile t-adv t-wide" style="--i:7">
    <span class="tile-top"><span class="tile-label">Zaawansowane</span>
      <svg class="gear" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M19.4 13a7.7 7.7 0 0 0 0-2l2.1-1.6-2-3.5-2.5 1a7.4 7.4 0 0 0-1.7-1L15 3.3h-4l-.4 2.6a7.4 7.4 0 0 0-1.7 1l-2.5-1-2 3.5L6.6 11a7.7 7.7 0 0 0 0 2l-2.2 1.6 2 3.5 2.5-1a7.4 7.4 0 0 0 1.7 1l.4 2.6h4l.4-2.6a7.4 7.4 0 0 0 1.7-1l2.5 1 2-3.5zM13 15.5a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7z" transform="translate(-1 0)"/></svg>
    </span>
    <span class="adv-list">
      <a href="#google" class="adv-item"><span class="adv-ico g">G</span><span><b>Google</b><small><?= $googleOk ? 'Połączono · ' . h($google['location_title'] ?? 'wizytówka') : 'Niepołączone' ?></small></span><i class="dot <?= $googleOk ? 'ok' : '' ?>"></i></a>
      <a href="#facebook" class="adv-item"><span class="adv-ico f">f</span><span><b>Facebook</b><small><?= $fbOk ? 'Połączono · ' . h($facebook['page_name'] ?? 'strona') : 'Niepołączone' ?></small></span><i class="dot <?= $fbOk ? 'ok' : '' ?>"></i></a>
      <a href="#konto" class="adv-item"><span class="adv-ico k">🔒</span><span><b>Konto</b><small>Hasło · <?= h($user['name']) ?></small></span><i class="dot ok"></i></a>
    </span>
  </div>
</section>

<div class="section-bar" id="section-bar" hidden>
  <a href="#menu" class="back" aria-label="Wróć do menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Menu</span></a>
  <span class="section-title" id="section-title"></span>
</div>
