<?php
/*
 * Tribune Breizh · newsletter hebdomadaire (lettre du lundi).
 *
 * Secret, HORS DE CE DÉPÔT (jamais dans GitHub), même principe que ~/insta/facebook.json :
 *   ~/newsletter/brevo.json : {"api_key":"xkeysib-…","list_id":2,"sender_name":"Tribune Breizh","sender_email":"newsletter@tribuneouest.fr","auto_send":false}
 *   - api_key       : clé API Brevo (v3), Paramètres → Clés API & SMTP.
 *   - list_id       : identifiant numérique de la liste Brevo des abonnés (Contacts → Listes).
 *   - sender_name/sender_email : expéditeur, déjà vérifié dans Brevo (Expéditeurs & IP).
 *   - auto_send     : optionnel, défaut false. À true, la tâche cron envoie directement la campagne (sans relecture manuelle).
 * Sans ce fichier, le formulaire d'abonnement affiche une erreur et la tâche cron ne fait rien (jamais d'exception fatale).
 *
 * Commandes (terminal cPanel, dans le dossier du dépôt) :
 *   php bot/newsletter.php apercu       écrit cache/newsletter-apercu.html (le numéro du jour, sans rien envoyer à Brevo)
 *   php bot/newsletter.php cron         fabrique le numéro, crée la campagne dans Brevo, et l'envoie si auto_send=true (sinon reste en brouillon)
 *   php bot/newsletter.php abonnes      affiche le nombre d'abonnés de la liste (vérifie que la clé et la liste sont bonnes)
 *
 * La tâche cron hebdomadaire (cPanel → Tâches Cron, une fois par semaine) doit lancer :
 *   php /chemin/vers/le/dépôt/bot/newsletter.php cron
 * Avec auto_send=false (par défaut) : elle ne fait que préparer un BROUILLON, à relire et envoyer soi-même dans Brevo.
 * Avec auto_send=true : la campagne part automatiquement, sans intervention — à n'activer qu'une fois le contenu validé en confiance.
 */

const TB_NEWSLETTER_API = 'https://api.brevo.com/v3';

/** Config lue hors du dépôt (~/newsletter/brevo.json), ou null si absente/invalide. */
function tb_newsletter_config(): ?array {
  $home = getenv('HOME') ?: (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? null) : null);
  if (!$home) return null;
  $file = rtrim($home, '/') . '/newsletter/brevo.json';
  if (!is_file($file)) return null;
  $c = json_decode((string)file_get_contents($file), true);
  if (!is_array($c) || empty($c['api_key']) || empty($c['list_id']) || empty($c['sender_email'])) return null;
  $c['sender_name'] = $c['sender_name'] ?? 'Tribune Breizh';
  $c['auto_send'] = !empty($c['auto_send']);
  return $c;
}

/** Appel à l'API Brevo (v3). Lève une Exception avec le message d'erreur de Brevo si ça échoue. */
function tb_newsletter_call(string $method, string $path, array $payload, string $apiKey): array {
  $ch = curl_init();
  $opts = [
    CURLOPT_URL => TB_NEWSLETTER_API . $path,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_HTTPHEADER => ['accept: application/json', 'content-type: application/json', 'api-key: ' . $apiKey],
  ];
  if ($method !== 'GET') { $opts[CURLOPT_CUSTOMREQUEST] = $method; $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE); }
  curl_setopt_array($ch, $opts);
  $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
  $j = $body !== false && $body !== '' ? json_decode((string)$body, true) : [];
  if ($body === false || $code >= 400) {
    throw new Exception(is_array($j) && isset($j['message']) ? $j['message'] : ($err ?: "HTTP $code"));
  }
  return is_array($j) ? $j : [];
}

/** Ajoute (ou met à jour) un contact dans la liste des abonnés. ['ok'=>bool,'error'=>?string] */
function tb_newsletter_subscribe(string $email, array $cfg): array {
  $email = trim($email);
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Adresse e-mail invalide.'];
  try {
    tb_newsletter_call('POST', '/contacts', ['email' => $email, 'listIds' => [(int)$cfg['list_id']], 'updateEnabled' => true], $cfg['api_key']);
    return ['ok' => true, 'error' => null];
  } catch (Exception $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
  }
}

