<?php
/*
 * Tribune Breizh · dashboard de suivi du contenu (interne, protégé par mot de passe).
 *
 * Historise BILAN_NUIT (le compte rendu interne de chaque mise à jour du site : ce qui a été fait, ce qui manque
 * encore, l'affiche de la semaine) dans cache/bilan-history.json — hors Git, une entrée par mise à jour réelle du
 * contenu (tb_dashboard_record() est appelé depuis tb_seo_data(), qui ne retraite les données que lorsque le
 * contenu a changé). Affichée par /dashboard.php (route interne, jamais liée depuis le site public).
 *
 * Secret, HORS DE CE DÉPÔT (jamais dans GitHub), même principe que ~/newsletter/brevo.json :
 *   ~/dashboard/auth.json : {"password_hash":"$2y$10$…"}
 *   - password_hash : hash du mot de passe du dashboard, fabriqué une fois avec `php -r "echo password_hash('...', PASSWORD_DEFAULT), \"\n\";"`.
 * Sans ce fichier, /dashboard.php affiche un message d'erreur et ne montre rien (jamais d'exception fatale).
 */

/** Ajoute une entrée d'historique si $bilan (BILAN_NUIT tel que lu par TbJs::constant) est exploitable ; ne fait rien sinon. */
function tb_dashboard_record(mixed $bilan, string $updated, string $file): void {
  if (!is_array($bilan) || empty($bilan['date'])) return;
  $str = fn($v) => is_array($v) ? array_values(array_map('strval', array_filter($v, 'is_scalar'))) : [];
  $entry = [
    'recorded_at' => $updated,
    'date' => (string)$bilan['date'],
    'affiche' => is_scalar($bilan['affiche'] ?? null) ? (string)$bilan['affiche'] : '',
    'faits' => $str($bilan['faits'] ?? null),
    'manques' => $str($bilan['manques'] ?? null),
    'a_decider' => $str($bilan['a_decider'] ?? null),
  ];
  @mkdir(dirname($file), 0755, true);
  $hist = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
  if (!is_array($hist)) $hist = [];
  // Pas de doublon si rien n'a changé depuis la dernière entrée (même mise à jour relue deux fois, ex. régénération du cache)
  $last = end($hist);
  if ($last !== false && $last['date'] === $entry['date'] && $last['faits'] === $entry['faits'] && $last['manques'] === $entry['manques']) return;
  $hist[] = $entry;
  if (count($hist) > 300) $hist = array_slice($hist, -300);
  $tmp = $file . '.' . getmypid() . '.tmp';
  if (@file_put_contents($tmp, json_encode($hist, JSON_UNESCAPED_UNICODE)) === false || !@rename($tmp, $file)) @unlink($tmp);
}

/** Config lue hors du dépôt (~/dashboard/auth.json), ou null si absente/invalide. */
function tb_dashboard_auth_config(): ?array {
  $home = getenv('HOME') ?: (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? null) : null);
  if (!$home) return null;
  $file = rtrim($home, '/') . '/dashboard/auth.json';
  if (!is_file($file)) return null;
  $c = json_decode((string)file_get_contents($file), true);
  if (!is_array($c) || empty($c['password_hash'])) return null;
  return $c;
}

/** Historique le plus récent d'abord. */
function tb_dashboard_history(string $file, int $limit = 60): array {
  $hist = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
  if (!is_array($hist)) return [];
  return array_slice(array_reverse($hist), 0, $limit);
}

