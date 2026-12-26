<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/minecraft/status.php';
require_once __DIR__ . '/../../marechan/src/filter.php';
$pdo = require __DIR__ . '/../config/pdo.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$isAdmin = ($_SESSION['user']['role'] ?? '') === 'admin';
$whitelistError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['admin_action'], $_POST['req_id'])) {
        $token = (string) ($_POST['csrf_token'] ?? '');
        if (!$isAdmin || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(403);
            exit('Forbidden');
        }

        $action = (string) $_POST['admin_action'];
        $reqId  = (int) $_POST['req_id'];

        if ($action === 'approve' || $action === 'deny') {
            $newStatus = $action === 'approve' ? 'approved' : 'rejected';
            $stmt = $pdo->prepare('UPDATE request_whitelist SET req_status = :status WHERE req_id = :id');
            $stmt->execute(['status' => $newStatus, 'id' => $reqId]);
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM request_whitelist WHERE req_id = :id');
            $stmt->execute(['id' => $reqId]);
        } elseif ($action === 'delete_ip') {
            $find = $pdo->prepare('SELECT req_ip_hash FROM request_whitelist WHERE req_id = :id');
            $find->execute(['id' => $reqId]);
            $targetIpHash = $find->fetchColumn();

            if ($targetIpHash !== false) {
                $del = $pdo->prepare('DELETE FROM request_whitelist WHERE req_ip_hash = :ip_hash');
                $del->execute(['ip_hash' => $targetIpHash]);
            }
        }

        header('Location: /');
        exit;
    }

    if (isset($_POST['mc_username'])) {
        $username = trim((string) $_POST['mc_username']);

        if (!preg_match('/^[a-zA-Z0-9_]{3,16}$/', $username)) {
            $whitelistError = 'invalid';
        } elseif (containsSlur($username)) { // <-- replace with your actual function name in filter.php
            $whitelistError = 'blocked';
        } else {
            $ipHash = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', IP_PEPPER);
            $stmt = $pdo->prepare(
                'INSERT IGNORE INTO request_whitelist (req_ip_hash, req_username) VALUES (:ip_hash, :username)'
            );
            $stmt->execute([
                'ip_hash'  => $ipHash,
                'username' => $username,
            ]);
            header('Location: /?requested=1');
            exit;
        }
    }
}

$whitelist = $pdo
    ->query('SELECT req_id, req_username, req_status FROM request_whitelist ORDER BY req_id DESC')
    ->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'fr'], true)) {
    setcookie('mc_lang', $_GET['lang'], [
        'expires'  => time() + 60 * 60 * 24 * 90,
        'path'     => '/',
        'samesite' => 'Lax',
    ]);
    header('Location: /');
    exit;
}

$lang = ($_COOKIE['mc_lang'] ?? 'en') === 'fr' ? 'fr' : 'en';
$nextLang = $lang === 'en' ? 'fr' : 'en';

$host    = $config['server_host'];
$version = $config['mc_version'];
$status  = getMinecraftStatus($config);
$players = $status['players'];

