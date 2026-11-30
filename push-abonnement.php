<?php
/*
 * Tribune Breizh · point d'entrée public des notifications push (clubs favoris).
 * Reçu par le service worker / la page (src/index.html), à chaque changement de club favori ou d'abonnement.
 * Toute la logique est dans bot/push.php (jamais servi directement : voir .htaccess).
 *
 * Corps JSON attendu :
 *   {"subscription": <PushSubscription.toJSON()>, "clubs": ["rennes", "brest", …]}   pour (ré)abonner avec la liste de clubs à suivre
 *   {"unsubscribe": <PushSubscription.toJSON()>}                                      pour se désabonner complètement
 * Un tableau "clubs" vide revient à se désabonner (rien à suivre).
 */
require_once __DIR__ . '/bot/push.php';
header('Content-Type: application/json; charset=utf-8');

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'JSON invalide']); exit; }

$file = __DIR__ . '/cache/push-subscriptions.json';

if (isset($in['unsubscribe']['endpoint'])) {
  tb_push_unsubscribe((string)$in['unsubscribe']['endpoint'], $file);
  echo json_encode(['ok' => true]);
  exit;
}

$sub = $in['subscription'] ?? null;
$clubs = is_array($in['clubs'] ?? null) ? $in['clubs'] : [];
if (!is_array($sub)) { http_response_code(400); echo json_encode(['ok' => false, 'error' => "Abonnement ('subscription') manquant"]); exit; }

if (!tb_push_public_key()) { http_response_code(503); echo json_encode(['ok' => false, 'error' => "Les notifications ne sont pas encore activées."]); exit; }

$ok = tb_push_subscribe($sub, $clubs, $file);
if (!$ok) http_response_code(400);
echo json_encode(['ok' => $ok]);
