<?php
/*
 * Tribune Breizh · déclenchement du numéro hebdomadaire de la newsletter par requête web.
 *
 * Pourquoi ce fichier (ajouté le 15 décembre 2026) : la commande "php bot/newsletter.php cron" (voir
 * README, section Newsletter) ne s'exécutait pas de façon fiable via la tâche cron cPanel (probablement
 * une tâche programmée à "* 8 * * 1", donc 60 fois dans l'heure, silencieusement limitée par un système
 * anti-abus de l'hébergeur — corrigé depuis côté cPanel en passant à une minute fixe). Ce fichier fait
 * exactement la même chose que la commande CLI "cron", mais via une simple requête HTTP sur ce point
 * d'entrée, servie par le même PHP que le reste des pages — donc comme filet de sécurité indépendant de
 * la tâche cron cPanel. Un appel hebdomadaire est fait depuis une tâche planifiée Claude (voir le dépôt /
 * l'historique des tâches), en plus du cron cPanel. tb_newsletter_run_weekly() (bot/newsletter.php)
 * protège contre le doublon : si l'un des deux déclencheurs a déjà créé la newsletter de la semaine ISO
 * en cours, l'autre se contente de le constater sans rien recréer.
 *
 * Protégé par une clé secrète (même principe que le paramètre ?apercu= de gate.php) : sans la bonne clé,
 * ce fichier ne fait rien d'autre que répondre 403. Ne jamais retirer cette vérification.
 */
const CLE = '690d17be44698d4de7e98c7d70664e38047df5f0';

header('Content-Type: text/plain; charset=utf-8');

if (!hash_equals(CLE, (string)($_GET['cle'] ?? ''))) {
  http_response_code(403);
  echo "Interdit.\n";
  exit;
}

require_once __DIR__ . '/bot/newsletter.php';
require_once __DIR__ . '/bot/seo.php';

$root = __DIR__;
$raw = @file_get_contents("$root/src/index.html");
if ($raw === false) { http_response_code(500); echo "src/index.html introuvable\n"; exit; }

$seo = tb_seo_data("$root/src/index.html", "$root/cache/seo-data.json");
if (!$seo) { http_response_code(500); echo "Données du site illisibles (cache/seo-data.json)\n"; exit; }

$num = tb_newsletter_build($raw, $seo);

$cfg = tb_newsletter_config();
if (!$cfg) { http_response_code(500); echo "Config absente ou incomplète : ~/newsletter/brevo.json\n"; exit; }

$line = tb_newsletter_run_weekly($root, $num, $cfg, 'web');
echo $line;
http_response_code(strpos($line, 'ÉCHEC') !== false ? 500 : 200);