$strings = [
    'en' => [
        'tagline'           => "Vanilla style Medieval Fantasy RPG ",
        'online'            => 'online',
        'offline'           => 'offline',
        'unavailable'       => 'status unavailable',
        'players'           => 'players',
        'playing'           => 'playing',
        'modpacks'          => 'modpacks',
        'must_have_desc'    => 'required + fps mods',
        'could_have_desc'   => 'visuals, sounds & minimap (optional)',
        'links'             => 'server & links',
        'copy_ip'           => 'copy server ip',
        'copied'            => 'copied!',
        'copy_prompt'       => 'Copy server address:',
        'map_desc'          => 'live world map',
        'hub_desc'          => 'back to hub',
        'setup'             => 'quick setup',
        'setup_steps'       => [
            "Install <strong>Fabric {$version}</strong>",
            'Extract <strong>MUST HAVE</strong> into <code>mods/</code> and <code>resourcepacks/</code>',
            'Add <strong>COULD HAVE</strong> if your PC can handle it',
            'Press <code>V</code> in-game for voice chat',
        ],
        'switch_title'      => 'Passer en français',
        'whitelist'         => 'whitelist',
        'whitelist_btn'     => 'request to be whitelisted',
        'whitelist_input'   => 'minecraft username',
        'whitelist_sent'    => 'request sent',
        'whitelist_invalid' => 'invalid username (3-16 chars, letters/numbers/_)',
        'whitelist_blocked' => 'username not allowed',
        'whitelist_empty'   => 'no requests yet',
        'status_pending'    => 'pending',
        'status_approved'   => 'approved',
        'status_rejected'   => 'rejected',
        'approve'           => 'approve',
        'deny'              => 'deny',
        'delete'            => 'delete',
        'delete_ip'         => 'delete ip',
        'login'             => 'admin',
        'logout'            => 'logout',
    ],
    'fr' => [
        'tagline'           => "RPG Médiéval Fantaisie style vanilla",
        'online'            => 'en ligne',
        'offline'           => 'hors ligne',
        'unavailable'       => 'statut indisponible',
        'players'           => 'joueurs',
        'playing'           => 'en jeu',
        'modpacks'          => 'modpacks',
        'must_have_desc'    => 'obligatoire + mods fps',
        'could_have_desc'   => 'visuels, sons & minimap (optionnel)',
        'links'             => 'serveur & liens',
        'copy_ip'           => "copier l'ip du serveur",
        'copied'            => 'copié !',
        'copy_prompt'       => "Copie l'adresse du serveur :",
        'map_desc'          => 'carte du monde en direct',
        'hub_desc'          => 'retour au hub',
        'setup'             => 'installation rapide',
        'setup_steps'       => [
            "Installe <strong>Fabric {$version}</strong>",
            'Extrais <strong>MUST HAVE</strong> dans <code>mods/</code> et <code>resourcepacks/</code>',
            'Ajoute <strong>COULD HAVE</strong> si ton PC suit',
            'Touche <code>V</code> en jeu pour le voice chat',
        ],
        'switch_title'      => 'Switch to English',
        'whitelist'         => 'whitelist',
        'whitelist_btn'     => 'demander la whitelist',
        'whitelist_input'   => 'pseudo minecraft',
        'whitelist_sent'    => 'demande envoyee',
        'whitelist_invalid' => 'pseudo invalide (3-16 caracteres, lettres/chiffres/_)',
        'whitelist_blocked' => 'pseudo interdit',
        'whitelist_empty'   => 'aucune demande pour le moment',
        'status_pending'    => 'en attente',
        'status_approved'   => 'accepte',
        'status_rejected'   => 'refuse',
        'approve'           => 'accepter',
        'deny'              => 'refuser',
        'delete'            => 'supprimer',
        'delete_ip'         => 'supprimer ip',
        'login'             => 'admin',
        'logout'            => 'déconnexion',
    ],
];

$t = $strings[$lang];

$stateClass = !$status['available'] ? '' : ($status['online'] ? 'online' : 'offline');
$stateLabel = !$status['available'] ? $t['unavailable'] : ($status['online'] ? $t['online'] : $t['offline']);
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>[ <?= e($host) ?> ]</title>
  <link rel="stylesheet" href="/assets/style.css">
