<?php
/*
 * Tribune Breizh · déclenchement du numéro hebdomadaire de la newsletter par requête web.
 *
 * Pourquoi ce fichier (ajouté le 15 décembre 2026) : la commande "php bot/newsletter.php cron" (voir
 * README, section Newsletter) est censée être branchée sur une tâche cron hebdomadaire côté cPanel
 * (Tâches Cron), mais le numéro du lundi ne s'est pas créé malgré une tâche existante — vraisemblablement
 * un souci de paramétrage côté serveur (par exemple un binaire PHP de cron plus ancien que celui du site,
 * incompatible avec certaines fonctions utilisées par bot/seo.php). Ce fichier fait exactement la même
 * chose que la commande CLI "cron", mais via une simple requête HTTP sur ce point d'entrée, servie par le
 * même PHP (version du site) que le reste des pages — donc indépendante de la configuration du cron cPanel.
 * Un appel hebdomadaire est fait depuis une tâche planifiée Claude (voir le dépôt / l'historique des tâches).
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

$r = tb_newsletter_create_draft($num['subject'], $num['html'], $cfg);
@mkdir("$root/cache", 0755, true);
if ($r['ok'] && $cfg['auto_send']) {
  $s = tb_newsletter_send_now((int)$r['id'], $cfg);
  $status = $s['ok'] ? "envoyée (id {$r['id']})" : "créée (id {$r['id']}) mais ÉCHEC d'envoi : {$s['error']}";
} else {
  $status = $r['ok'] ? "brouillon créé (id {$r['id']})" : "ÉCHEC : {$r['error']}";
}
$line = gmdate('c') . ' [web] ' . $status . " : {$num['subject']}\n";
@file_put_contents("$root/cache/newsletter.log", $line, FILE_APPEND | LOCK_EX);
echo $line;
http_response_code($r['ok'] ? 200 : 500);