/** Page du dashboard (identification par session + mot de passe, puis historique). Gère tout, y compris les en-têtes. */
function tb_dashboard_render(): void {
  require_once __DIR__ . '/seo.php';
  header('X-Robots-Tag: noindex, nofollow');
  if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
  }
  if (isset($_GET['logout'])) { $_SESSION = []; session_destroy(); header('Location: /dashboard.php'); return; }

  $cfg = tb_dashboard_auth_config();
  if (!$cfg) {
    // Diagnostic (visible seulement tant que ce n'est pas configuré) : sur certains hébergements mutualisés,
    // PHP côté web n'a pas le même HOME qu'un shell SSH — ceci aide à vérifier où tb_dashboard_auth_config() cherche réellement.
    $home = getenv('HOME') ?: (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? null) : null);
    $diag = 'HOME vu par PHP (web) : ' . ($home !== null ? tb_h($home) : '(absent)')
      . ' · fichier attendu : ' . tb_h($home !== null ? rtrim($home, '/') . '/dashboard/auth.json' : '(inconnu, HOME absent)')
      . ' · ' . (($home !== null && is_file(rtrim($home, '/') . '/dashboard/auth.json')) ? 'ce fichier existe et est lisible par PHP' : 'ce fichier est introuvable ou illisible par PHP à cet endroit');
    echo tb_dashboard_shell('<section><p>Identification non configurée : voir le commentaire en tête de <code>bot/dashboard.php</code>.</p><p class="note" style="color:var(--muted,#5d636b);font-size:.85rem">' . $diag . '</p></section>');
    return;
  }

  $ok = !empty($_SESSION['tb_dash_ok']);
  if (!$ok && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['tb_dash_tries'] = ($_SESSION['tb_dash_tries'] ?? 0) + 1;
    usleep(min((int)$_SESSION['tb_dash_tries'], 10) * 300000);   // ralentit un peu les essais répétés, sans bloquer
    if (password_verify((string)($_POST['password'] ?? ''), (string)$cfg['password_hash'])) {
      session_regenerate_id(true);
      $_SESSION['tb_dash_ok'] = true;
      unset($_SESSION['tb_dash_tries']);
      $ok = true;
    } else {
      $err = 'Mot de passe incorrect.';
    }
  }

  if (!$ok) {
    echo tb_dashboard_shell('<section><h1 style="font:800 1.4rem var(--display,sans-serif);margin:0 0 14px">Dashboard</h1>'
      . (isset($err) ? '<p style="color:#c8102e">' . tb_h($err) . '</p>' : '')
      . '<form method="post"><label>Mot de passe <input type="password" name="password" autofocus style="display:block;margin:8px 0;padding:8px;width:100%;max-width:280px;box-sizing:border-box"></label>'
      . '<button type="submit" style="padding:8px 16px">Entrer</button></form></section>');
    return;
  }

  $root = dirname(__DIR__);
  $d = tb_seo_data("$root/src/index.html", "$root/cache/seo-data.json");
  $hist = tb_dashboard_history("$root/cache/bilan-history.json");

  $b = '<h1 style="font:800 1.8rem var(--display,sans-serif);margin:0 0 4px">Dashboard de suivi du contenu</h1>';
  $b .= '<p style="color:var(--muted,#5d636b);margin:0 0 18px">' . count($hist) . ' mise' . (count($hist) > 1 ? 's' : '') . ' à jour enregistrée' . (count($hist) > 1 ? 's' : '')
      . ($d ? ' · dernière donnée du site : ' . tb_h($d['updated']) : '') . ' · <a href="/dashboard.php?logout=1">se déconnecter</a></p>';

  if (!$hist) {
    $b .= '<section><p>Aucun historique pour l\'instant : il se remplit à la prochaine mise à jour du site.</p></section>';
  }
  foreach ($hist as $e) {
    $b .= '<section style="margin-bottom:16px"><h2 style="font:700 1.1rem var(--display,sans-serif);margin:0 0 4px">' . tb_h($e['date']) . '</h2>';
    if ($e['affiche'] !== '') $b .= '<p style="margin:0 0 8px"><em>' . tb_h($e['affiche']) . '</em></p>';
    if ($e['faits']) { $b .= '<p style="margin:0 0 4px"><strong>Fait</strong></p><ul style="margin:0 0 10px;padding-left:20px">'; foreach ($e['faits'] as $f) $b .= '<li>' . tb_h($f) . '</li>'; $b .= '</ul>'; }
    if ($e['manques']) { $b .= '<p style="margin:0 0 4px;color:#c8102e"><strong>Manques</strong></p><ul style="margin:0 0 10px;padding-left:20px">'; foreach ($e['manques'] as $m) $b .= '<li>' . tb_h($m) . '</li>'; $b .= '</ul>'; }
    if ($e['a_decider']) { $b .= '<p style="margin:0 0 4px"><strong>À décider</strong></p><ul style="margin:0 0 10px;padding-left:20px">'; foreach ($e['a_decider'] as $x) $b .= '<li>' . tb_h($x) . '</li>'; $b .= '</ul>'; }
    $b .= '</section>';
  }
  echo tb_dashboard_shell($b);
}

/** Même habillage minimal pour le formulaire d'identification et le tableau de bord. */
function tb_dashboard_shell(string $body): string {
  return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<meta name="robots" content="noindex,nofollow"><title>Dashboard · Tribune Breizh</title>'
    . '<style>body{margin:0;background:#f5f6f4;color:#121417;font:15px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif}'
    . '.wrap{max-width:720px;margin:0 auto;padding:32px 16px}section{background:#fff;border:1px solid #dfe2e0;border-radius:8px;padding:16px 18px}'
    . 'a{color:#121417}input,button{font:inherit}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
}
