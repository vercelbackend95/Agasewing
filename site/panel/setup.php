<?php
declare(strict_types=1);

/*
 * One-time setup: creates the two panel accounts.
 * Requires the setup key from setup-key.php (kept only on the server, never in git).
 * Locks itself as soon as accounts exist.
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';

start_session();

if (load_users()) {
    redirect('/panel/');
}

$keyFile = __DIR__ . '/setup-key.php';
$setupKey = is_file($keyFile) ? (string) (include $keyFile) : '';
if ($setupKey === 'wklej-tu-dlugi-losowy-klucz') {
    $setupKey = ''; // the sample value is not a real key
}

$errors = [];
$values = ['name1' => 'Bartek', 'user1' => '', 'name2' => 'Aga', 'user2' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    foreach (array_keys($values) as $k) {
        $values[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    if (strlen($setupKey) < 16 || !hash_equals($setupKey, (string) ($_POST['key'] ?? ''))) {
        $errors[] = 'Nieprawidłowy klucz instalacyjny.';
    }
    $accounts = [];
    foreach ([1, 2] as $i) {
        $name = $values["name$i"];
        $username = mb_strtolower($values["user$i"]);
        $password = (string) ($_POST["pass$i"] ?? '');
        if ($name === '' || !preg_match('/^[a-z0-9._-]{3,32}$/', $username)) {
            $errors[] = "Konto $i: podaj imię i login (3–32 znaki: litery, cyfry, . _ -).";
        }
        if (mb_strlen($password) < 8) {
            $errors[] = "Konto $i: hasło musi mieć co najmniej 8 znaków.";
        }
        $accounts[] = ['username' => $username, 'name' => $name, 'hash' => password_hash($password, PASSWORD_DEFAULT)];
    }
    if ($accounts[0]['username'] === $accounts[1]['username']) {
        $errors[] = 'Loginy muszą być różne.';
    }
    if (!$errors) {
        save_users($accounts);
        flash('success', 'Konta utworzone. Zaloguj się.');
        redirect('/panel/');
    }
}

render_head('Instalacja panelu');
?>
<main class="login">
  <div class="login-card wide">
    <div class="brand brand-center"><span class="brand-mark">✂</span><span class="brand-name">Sewing at Aga's</span></div>
    <h1>Pierwsze uruchomienie</h1>
    <?php if (strlen($setupKey) < 16): ?>
      <div class="notice notice-error"><strong>Brak klucza instalacyjnego.</strong><p>Wgraj plik <code>panel/setup-key.php</code> na serwer i odśwież stronę.</p></div>
    <?php else: ?>
      <p class="muted">Utwórz dwa konta z jednakowymi uprawnieniami. Ta strona zablokuje się po zapisaniu.</p>
      <?php foreach ($errors as $error): ?>
        <div class="flash flash-error"><span class="flash-icon">!</span><span><?= h($error) ?></span></div>
      <?php endforeach; ?>
      <form method="post" class="stack">
        <?= csrf_field() ?>
        <label class="field"><span>Klucz instalacyjny</span><input type="password" name="key" required autocomplete="off"></label>
        <?php foreach ([1, 2] as $i): ?>
          <fieldset class="account">
            <legend>Konto <?= $i ?></legend>
            <div class="grid-2">
              <label class="field"><span>Imię (wyświetlane)</span><input type="text" name="name<?= $i ?>" value="<?= h($values["name$i"]) ?>" required></label>
              <label class="field"><span>Login</span><input type="text" name="user<?= $i ?>" value="<?= h($values["user$i"]) ?>" autocapitalize="none" required></label>
            </div>
            <label class="field"><span>Hasło (min. 8 znaków)</span><input type="password" name="pass<?= $i ?>" minlength="8" autocomplete="new-password" required></label>
          </fieldset>
        <?php endforeach; ?>
        <button class="btn btn-primary btn-lg" type="submit">Utwórz konta</button>
      </form>
    <?php endif; ?>
  </div>
</main>
<?php
render_foot();