</head>
<body>

  <a class="lang-toggle" href="?lang=<?= e($nextLang) ?>" title="<?= e($t['switch_title']) ?>">
    <?php if ($nextLang === 'fr'): ?>
      <svg class="flag" viewBox="0 0 3 2" aria-hidden="true">
        <rect width="1" height="2" fill="#002395"/>
        <rect x="1" width="1" height="2" fill="#fff"/>
        <rect x="2" width="1" height="2" fill="#ed2939"/>
      </svg>
      FR
    <?php else: ?>
      <svg class="flag" viewBox="0 0 60 30" aria-hidden="true">
        <rect width="60" height="30" fill="#012169"/>
        <path d="M0,0 L60,30 M60,0 L0,30" stroke="#fff" stroke-width="6"/>
        <path d="M0,0 L60,30 M60,0 L0,30" stroke="#C8102E" stroke-width="2.5"/>
        <path d="M30,0 V30 M0,15 H60" stroke="#fff" stroke-width="10"/>
        <path d="M30,0 V30 M0,15 H60" stroke="#C8102E" stroke-width="6"/>
      </svg>
      EN
    <?php endif; ?>
  </a>

  <main>
    <header>
      <h1>[ <?= e($host) ?> ]</h1>
      <p class="tagline"><?= e($t['tagline']) ?></p>

      <div class="status-bar">
        <span class="dot <?= e($stateClass) ?>"></span>
        <span><?= e($stateLabel) ?></span>
        <?php if ($status['online']): ?>
          <span class="sep">|</span>
          <span><?= e($t['players']) ?>: <?= $players['online'] ?>/<?= $players['max'] ?></span>
        <?php endif; ?>
        <span class="sep">|</span>
        <span>fabric <?= e($version) ?></span>
      </div>

      <?php if ($players['list'] !== []): ?>
        <p class="players-line">
          <?= e($t['playing']) ?>: <span><?= e(implode(', ', $players['list'])) ?></span>
        </p>
      <?php endif; ?>
    </header>

    <section>
      <h2><?= e($t['modpacks']) ?></h2>
      <ul class="clean-list">
        <li>
          <a href="<?= e($config['must_have_url']) ?>" target="_blank" rel="noopener">MUST HAVE.zip</a>
          <span class="muted"> - <?= e($t['must_have_desc']) ?></span>
        </li>
        <li>
          <a href="<?= e($config['could_have_url']) ?>" target="_blank" rel="noopener">COULD HAVE.zip</a>
          <span class="muted"> - <?= e($t['could_have_desc']) ?></span>
        </li>
      </ul>
    </section>

    <section>
      <h2><?= e($t['links']) ?></h2>
      <ul class="clean-list">
        <li>
          <button
            class="link-btn"
            type="button"
            data-copy-ip="<?= e($host) ?>"
            data-copied="<?= e($t['copied']) ?>"
            data-prompt="<?= e($t['copy_prompt']) ?>"
          ><?= e($t['copy_ip']) ?></button>
          <span class="muted"> - <?= e($host) ?></span>
        </li>
        <li>
          <a href="<?= e($config['map_url']) ?>" target="_blank" rel="noopener">squaremap</a>
          <span class="muted"> - <?= e($t['map_desc']) ?></span>
        </li>
        <li>
          <a href="<?= e($config['hub_url']) ?>">marechan.eu</a>
          <span class="muted"> - <?= e($t['hub_desc']) ?></span>
        </li>
      </ul>
    </section>

    <section>
      <h2><?= e($t['setup']) ?></h2>
      <ol class="steps">
        <?php foreach ($t['setup_steps'] as $step): ?>
          <li><?= $step ?></li>
        <?php endforeach; ?>
      </ol>
    </section>

    <section>
      <h2><?= e($t['whitelist']) ?></h2>

      <form method="post" action="/">
        <input
          type="text"
          name="mc_username"
          placeholder="<?= e($t['whitelist_input']) ?>"
          maxlength="16"
          required
        >
        <button class="link-btn" type="submit"><?= e($t['whitelist_btn']) ?></button>
      </form>

      <?php if ($whitelistError === 'invalid'): ?>
        <p class="muted"><?= e($t['whitelist_invalid']) ?></p>
      <?php elseif ($whitelistError === 'blocked'): ?>
        <p class="muted"><?= e($t['whitelist_blocked']) ?></p>
      <?php elseif (isset($_GET['requested'])): ?>
        <p class="muted"><?= e($t['whitelist_sent']) ?></p>
      <?php endif; ?>

      <?php if ($whitelist === []): ?>
        <p class="muted"><?= e($t['whitelist_empty']) ?></p>
      <?php else: ?>
        <ul class="clean-list">
          <?php foreach ($whitelist as $entry): ?>
            <li>
              <span><?= e($entry['req_username']) ?></span>
              <span class="muted"> - <?= e($t['status_' . $entry['req_status']] ?? $entry['req_status']) ?></span>

              <?php if ($isAdmin): ?>
                <form method="post" action="/" style="display:inline">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                  <input type="hidden" name="req_id" value="<?= (int) $entry['req_id'] ?>">
                  <button class="link-btn" type="submit" name="admin_action" value="approve"><?= e($t['approve']) ?></button>
                  <button class="link-btn" type="submit" name="admin_action" value="deny"><?= e($t['deny']) ?></button>
                  <button class="link-btn" type="submit" name="admin_action" value="delete"><?= e($t['delete']) ?></button>
                  <button class="link-btn" type="submit" name="admin_action" value="delete_ip"><?= e($t['delete_ip']) ?></button>
                </form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <footer>
      <?php if ($isAdmin): ?>
        <form method="post" action="/login.php" style="display:inline">
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
          <button class="link-btn muted" type="submit" name="action" value="logout"><?= e($t['logout']) ?></button>
        </form>
      <?php else: ?>
        <a class="muted" href="/login.php"><?= e($t['login']) ?></a>
      <?php endif; ?>
    </footer>
  </main>

  <script src="/assets/script.js" defer></script>
</body>
</html>