/** Nombre d'abonnés de la liste, ou null si injoignable. */
function tb_newsletter_count(array $cfg): ?int {
  try {
    $r = tb_newsletter_call('GET', '/contacts/lists/' . (int)$cfg['list_id'], [], $cfg['api_key']);
    return (int)($r['uniqueSubscribers'] ?? $r['totalSubscribers'] ?? 0);
  } catch (Exception $e) {
    return null;
  }
}

/* ───────────── Fabrication du numéro de la semaine ───────────── */

const TB_NEWSLETTER_SPORTS = [
  'foot' => ['Football', '#1f8a4c'],
  'hand' => ['Handball', '#e0631b'],
  'rugby' => ['Rugby', '#8a1c3b'],
  'basket' => ['Basket', '#a3480f'],
  'volley' => ['Volley', '#0b6e8a'],
  'voile' => ['Voile', '#0b6e8a'],
  'velo' => ['Cyclisme', '#b08600'],
];

function tb_newsletter_esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Coupe un texte à $max caractères, à la fin d'une phrase si possible (sinon d'un mot), et ajoute « … ». */
function tb_newsletter_trim(string $s, int $max, int $hardMax = 0): string {
  $s = trim($s);
  if ($hardMax <= 0) $hardMax = (int)round($max * 1.6);   // fenêtre élargie pour chercher une fin de phrase propre
  if (mb_strlen($s) <= $hardMax) return $s;
  $window = mb_substr($s, 0, $hardMax);
  $end = max(mb_strrpos($window, '. '), mb_strrpos($window, ' : '));   // on cherche la fin de phrase la plus proche de $hardMax, pas de $max
  if ($end !== false && $end > $max * 0.4) return mb_substr($window, 0, $end + 1);
  $cut = mb_substr($s, 0, $max);   // pas de phrase complète trouvée : repli sur une coupe au mot entier, au plus près de $max
  $sp = mb_strrpos($cut, ' ');
  return rtrim($sp !== false ? mb_substr($cut, 0, $sp) : $cut, '.,;: ') . '…';
}

/** Les N premiers matchs joués (groupes DATA.<sport>.results), toutes compétitions confondues. */
function tb_newsletter_scorelines(array $sport, int $limit): array {
  $out = [];
  foreach ((array)($sport['results'] ?? []) as $grp) {
    foreach ((array)($grp['games'] ?? []) as $g) {
      if (count($out) >= $limit) break 2;
      if (($g[1] ?? null) === null) continue;   // à venir, pas un résultat
      $out[] = $g;
    }
  }
  return $out;
}

/** Les N premiers matchs à venir (DATA.<sport>.next). */
function tb_newsletter_nextlines(array $sport, int $limit): array {
  $out = [];
  foreach ((array)($sport['next'] ?? []) as $grp) {
    foreach ((array)($grp['games'] ?? []) as $g) {
      if (count($out) >= $limit) break 2;
      $out[] = $g;
    }
  }
  return $out;
}

/*
 * Les fonctions ci-dessous fabriquent du HTML d'e-mail « à l'ancienne » (tableaux, styles en attribut) :
 * beaucoup de messageries (Gmail, Outlook…) ignorent les balises <style> et les variables CSS, et ne
 * comprennent pas flexbox/grid. Un tableau avec des styles en ligne reste le plus fiable partout.
 */
const TB_NL_BORDER = 'border-bottom:1px solid #dfe2e0';

function tb_newsletter_scoreline_html(array $g): string {
  [$h, $sh, $sa, $a] = [$g[0] ?? '', $g[1] ?? null, $g[2] ?? null, $g[3] ?? ''];
  $e = 'tb_newsletter_esc';
  return '<tr>'
    . '<td style="padding:6px 0;' . TB_NL_BORDER . ';font-size:14px;text-align:right;width:42%">' . $e($h) . '</td>'
    . '<td style="padding:6px 8px;' . TB_NL_BORDER . ';text-align:center;white-space:nowrap"><span style="background:#eef0ee;border-radius:5px;padding:2px 8px;font-weight:700;font-size:15px">' . (int)$sh . '–' . (int)$sa . '</span></td>'
    . '<td style="padding:6px 0;' . TB_NL_BORDER . ';font-size:14px;text-align:left;width:42%">' . $e($a) . '</td>'
    . '</tr>';
}

