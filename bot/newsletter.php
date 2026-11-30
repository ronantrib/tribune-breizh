<?php
/*
 * Tribune Breizh · newsletter hebdomadaire (lettre du lundi).
 *
 * Secret, HORS DE CE DÉPÔT (jamais dans GitHub), même principe que ~/insta/facebook.json :
 *   ~/newsletter/brevo.json : {"api_key":"xkeysib-…","list_id":2,"sender_name":"Tribune Breizh","sender_email":"newsletter@tribuneouest.fr"}
 *   - api_key       : clé API Brevo (v3), Paramètres → Clés API & SMTP.
 *   - list_id       : identifiant numérique de la liste Brevo des abonnés (Contacts → Listes).
 *   - sender_name/sender_email : expéditeur, déjà vérifié dans Brevo (Expéditeurs & IP).
 * Sans ce fichier, le formulaire d'abonnement affiche une erreur et la tâche cron ne fait rien (jamais d'exception fatale).
 *
 * Commandes (terminal cPanel, dans le dossier du dépôt) :
 *   php bot/newsletter.php apercu       écrit cache/newsletter-apercu.html (le numéro du jour, sans rien envoyer à Brevo)
 *   php bot/newsletter.php cron         fabrique le numéro et crée un BROUILLON de campagne dans Brevo (jamais envoyé automatiquement)
 *   php bot/newsletter.php abonnes      affiche le nombre d'abonnés de la liste (vérifie que la clé et la liste sont bonnes)
 *
 * La tâche cron hebdomadaire (cPanel → Tâches Cron, une fois par semaine) doit lancer :
 *   php /chemin/vers/le/dépôt/bot/newsletter.php cron
 * Elle ne fait que préparer un BROUILLON : quelqu'un doit ensuite se connecter à Brevo pour relire et cliquer sur « Envoyer ».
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

function tb_newsletter_scoreline_html(array $g): string {
  [$h, $sh, $sa, $a] = [$g[0] ?? '', $g[1] ?? null, $g[2] ?? null, $g[3] ?? ''];
  $e = 'tb_newsletter_esc';
  return '<div class="sl"><span>' . $e($h) . '</span><b>' . (int)$sh . '–' . (int)$sa . '</b><span>' . $e($a) . '</span></div>';
}

function tb_newsletter_next_html(array $g): string {
  $e = 'tb_newsletter_esc';
  $when = $g[2] ?? '';
  return '<li><span>' . $e(($g[0] ?? '') . ' – ' . ($g[1] ?? '')) . '</span><span class="w">' . $e($when) . '</span></li>';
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

  $hero = '';
  if (is_array($affiche) && !empty($affiche['a']) && !empty($affiche['b'])) {
    $e = 'tb_newsletter_esc';
    $hero = '<section class="hero"><p class="tag">' . $e((string)($affiche['kicker'] ?? 'Le rendez-vous de la semaine')) . '</p>'
      . '<div class="derby"><b>' . $e($affiche['a']) . '</b><span class="vs">' . $e((string)($affiche['l1'] ?? '')) . '<br><small>' . $e((string)($affiche['l2'] ?? '')) . '</small></span><b>' . $e($affiche['b']) . '</b></div></section>';
  }

  $sections = '';
  foreach (TB_NEWSLETTER_SPORTS as $k => [$label, $color]) {
    $sport = $data[$k] ?? null;
    if (!is_array($sport) || empty($sport['recit']['t'])) continue;
    $e = 'tb_newsletter_esc';
    $title = (string)$sport['recit']['t'];
    $paras = array_slice((array)($sport['recit']['p'] ?? []), 0, 2);   // 2 premiers paragraphes : assez pour un e-mail, pas tout l'article
    $scores = array_map('tb_newsletter_scoreline_html', tb_newsletter_scorelines($sport, 4));
    $next = array_map('tb_newsletter_next_html', tb_newsletter_nextlines($sport, 3));
    $sections .= '<section class="sec"><div class="sec-head" style="--c:' . $e($color) . '"><h2>' . $e($label) . '</h2></div>'
      . '<div class="card"><p><b>' . $e($title) . '</b> ' . implode(' ', array_map(fn($p) => $e((string)$p), $paras)) . '</p></div>'
      . ($scores ? '<div class="card">' . implode('', $scores) . '</div>' : '')
      . ($next ? '<ul class="next">' . implode('', $next) . '</ul>' : '')
      . '</section>';
  }

  $html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<style>'
    . 'body{margin:0;background:#e8eae7;font-family:Arial,Helvetica,sans-serif;color:#121417}'
    . '.email{max-width:640px;margin:0 auto;background:#f5f6f4}'
    . 'header{background:#121417;padding:22px 24px}'
    . '.brand{font-weight:900;font-size:1.6rem;color:#fff;text-transform:uppercase;margin:0 0 4px}'
    . '.brand em{font-style:normal;color:#ff5a6e}'
    . 'header p{color:#9aa1ab;font-size:.78rem;margin:0;text-transform:uppercase;letter-spacing:.06em}'
    . 'main{padding:4px 24px 8px}'
    . '.hero{background:#fff;border:1px solid #dfe2e0;border-top:5px solid #121417;border-radius:10px;padding:18px;margin:18px 0}'
    . '.tag{font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#c8102e;margin:0 0 8px}'
    . '.derby{display:flex;align-items:center;justify-content:center;gap:16px}'
    . '.derby b{font-size:1.3rem;text-transform:uppercase}'
    . '.derby .vs{font-size:.78rem;color:#5d636b;text-align:center;font-weight:700}'
    . '.sec{margin:22px 0}'
    . '.sec-head{border-left:5px solid var(--c,#121417);padding-left:10px;margin-bottom:8px}'
    . '.sec-head h2{font-size:1.15rem;text-transform:uppercase;margin:0}'
    . '.card{background:#fff;border:1px solid #dfe2e0;border-radius:8px;padding:14px 16px;margin-bottom:8px}'
    . '.card p{margin:0;font-size:.9rem;line-height:1.5}'
    . '.sl{display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid #dfe2e0;font-size:.86rem}'
    . '.sl:last-child{border-bottom:0}'
    . '.sl b{background:#eef0ee;border-radius:5px;padding:1px 7px}'
    . '.next{list-style:none;margin:0;padding:0;font-size:.86rem}'
    . '.next li{display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid #dfe2e0;gap:10px}'
    . '.next li:last-child{border-bottom:0}'
    . '.next .w{color:#5d636b;font-size:.78rem;white-space:nowrap}'
    . 'footer{padding:18px 24px 26px;text-align:center;font-size:.76rem;color:#5d636b}'
    . 'footer a{color:#0b6e8a}'
    . '</style></head><body><div class="email">'
    . '<header><p class="brand">Tribune <em>Breizh</em></p><p>La lettre du lundi · ' . tb_newsletter_esc($dateLbl) . '</p></header>'
    . '<main>' . $hero . $sections . '</main>'
    . '<footer>Tout le sport breton sur <a href="https://breizh.tribuneouest.fr">breizh.tribuneouest.fr</a>.<br>'
    . 'Vous recevez cet e-mail parce que vous êtes abonné à la newsletter de Tribune Breizh.<br><a href="{{ unsubscribe }}">Se désabonner</a></footer>'
    . '</div></body></html>';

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
    fetch('/abonnement.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:email,site:hp})})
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
    $r = tb_newsletter_create_draft($num['subject'], $num['html'], $cfg);
    @mkdir("$root/cache", 0755, true);
    $line = gmdate('c') . ' ' . ($r['ok'] ? "brouillon créé (id {$r['id']}) : {$num['subject']}" : "ÉCHEC : {$r['error']}") . "\n";
    @file_put_contents("$root/cache/newsletter.log", $line, FILE_APPEND | LOCK_EX);
    echo $line;
    exit($r['ok'] ? 0 : 1);
  }

  fwrite(STDERR, "Commande inconnue : $cmd (apercu | cron | abonnes)\n");
  exit(1);
}
