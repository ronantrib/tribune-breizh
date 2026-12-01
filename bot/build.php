<?php
/*
 * Tribune Breizh · fabrique la page du site public à partir de la page publiée sur Claude.
 * Même travail que build.py, mais fait sur le serveur : les tâches automatiques n'ont plus qu'à déposer
 * la page telle quelle dans src/index.html sur GitHub, sans exécuter aucun script.
 *
 * Utilisé par gate.php (reconstruit cache/index.html dès que src/index.html change).
 * À la main : php bot/build.php   (écrit cache/index.html et affiche sa taille)
 */

const TB_HEAD = <<<'HTML'
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="google-site-verification" content="zlcjk-kSuIzvyjDgvaxEaBcJ_vQKCQsjVimZx1mhN3E">
<meta name="description" content="Le sport breton club par club : résultats, classements, agenda TV, foot amateur et fiches des clubs de Bretagne, mis à jour chaque jour.">
<meta property="og:title" content="Tribune Breizh · le sport breton, club par club">
<meta property="og:description" content="Résultats, classements, agenda TV et fiches clubs : tout le sport breton, mis à jour chaque jour.">
<meta property="og:type" content="website">
<meta property="og:url" content="https://breizh.tribuneouest.fr/">
<meta property="og:locale" content="fr_FR">
<meta property="og:site_name" content="Tribune Breizh">
<meta property="og:image" content="https://breizh.tribuneouest.fr/og.png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="Tribune Breizh, le sport breton club par club">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#121417">
<link rel="canonical" href="https://breizh.tribuneouest.fr/">
<link rel="preload" href="/fonts/big-shoulders-display.woff" as="font" type="font/woff" crossorigin>
<link rel="preload" href="/fonts/archivo.woff" as="font" type="font/woff" crossorigin>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"NewsMediaOrganization","name":"Tribune Breizh","url":"https://breizh.tribuneouest.fr/","logo":"https://breizh.tribuneouest.fr/og.png","sameAs":["https://www.instagram.com/tribunebreizh/","https://www.facebook.com/share/1C9Eaki1Mg/?mibextid=wwXIfr"],"areaServed":{"@type":"AdministrativeArea","name":"Bretagne"},"description":"Le sport breton club par club : résultats, classements, agenda TV, foot amateur et fiches des clubs de Bretagne, mis à jour chaque jour."}</script>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"WebSite","name":"Tribune Breizh","url":"https://breizh.tribuneouest.fr/","inLanguage":"fr","publisher":{"@type":"NewsMediaOrganization","name":"Tribune Breizh","url":"https://breizh.tribuneouest.fr/"}}</script>
<style>
/* Polices hébergées sur le site (aucun appel à Google) · licence SIL OFL, voir /fonts */
@font-face{font-family:"Big Shoulders Display";src:url("/fonts/big-shoulders-display.woff") format("woff");font-weight:600 900;font-display:swap}
@font-face{font-family:"Archivo";src:url("/fonts/archivo.woff") format("woff");font-weight:400 700;font-display:swap}
</style>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 90 60'%3E%3Crect width='90' height='60' fill='%23121417'/%3E%3Crect y='6.67' width='90' height='6.67' fill='%23fff'/%3E%3Crect y='20' width='90' height='6.67' fill='%23fff'/%3E%3Crect y='33.33' width='90' height='6.67' fill='%23fff'/%3E%3Crect y='46.67' width='90' height='6.67' fill='%23fff'/%3E%3Crect width='40' height='33.33' fill='%23fff'/%3E%3C/svg%3E">
<style>:root{color-scheme:light;box-sizing:border-box;padding-top:env(safe-area-inset-top,0px);padding-bottom:env(safe-area-inset-bottom,0px)}html{scroll-padding-top:env(safe-area-inset-top,0px)}body{margin:0;padding:0;font:14px -apple-system,BlinkMacSystemFont,sans-serif;background:#fff;color:#000}img{max-width:100%}[hidden]:not([hidden=until-found i]){display:none!important}</style>

HTML;

/* PWA : manifest + icônes (installation sur l'écran d'accueil) et enregistrement du service worker (sw.js, à la
   racine pour une portée sur tout le site). Même bloc sur la page d'accueil (ici) et les pages club/sport/événement
   (bot/seo.php : tb_seo_layout()), pour que l'installation soit proposée depuis n'importe quelle page. */
const TB_PWA_HEAD = <<<'HTML'
<link rel="manifest" href="/manifest.json">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Tribune Breizh">
<script>if('serviceWorker' in navigator){addEventListener('load',function(){navigator.serviceWorker.register('/sw.js').catch(function(){})})}</script>
HTML;

/**
 * TB_PWA_HEAD, plus la clé publique VAPID (notifications push) si elle est configurée (~/push/vapid.json) : jamais
 * d'exception si elle ne l'est pas, le bloc PWA reste alors identique à TB_PWA_HEAD. La clé n'entre pas dans
 * l'empreinte utilisée par tb_refresh() pour décider de reconstruire la page : son apparition (premier réglage de
 * ~/push/vapid.json) sera prise en compte à la prochaine reconstruction réelle du contenu (chaque nuit), pas besoin
 * de forcer une reconstruction immédiate pour une fonctionnalité que personne n'a encore activée côté navigateur.
 */
function tb_pwa_head(): string {
  if (is_file(__DIR__ . '/push.php')) {
    require_once __DIR__ . '/push.php';
    $k = tb_push_public_key();
    if ($k) return TB_PWA_HEAD . '<meta name="tb-vapid-key" content="' . htmlspecialchars($k, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "\">\n";
  }
  return TB_PWA_HEAD;
}

/* Mesure d'audience Matomo (stats.tribuneouest.fr, site n° 2) : sans cookie, ajoutée ici et non dans la page,
   car la page est réécrite chaque nuit. Pour la retirer : vider cette constante. */
const TB_STATS = <<<'HTML'
<script>var _paq=window._paq=window._paq||[];_paq.push(['disableCookies']);_paq.push(['trackPageView']);_paq.push(['enableLinkTracking']);(function(){var u="https://stats.tribuneouest.fr/";_paq.push(['setTrackerUrl',u+'matomo.php']);_paq.push(['setSiteId','2']);var d=document,g=d.createElement('script'),s=d.getElementsByTagName('script')[0];g.async=true;g.src=u+'matomo.js';s.parentNode.insertBefore(g,s);})();</script>
HTML;

/** Transforme la page publiée sur Claude en page du site ; renvoie null si la page n'a pas la forme attendue. */
/** Garde une trace d'un souci de fabrication : cache/alertes.log (ignoré par Git, non servi) et journal d'erreurs PHP. Ne bloque jamais la page. */
function tb_alerte(string $msg): void {
  $dir = dirname(__DIR__) . '/cache';
  @mkdir($dir, 0755, true);
  @file_put_contents($dir . '/alertes.log', gmdate('Y-m-d\\TH:i:s\\Z') . ' ' . $msg . "\n", FILE_APPEND | LOCK_EX);
  @error_log('[tribune-breizh] ' . $msg);
}

function tb_build(string $src): ?string {
  $body = $src;
  if (preg_match('/^\s*<!doctype html>.*?<body>\s*/is', $body, $m)) $body = substr($body, strlen($m[0]));
  $body = preg_replace('/\s*<\/body>\s*<\/html>\s*$/i', '', $body);
  $head = [];
  foreach (['/<title>.*?<\/title>/s', '/<meta name="claude:viewport-fit-sides"[^>]*>/'] as $pat) {
    if (preg_match($pat, $body, $m)) {
      $head[] = $m[0];
      $pos = strpos($body, $m[0]);
      $body = substr($body, 0, $pos) . substr($body, $pos + strlen($m[0]));
    }
  }
  $body = preg_replace('/<link rel="preconnect" href="https:\/\/fonts\.googleapis\.com"[^>]*>\s*/', '', $body);
  $body = preg_replace('/<link rel="stylesheet" href="https:\/\/fonts\.googleapis\.com[^>]*>\s*/', '', $body);
  $head = array_map(fn($b) => str_replace('<title>Tribune Breizh</title>', '<title>Tribune Breizh · le sport breton, club par club</title>', $b), $head);
  // Liens vers les pages club et sport (SEO) : bloc ajouté ici, car la page est réécrite chaque nuit. Vide si les données sont illisibles.
  $seo = '';
  if (is_file(__DIR__ . '/seo.php')) { require_once __DIR__ . '/seo.php'; $seo = tb_seo_footer(); }
  // Liens vers les pages de club sur les cartes, classements, matchs et agenda : ajoutés ici pour la même raison (voir bot/clublinks.php).
  if (is_file(__DIR__ . '/clublinks.php')) { require_once __DIR__ . '/clublinks.php'; $avec = tb_clublinks($body);
    if ($avec === $body) tb_alerte('Liens de club NON appliqués : motifs absents ou en double ' . implode(', ', tb_clublinks_manquants($body)) . ' (php bot/clublinks.php src/index.html pour le détail)');
    $body = $avec; }
  // Formulaire d'inscription à la newsletter : ajouté ici pour la même raison (bloc fixe, jamais dans la page réécrite chaque nuit).
  // Inséré juste avant <footer> ; si la page change de forme au point que ce tag n'est plus trouvé, ajouté à la fin (jamais bloquant).
  if (is_file(__DIR__ . '/newsletter.php')) {
    require_once __DIR__ . '/newsletter.php';
    $form = tb_newsletter_form();
    $pos = strpos($body, '<footer');
    if ($pos !== false) { $body = substr($body, 0, $pos) . $form . substr($body, $pos); }
    else { tb_alerte('Formulaire newsletter ajouté en fin de page : balise <footer> introuvable'); $body .= $form; }
    // Bandeau glissant d'inscription (position fixe, apparaît après scroll ou délai) : même principe, jamais dans la page réécrite chaque nuit.
    // Position fixe donc peu importe où il est inséré dans le DOM ; juste après l'en-tête, comme le reste des blocs ajoutés ici.
    $slidein = tb_newsletter_slidein();
    $hpos = strpos($body, '</header>');
    if ($hpos !== false) { $hpos += strlen('</header>'); $body = substr($body, 0, $hpos) . $slidein . substr($body, $hpos); }
    else { tb_alerte('Bandeau newsletter NON ajouté : balise </header> introuvable'); }
  }
  // Confort de lecture (en-tête, onglets, textes repliés, raccourcis) : voir bot/ux.php.
  if (is_file(__DIR__ . '/ux.php')) { require_once __DIR__ . '/ux.php'; $body = trim($body) . "\n" . tb_ux(); }
  $out = TB_HEAD . implode("\n", $head) . "\n" . trim(TB_STATS) . "\n" . trim(tb_pwa_head()) . "\n</head>\n<body>\n" . trim($body) . ($seo !== '' ? "\n" . $seo : '') . "\n</body>\n</html>\n";
  if (strpos($out, 'WXvNyWF5ypo7PuAsgFRJp6') === false || strpos($out, 'const DATA=') === false) return null;
  return $out;
}

/** Reconstruit $dst à partir de $src si besoin. Renvoie le chemin de la page à servir, ou null. */
function tb_refresh(string $src, string $dst): ?string {
  if (!is_file($src)) return is_file($dst) ? $dst : null;
  $raw = (string)file_get_contents($src);
  $sum = md5($raw . TB_HEAD . TB_STATS . TB_PWA_HEAD . (is_file(__DIR__ . '/seo.php') ? md5_file(__DIR__ . '/seo.php') : '') . (is_file(__DIR__ . '/clublinks.php') ? md5_file(__DIR__ . '/clublinks.php') : '') . (is_file(__DIR__ . '/newsletter.php') ? md5_file(__DIR__ . '/newsletter.php') : '') . (is_file(__DIR__ . '/ux.php') ? md5_file(__DIR__ . '/ux.php') : ''));   // empreinte de la source : on ne reconstruit que si elle a changé
  if (is_file($dst) && @file_get_contents("$dst.md5") === $sum) return $dst;
  $html = tb_build($raw);
  if ($html === null) return is_file($dst) ? $dst : null;   // page reçue anormale : on garde la version précédente
  @mkdir(dirname($dst), 0755, true);
  $tmp = $dst . '.' . getmypid() . '.tmp';
  if (file_put_contents($tmp, $html) === false || !rename($tmp, $dst)) { @unlink($tmp); return is_file($dst) ? $dst : null; }
  @file_put_contents("$dst.md5", $sum);
  return $dst;
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
  $root = dirname(__DIR__);
  @unlink("$root/cache/index.html.md5");
  $r = tb_refresh("$root/src/index.html", "$root/cache/index.html");
  if ($r === null) { fwrite(STDERR, "Page source absente ou inattendue : rien de généré\n"); exit(1); }
  echo "cache/index.html généré : " . filesize($r) . " octets\n";
}