function tb_newsletter_next_html(array $g): string {
  $e = 'tb_newsletter_esc';
  $when = $g[2] ?? '';
  return '<tr>'
    . '<td style="padding:6px 0;' . TB_NL_BORDER . ';font-size:14px">' . $e(($g[0] ?? '') . ' – ' . ($g[1] ?? '')) . '</td>'
    . '<td style="padding:6px 0;' . TB_NL_BORDER . ';font-size:13px;color:#5d636b;text-align:right;white-space:nowrap">' . $e($when) . '</td>'
    . '</tr>';
}

/**
 * Construit le HTML de la lettre du lundi à partir des données du site (voir bot/seo.php : tb_seo_data()).
 * $raw : contenu brut de src/index.html (pour lire AFFICHE, absent du cache SEO) ; $seo : résultat de tb_seo_data().
 * Renvoie ['subject'=>string,'html'=>string].
 */
function tb_newsletter_build(string $raw, array $seo): array {
  require_once __DIR__ . '/seo.php';   // classe TbJs (lecture de littéraux JS)
  $data = (array)($seo['data'] ?? []);
  $affiche = TbJs::constant($raw, 'AFFICHE');
  $dateLbl = (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('d/m/Y');

  $e = 'tb_newsletter_esc';
  $cellPad = 'padding:0 24px';

  $hero = '';
  if (is_array($affiche) && !empty($affiche['a']) && !empty($affiche['b'])) {
    $hero = '<tr><td style="' . $cellPad . '">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border:1px solid #dfe2e0;border-top:5px solid #121417;border-radius:10px;margin:18px 0"><tr><td style="padding:18px 20px">'
      . '<p style="margin:0 0 8px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:#c8102e">' . $e((string)($affiche['kicker'] ?? 'Le rendez-vous de la semaine')) . '</p>'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
      . '<td style="font-size:20px;font-weight:900;text-transform:uppercase;text-align:right;width:36%">' . $e($affiche['a']) . '</td>'
      . '<td style="font-size:12px;font-weight:700;color:#5d636b;text-align:center;padding:0 10px">' . $e((string)($affiche['l1'] ?? '')) . '<br><span style="font-weight:400">' . $e((string)($affiche['l2'] ?? '')) . '</span></td>'
      . '<td style="font-size:20px;font-weight:900;text-transform:uppercase;text-align:left;width:36%">' . $e($affiche['b']) . '</td>'
      . '</tr></table>'
      . '</td></tr></table>'
      . '</td></tr>';
  }

  $sections = '';
  foreach (TB_NEWSLETTER_SPORTS as $k => [$label, $color]) {
    $sport = $data[$k] ?? null;
    if (!is_array($sport) || empty($sport['recit']['t'])) continue;
    $title = (string)$sport['recit']['t'];
    $firstPara = (string)((($sport['recit']['p'] ?? [])[0]) ?? '');   // 1er paragraphe, tronqué : un teaser, pas l'article entier
    $excerpt = tb_newsletter_trim($firstPara, 260);
    $sportName = (string)($seo['names'][$k] ?? $label);
    $sportUrl = 'https://breizh.tribuneouest.fr/sport/' . tb_slug($sportName);
    $scoreRows = implode('', array_map('tb_newsletter_scoreline_html', tb_newsletter_scorelines($sport, 4)));
    $nextRows = implode('', array_map('tb_newsletter_next_html', tb_newsletter_nextlines($sport, 3)));
    $sections .= '<tr><td style="' . $cellPad . ';padding-top:22px">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="border-left:5px solid ' . $e($color) . ';padding:2px 0 2px 10px">'
      . '<h2 style="margin:0;font-size:18px;text-transform:uppercase">' . $e($label) . '</h2></td></tr></table>'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border:1px solid #dfe2e0;border-radius:8px;margin-top:8px"><tr><td style="padding:14px 16px;font-size:14px;line-height:1.5">'
      . '<b>' . $e($title) . '</b> ' . $e($excerpt)
      . ' <a href="' . $e($sportUrl) . '" style="color:#0b6e8a;white-space:nowrap">Lire la suite &rarr;</a>'
      . '</td></tr></table>'
      . ($scoreRows ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border:1px solid #dfe2e0;border-radius:8px;margin-top:8px"><tr><td style="padding:4px 16px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $scoreRows . '</table></td></tr></table>' : '')
      . ($nextRows ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:6px"><tr><td style="padding:0 2px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $nextRows . '</table></td></tr></table>' : '')
      . '</td></tr>';
  }

  $html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tribune Breizh</title></head>'
    . '<body style="margin:0;padding:0;background:#e8eae7;font-family:Arial,Helvetica,sans-serif;color:#121417">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8eae7"><tr><td align="center">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:640px;background:#f5f6f4">'
    . '<tr><td style="background:#121417;padding:22px 24px">'
    . '<p style="margin:0 0 4px;font-weight:900;font-size:24px;color:#ffffff;text-transform:uppercase">Tribune <span style="color:#ff5a6e">Breizh</span></p>'
    . '<p style="margin:0;color:#9aa1ab;font-size:12px;text-transform:uppercase;letter-spacing:1px">La lettre du lundi &middot; ' . tb_newsletter_esc($dateLbl) . '</p>'
    . '</td></tr>'
    . $hero . $sections
    . '<tr><td style="padding:22px 24px 28px;text-align:center;font-size:12px;color:#5d636b">'
    . 'Tout le sport breton sur <a href="https://breizh.tribuneouest.fr" style="color:#0b6e8a">breizh.tribuneouest.fr</a>.<br>'
    . 'Vous recevez cet e-mail parce que vous êtes abonné à la newsletter de Tribune Breizh.<br>'
    . '<a href="{{ unsubscribe }}" style="color:#0b6e8a">Se désabonner</a>'
    . '</td></tr>'
    . '</table></td></tr></table>'
    . '</body></html>';

  return ['subject' => 'Tribune Breizh · la semaine du ' . $dateLbl, 'html' => $html];
}

/** Crée un BROUILLON de campagne dans Brevo (jamais envoyé : aucune date de programmation n'est fixée). */
function tb_newsletter_create_draft(string $subject, string $html, array $cfg): array {
  try {
    $r = tb_newsletter_call('POST', '/emailCampaigns', [
      'name' => $subject,
      'subject' => $subject,
      'sender' => ['name' => $cfg['sender_name'], 'email' => $cfg['sender_email']],
      'type' => 'classic',
      'htmlContent' => $html,
      'recipients' => ['listIds' => [(int)$cfg['list_id']]],
    ], $cfg['api_key']);
    return ['ok' => true, 'id' => $r['id'] ?? null, 'error' => null];
  } catch (Exception $e) {
    return ['ok' => false, 'id' => null, 'error' => $e->getMessage()];
  }
}

/** Envoie immédiatement une campagne déjà créée (brouillon → envoyée). ['ok'=>bool,'error'=>?string] */
function tb_newsletter_send_now(int $campaignId, array $cfg): array {
  try {
    tb_newsletter_call('POST', "/emailCampaigns/$campaignId/sendNow", [], $cfg['api_key']);
    return ['ok' => true, 'error' => null];
  } catch (Exception $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
  }
}

/** Identifiant de semaine ISO (année-semaine, Europe/Paris), ex. "2026-W51". Sert à éviter les doublons :
 * le cron cPanel (lundi 8h) et le filet de sécurité (newsletter-cron.php, déclenché par une tâche Claude)
 * peuvent tous les deux essayer de créer la newsletter de la même semaine ; un seul doit aboutir. */
function tb_newsletter_week_id(): string {
  $d = new DateTime('now', new DateTimeZone('Europe/Paris'));
  return $d->format('o') . '-W' . $d->format('W');
}

/**
 * Crée (et envoie si auto_send) la newsletter de la semaine, sauf si une newsletter a déjà été
 * créée/envoyée avec succès cette semaine ISO (fichier cache/newsletter-last-week.txt) — appelé à la
 * fois par la commande CLI "cron" et par newsletter-cron.php, pour que les deux partagent la même
 * protection anti-doublon. $cfg doit déjà avoir été validé par l'appelant (non vide).
 * Renvoie la ligne de log (déjà écrite dans cache/newsletter.log).
 */
function tb_newsletter_run_weekly(string $root, array $num, array $cfg, string $source = 'cli'): string {
  @mkdir("$root/cache", 0755, true);
  $markerFile = "$root/cache/newsletter-last-week.txt";
  $week = tb_newsletter_week_id();
  $already = is_file($markerFile) ? trim((string)@file_get_contents($markerFile)) : '';

  if ($already === $week) {
    $line = gmdate('c') . " [$source] [ignoré] une newsletter a déjà été créée pour la semaine $week : {$num['subject']}\n";
    @file_put_contents("$root/cache/newsletter.log", $line, FILE_APPEND | LOCK_EX);
    return $line;
  }

  $r = tb_newsletter_create_draft($num['subject'], $num['html'], $cfg);
  if ($r['ok'] && $cfg['auto_send']) {
    $s = tb_newsletter_send_now((int)$r['id'], $cfg);
    $status = $s['ok'] ? "envoyée (id {$r['id']})" : "créée (id {$r['id']}) mais ÉCHEC d'envoi : {$s['error']}";
  } else {
    $status = $r['ok'] ? "brouillon créé (id {$r['id']})" : "ÉCHEC : {$r['error']}";
  }
  $line = gmdate('c') . " [$source] " . $status . " : {$num['subject']}\n";
  @file_put_contents("$root/cache/newsletter.log", $line, FILE_APPEND | LOCK_EX);
  if ($r['ok']) { @file_put_contents($markerFile, $week); }
  return $line;
}

/* ───────────── Bannière compacte (haut de page, juste après <header>), même formulaire condensé ───────────── */

function tb_newsletter_banner(): string {
  return <<<'HTML'
<div style="background:#2b2f36;color:#fff">
  <div style="max-width:1080px;margin:0 auto;padding:13px 16px;display:flex;flex-wrap:wrap;align-items:center;gap:10px;font-size:.82rem">
    <span style="flex:1 1 220px">📬 <strong>La lettre du lundi</strong> : résultats, classements et le programme de la semaine, par e-mail.</span>
    <form id="tb-nl-top-form" style="display:flex;flex-wrap:wrap;gap:6px;flex:1 1 260px;max-width:360px" novalidate>
      <label for="tb-nl-top-email" class="sr" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Adresse e-mail</label>
      <input id="tb-nl-top-email" name="email" type="email" required placeholder="vous@exemple.fr" autocomplete="email"
        style="flex:1 1 150px;font:inherit;font-size:.82rem;padding:7px 10px;border:1px solid #4a4f57;border-radius:7px;background:#363b42;color:#fff">
      <input type="text" name="site" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
      <button type="submit" style="font:inherit;font-weight:700;font-size:.82rem;border:0;background:var(--accent,#c8102e);color:#fff;border-radius:7px;padding:7px 14px;cursor:pointer;white-space:nowrap">S'abonner</button>
    </form>
    <p id="tb-nl-top-msg" role="status" style="margin:0;flex-basis:100%;font-size:.78rem"></p>
  </div>
</div>
<script>
(function(){
  var f=document.getElementById('tb-nl-top-form'); if(!f) return;
  f.addEventListener('submit',function(ev){
    ev.preventDefault();
    var msg=document.getElementById('tb-nl-top-msg'), email=document.getElementById('tb-nl-top-email').value, hp=f.elements.site.value;
    msg.style.color=''; msg.textContent='Envoi…';
    fetch('/abonnement.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'email='+encodeURIComponent(email)+'&site='+encodeURIComponent(hp)})
      .then(function(r){return r.json()})
      .then(function(j){ if(j.ok){ msg.textContent='Merci, vous êtes inscrit·e !'; f.reset(); } else { msg.style.color='#ffb3b3'; msg.textContent=j.error||"L'inscription n'a pas pu être enregistrée."; } })
      .catch(function(){ msg.style.color='#ffb3b3'; msg.textContent="L'inscription n'a pas pu être enregistrée (réseau)."; });
  });
})();
</script>
HTML;
}

/* ───────────── Bandeau glissant (page d'accueil) : apparaît après un scroll ou un délai, fermable, ne revient pas une fois fermé ───────────── */

function tb_newsletter_slidein(): string {
  return <<<'HTML'
<div id="tb-nl-slide" aria-live="polite" style="position:fixed;z-index:60;right:16px;left:16px;bottom:12px;max-width:340px;margin-left:auto;visibility:hidden;background:#2b2f36;color:#fff;border-radius:12px;box-shadow:0 8px 28px rgba(0,0,0,.25);padding:10px 12px 12px;transform:translateY(140%);opacity:0;transition:transform .45s ease,opacity .45s ease">
  <button type="button" id="tb-nl-slide-close" aria-label="Fermer" style="position:absolute;top:6px;right:8px;background:transparent;border:0;color:#aab0b8;font-size:20px;line-height:1;cursor:pointer;padding:6px">×</button>
  <p style="margin:0 30px 8px 0;font-weight:700;font-size:.86rem">📬 La lettre du lundi, par e-mail</p>
  <form id="tb-nl-slide-form" style="display:flex;gap:6px;flex-wrap:wrap" novalidate>
    <label for="tb-nl-slide-email" class="sr" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Adresse e-mail</label>
    <input id="tb-nl-slide-email" name="email" type="email" required placeholder="vous@exemple.fr" autocomplete="email"
      style="flex:1 1 140px;font:inherit;font-size:.82rem;padding:7px 10px;border:1px solid #4a4f57;border-radius:7px;background:#363b42;color:#fff">
    <input type="text" name="site" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
    <button type="submit" style="font:inherit;font-weight:700;font-size:.82rem;border:0;background:var(--accent,#c8102e);color:#fff;border-radius:7px;padding:7px 14px;cursor:pointer;white-space:nowrap">S'abonner</button>
  </form>
  <p id="tb-nl-slide-msg" role="status" style="margin:8px 0 0;font-size:.74rem"></p>
</div>
<script>
(function(){
  var KEY = 'tb-nl-dismissed';
  try { if (localStorage.getItem(KEY) === '1') return; } catch(e){}
  var el = document.getElementById('tb-nl-slide'); if (!el) return;
  // Jamais à la première visite : une visite est comptée après 30 minutes sans passage sur le site.
  var visits = 0;
  try {
    var last = +localStorage.getItem('tb-last-visit') || 0;
    visits = +localStorage.getItem('tb-visits') || 0;
    if (Date.now() - last > 1800000) { visits++; localStorage.setItem('tb-visits', visits); }
    localStorage.setItem('tb-last-visit', Date.now());
  } catch(e){}
  if (visits < 2) return;
  var shown = false;
  function show(){
    if (shown) return; shown = true;
    el.style.visibility = 'visible'; el.style.transform = 'translateY(0)'; el.style.opacity = '1';
  }
  function dismiss(){
    el.style.transform = 'translateY(140%)'; el.style.opacity = '0'; setTimeout(function(){ el.style.visibility = 'hidden'; }, 450);
    try { localStorage.setItem(KEY, '1'); } catch(e){}
  }
  var timer = setTimeout(show, 30000);
  function onScroll(){
    if (window.scrollY > 1500) { show(); window.removeEventListener('scroll', onScroll); }
  }
  window.addEventListener('scroll', onScroll, { passive: true });
  document.getElementById('tb-nl-slide-close').addEventListener('click', dismiss);
  var f = document.getElementById('tb-nl-slide-form');
  f.addEventListener('submit', function(ev){
    ev.preventDefault();
    var msg = document.getElementById('tb-nl-slide-msg'), email = document.getElementById('tb-nl-slide-email').value, hp = f.elements.site.value;
    msg.style.color = ''; msg.textContent = 'Envoi…';
    fetch('/abonnement.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'email=' + encodeURIComponent(email) + '&site=' + encodeURIComponent(hp) })
      .then(function(r){ return r.json() })
      .then(function(j){
        if (j.ok) {
          msg.textContent = 'Merci, vous êtes inscrit·e !'; f.reset();
          try { localStorage.setItem(KEY, '1'); } catch(e){}
          setTimeout(dismiss, 2500);
        } else { msg.style.color = '#ffb3b3'; msg.textContent = j.error || "L'inscription n'a pas pu être enregistrée."; }
      })
      .catch(function(){ msg.style.color = '#ffb3b3'; msg.textContent = "L'inscription n'a pas pu être enregistrée (réseau)."; });
  });
})();
</script>
HTML;
}

/* ───────────── Variante discrète de la bannière (pages SEO club/sport/événement : un seul bloc, léger, en haut) ───────────── */

function tb_newsletter_banner_discreet(): string {
  return <<<'HTML'
<div style="background:var(--surface,#fff);border-top:1px solid var(--line,#dfe2e0);border-bottom:1px solid var(--line,#dfe2e0)">
  <div style="max-width:1080px;margin:0 auto;padding:9px 16px;display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:.78rem;color:var(--muted,#5b6472)">
    <span style="flex:1 1 200px">📬 La lettre du lundi : résultats et classements par e-mail, chaque semaine.</span>
    <form id="tb-nl-seo-form" style="display:flex;flex-wrap:wrap;gap:6px;flex:1 1 230px;max-width:320px" novalidate>
      <label for="tb-nl-seo-email" class="sr" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Adresse e-mail</label>
      <input id="tb-nl-seo-email" name="email" type="email" required placeholder="vous@exemple.fr" autocomplete="email"
        style="flex:1 1 130px;font:inherit;font-size:.78rem;padding:5px 8px;border:1px solid var(--line,#dfe2e0);border-radius:6px;background:var(--bg,#f5f6f4);color:inherit">
      <input type="text" name="site" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
      <button type="submit" style="font:inherit;font-weight:700;font-size:.78rem;border:1px solid var(--accent,#c8102e);background:transparent;color:var(--accent,#c8102e);border-radius:6px;padding:5px 10px;cursor:pointer;white-space:nowrap">S'abonner</button>
    </form>
    <p id="tb-nl-seo-msg" role="status" style="margin:0;flex-basis:100%;font-size:.74rem"></p>
  </div>
</div>
<script>
(function(){
  var f=document.getElementById('tb-nl-seo-form'); if(!f) return;
  f.addEventListener('submit',function(ev){
    ev.preventDefault();
    var msg=document.getElementById('tb-nl-seo-msg'), email=document.getElementById('tb-nl-seo-email').value, hp=f.elements.site.value;
    msg.style.color=''; msg.textContent='Envoi…';
    fetch('/abonnement.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'email='+encodeURIComponent(email)+'&site='+encodeURIComponent(hp)})
      .then(function(r){return r.json()})
      .then(function(j){ if(j.ok){ msg.textContent='Merci, vous êtes inscrit·e !'; f.reset(); } else { msg.style.color='#b3261e'; msg.textContent=j.error||"L'inscription n'a pas pu être enregistrée."; } })
      .catch(function(){ msg.style.color='#b3261e'; msg.textContent="L'inscription n'a pas pu être enregistrée (réseau)."; });
  });
})();
</script>
HTML;
}

/* ───────────── Formulaire d'abonnement (bloc ajouté à la page par bot/build.php, jamais dans src/index.html) ───────────── */

function tb_newsletter_form(): string {
  return <<<'HTML'
<section id="newsletter" style="max-width:1080px;margin:0 auto 24px;padding:0 16px">
  <div style="background:var(--surface,#fff);border:1px solid var(--line,#dfe2e0);border-left:5px solid var(--accent,#c8102e);border-radius:10px;padding:18px 20px">
    <h3 style="margin:0 0 6px;font-family:'Big Shoulders Display','Arial Narrow',sans-serif;font-weight:800;font-size:1.3rem;text-transform:uppercase">La lettre du lundi</h3>
    <p style="margin:0 0 12px;font-size:.92rem;color:var(--muted,#5d636b)">Chaque lundi, le résumé du week-end breton dans votre boîte mail : résultats, classements et le programme de la semaine, club par club.</p>
    <form id="tb-nl-form" style="display:flex;flex-wrap:wrap;gap:8px" novalidate>
      <label for="tb-nl-email" class="sr" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Adresse e-mail</label>
      <input id="tb-nl-email" name="email" type="email" required placeholder="vous@exemple.fr" autocomplete="email"
        style="flex:1 1 220px;font:inherit;font-size:.92rem;padding:10px 12px;border:1.5px solid var(--line,#dfe2e0);border-radius:8px;background:var(--bg,#f5f6f4);color:var(--ink,#121417)">
      <input type="text" name="site" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
      <button type="submit" style="font:inherit;font-weight:700;font-size:.92rem;border:0;background:var(--accent,#c8102e);color:#fff;border-radius:8px;padding:10px 18px;cursor:pointer">S'abonner</button>
    </form>
    <p id="tb-nl-msg" role="status" style="margin:10px 0 0;font-size:.85rem"></p>
  </div>
</section>
<script>
(function(){
  var f=document.getElementById('tb-nl-form'); if(!f) return;
  f.addEventListener('submit',function(ev){
    ev.preventDefault();
    var msg=document.getElementById('tb-nl-msg'), email=document.getElementById('tb-nl-email').value, hp=f.elements.site.value;
    msg.style.color=''; msg.textContent='Envoi…';
    fetch('/abonnement.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'email='+encodeURIComponent(email)+'&site='+encodeURIComponent(hp)})
      .then(function(r){return r.json()})
      .then(function(j){ if(j.ok){ msg.textContent='Merci, vous êtes inscrit·e !'; f.reset(); } else { msg.style.color='#c8102e'; msg.textContent=j.error||"L'inscription n'a pas pu être enregistrée."; } })
      .catch(function(){ msg.style.color='#c8102e'; msg.textContent="L'inscription n'a pas pu être enregistrée (réseau)."; });
  });
})();
</script>
HTML;
}

/* ───────────── Ligne de commande ───────────── */

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
  $root = dirname(__DIR__);
  $cmd = $argv[1] ?? 'apercu';
  require_once __DIR__ . '/seo.php';
  $raw = @file_get_contents("$root/src/index.html");
  if ($raw === false) { fwrite(STDERR, "src/index.html introuvable\n"); exit(1); }
  $seo = tb_seo_data("$root/src/index.html", "$root/cache/seo-data.json");
  if (!$seo) { fwrite(STDERR, "Données du site illisibles (cache/seo-data.json)\n"); exit(1); }
  $num = tb_newsletter_build($raw, $seo);

  if ($cmd === 'apercu') {
    @mkdir("$root/cache", 0755, true);
    file_put_contents("$root/cache/newsletter-apercu.html", $num['html']);
    echo "Aperçu écrit dans cache/newsletter-apercu.html (sujet : {$num['subject']})\n";
    exit(0);
  }

  $cfg = tb_newsletter_config();
  if (!$cfg) { fwrite(STDERR, "Config absente ou incomplète : ~/newsletter/brevo.json\n"); exit(1); }

  if ($cmd === 'abonnes') {
    $n = tb_newsletter_count($cfg);
    echo $n === null ? "Impossible de joindre Brevo (clé ou liste à vérifier)\n" : "Abonnés : $n\n";
    exit($n === null ? 1 : 0);
  }

  if ($cmd === 'cron') {
    $line = tb_newsletter_run_weekly($root, $num, $cfg);
    echo $line;
    exit(strpos($line, 'ÉCHEC') !== false ? 1 : 0);
  }

  fwrite(STDERR, "Commande inconnue : $cmd (apercu | cron | abonnes)\n");
  exit(1);
}
