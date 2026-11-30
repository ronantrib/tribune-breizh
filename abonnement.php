<?php
/*
 * Tribune Breizh · point d'entrée public de l'inscription à la newsletter.
 * Reçu par le formulaire ajouté à la page d'accueil (bot/newsletter.php : tb_newsletter_form()).
 * Toute la logique est dans bot/newsletter.php (jamais servi directement : voir .htaccess).
 */
require_once __DIR__ . '/bot/newsletter.php';
header('Content-Type: application/json; charset=utf-8');

$raw = file_get_contents('php://input');
$in = json_decode((string)$raw, true);
if (!is_array($in)) $in = $_POST;   // repli : formulaire classique sans JavaScript

$email = trim((string)($in['email'] ?? ''));
$honeypot = trim((string)($in['site'] ?? ''));   // champ caché : un robot le remplit, une personne non

if ($honeypot !== '') { echo json_encode(['ok' => true]); exit; }   // on ne dit rien au robot, mais on n'inscrit personne

$cfg = tb_newsletter_config();
if (!$cfg) { http_response_code(503); echo json_encode(['ok' => false, 'error' => "L'inscription n'est pas encore activée."]); exit; }

$r = tb_newsletter_subscribe($email, $cfg);
if (!$r['ok']) http_response_code(400);
echo json_encode($r);
