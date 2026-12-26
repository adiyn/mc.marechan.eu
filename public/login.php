<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

$config = require __DIR__ . '/../config/config.php';
$pdo    = require __DIR__ . '/../config/pdo.php';

if (!function_exists('e')) {
    function e(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('Invalid CSRF token');
    }

    if (($_POST['action'] ?? '') === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: /');
        exit;
    }

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE username = :username LIMIT 1');
    $stmt->execute(['username' => $username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'       => (int) $user['id'],
            'username' => $user['username'],
            'role'     => $user['role'],
        ];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        header('Location: /');
        exit;
    }

    $error = 'Invalid credentials.';
}

$host = $config['server_host'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — [ <?= e($host) ?> ]</title>
  <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
  <main>
    <header>
      <h1>[ <?= e($host) ?> ]</h1>
      <p class="tagline">admin login</p>
    </header>

    <section>
      <form method="post" action="/login.php">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <div>
          <input type="text" name="username" placeholder="username" autocomplete="username" required>
        </div>
        <div>
          <input type="password" name="password" placeholder="password" autocomplete="current-password" required>
        </div>
        <button class="link-btn" type="submit">login</button>
      </form>

      <?php if ($error !== ''): ?>
        <p class="muted"><?= e($error) ?></p>
      <?php endif; ?>

      <p><a href="/">back</a></p>
    </section>
  </main>
</body>
</html>
