<?php
/*
 * Tribune Breizh · garde d'espacement : pas de nouveau post sur un réseau moins de 90 minutes après le précédent.
 * Chargé par publish.php (Instagram) et utilisé aussi par facebook.php (Facebook) ; chaque réseau a son propre historique
 * (done.json pour Instagram, fb_done.json pour Facebook). Valable pour tous les posts du fil, urgents compris ; les stories ont leur propre garde de 25 minutes entre elles (voir plus bas).
 *
 * Un post qui doit attendre n'est pas abandonné et ne compte pas comme un essai : il repart au premier passage du cron
 * (toutes les 10 minutes) où les 90 minutes sont écoulées. S'il attend au point de dépasser la fenêtre de retard (6 h après
 * son heure), il est abandonné comme les autres. Les posts attendent dans l'ordre de leur heure.
 * Un statut « à vérifier » compte comme une publication : on ne sait pas s'il est parti, mieux vaut espacer.
 */

const GARDE = 90 * 60;

/* Stories (décision de Ronan, 11 novembre 2026) : la garde de 90 minutes ne vaut qu'entre posts du fil (feed, carrousel, reel).
 * Une story ne bloque pas le fil et n'est pas bloquée par lui ; deux stories s'espacent seulement de 25 minutes. */
const GARDE_STORY = 25 * 60;

/* Une entrée de l'historique est une story si elle porte type=story (enregistré depuis le 11 novembre), ou, pour les anciennes, « story » dans son id. */
function tb_is_story($id, $d) { return ($d['type'] ?? '') === 'story' || (!isset($d['type']) && stripos((string)$id, 'story') !== false); }

/* Heure (timestamp) de la dernière publication d'un réseau d'après son historique, 0 s'il n'y en a pas.
 * $story = true : on ne regarde que les stories ; false : on ne regarde que le reste (les stories sont ignorées). */
function tb_last_pub($D, $story = false) {
  $t = 0;
  foreach ($D as $id => $d) {
    if (tb_is_story($id, $d) !== $story) continue;
    if (in_array($d['status'] ?? '', ['publié', 'à vérifier'], true)) $t = max($t, (int)strtotime($d['time'] ?? ''));
  }
  return $t;
}

/* Secondes à attendre avant de pouvoir publier sur ce réseau (0 = c'est possible tout de suite).
 * $story = true pour une story (écart de 25 min avec la dernière story), false pour le reste (90 min avec le dernier post du fil). */
function tb_garde_wait($D, $now, $story = false) {
  $last = tb_last_pub($D, $story); $g = $story ? GARDE_STORY : GARDE;
  return ($last && $now - $last < $g) ? $g - ($now - $last) : 0;
}

/*
 * Plafond d'un post du fil par jour (décision de Ronan, 7 décembre 2026) : la portée des posts Instagram s'était effondrée
 * et le compte perdait des abonnés après être passé à 2 posts du fil (feed/carrousel/reel) par jour. Les stories ne sont
 * pas concernées (leur propre garde de 25 minutes suffit, et plusieurs tâches en dépendent pour animer les jours creux).
 *
 * 13 décembre 2026 : deux posts du fil le vendredi (Reel programme et Bretons hors foot) et le dimanche (récap et foot amateur
 * du soir). Jour ISO (5 = vendredi, 7 = dimanche). Un exploit (tb_est_exploit) part en plus, un par jour au maximum.
 */
const FEED_PAR_JOUR = 1;
const FEED_PAR_JOUR_EXCEPTIONS = [5 => 2, 7 => 2];
function tb_feed_max($now) { return FEED_PAR_JOUR_EXCEPTIONS[(int)date('N', $now)] ?? FEED_PAR_JOUR; }

/* Nombre de posts du fil déjà publiés ce jour civil (Europe/Paris) d'après l'historique. */
function tb_feed_today_count($D, $day) {
  $n = 0;
  foreach ($D as $id => $d) {
    if (tb_is_story($id, $d) || !empty($d['exploit'])) continue;   // l'exploit part en plus du quota
    if (in_array($d['status'] ?? '', ['publié', 'à vérifier'], true) && substr((string)($d['time'] ?? ''), 0, 10) === $day) $n++;
  }
  return $n;
}

/*
 * Rendez-vous fixes (demande de Ronan, 13 décembre 2026) : chaque jour, le post du fil Instagram revient au rendez-vous
 * du jour (vendredi et dimanche, deux rendez-vous). Un autre post du fil attend si ce rendez-vous est dans la file (ni annulé ni abandonné), ou s'il n'est pas encore
 * HEURE_LIMITE (le temps que la tâche le programme). Passé cette heure sans rendez-vous, les autres posts peuvent partir.
 * Exception : un post portant "prioritaire": true (évènement ponctuel) passe devant le rendez-vous.
 * Jour ISO (1 = lundi) => motif de l'identifiant.
 */
const RENDEZ_VOUS = [
  1 => '/-weekend$/',          // résultats du week-end
  2 => '/-feminin$/',          // Les Bretonnes
  3 => '/-(quiz|saviez)$/',    // quiz du mercredi
  4 => '/-club-/',             // club du jour
  5 => '/-(hors-foot|reel-programme)$/',   // les Bretons hors foot et le Reel programme
  6 => '/-pronostic$/',        // pronostic du week-end
  7 => '/-(libre|amateur)$/',  // le récap du dimanche et le foot amateur du soir
];
const HEURE_LIMITE = '11:00';

/* true si le post du fil $p doit laisser le créneau du jour ($now) à un autre. */
function tb_jour_reserve($p, $posts, $D, $now) {
  $day = date('Y-m-d', $now); $motif = RENDEZ_VOUS[(int)date('N', $now)];
  $rdv = false; $prio = false;
  foreach ($posts as $q) {
    $id = (string)($q['id'] ?? '');
    if (!empty($q['cancel']) || in_array($q['type'] ?? 'feed', ['story', 'facebook'], true)) continue;
    if (substr((string)($q['at'] ?? ''), 0, 10) !== $day || ($D[$id]['status'] ?? '') === 'abandonné') continue;
    if (!empty($q['prioritaire'])) $prio = true;
    if (preg_match($motif, $id)) $rdv = true;
  }
  if (!empty($p['prioritaire'])) return false;
  if ($prio) return true;
  if (preg_match($motif, (string)($p['id'] ?? ''))) return false;
  return $rdv || date('H:i', $now) < HEURE_LIMITE;
}

/*
 * Anti quasi-doublon (décision de Ronan, 7 décembre 2026) : certaines tâches reprenaient presque mot pour mot un récapitulatif
 * déjà publié quelques jours plus tôt (ex. classements inchangés), ce qui lassait les abonnés. On neutralise les chiffres, les
 * hashtags et l'appel à l'action avant de comparer : un post dont le texte restant ressemble à plus de 70 % à un post du fil
 * publié dans les 10 derniers jours est considéré comme un quasi-doublon.
 */
const DOUBLON_FENETRE_JOURS = 10;
const DOUBLON_SEUIL = 70;

function tb_caption_signature($caption) {
  $c = mb_strtolower((string)$caption);
  $c = preg_replace('/[0-9]+/', '#', $c);                 // scores, classements, dates : neutralisés
  $c = preg_replace('/#[\p{L}\p{N}_]+/u', '', $c);        // hashtags retirés
  $c = preg_replace('/@[\p{L}\p{N}_.]+/u', '', $c);       // mentions de comptes retirées
  $c = preg_replace('/tout le d[ée]tail.*$/us', '', $c);  // appel à l'action final retiré
  $c = preg_replace('/\s+/u', ' ', trim($c));
  return $c;
}

/* true si $caption ressemble de trop près à un post du fil publié dans les DOUBLON_FENETRE_JOURS derniers jours. */
function tb_is_near_duplicate($caption, $D, $now) {
  $sig = tb_caption_signature((string)$caption);
  if (mb_strlen($sig) < 20) return false;   // texte trop court pour une comparaison fiable
  foreach ($D as $id => $d) {
    if (tb_is_story($id, $d)) continue;
    if (($d['status'] ?? '') !== 'publié' || empty($d['caption_sig'])) continue;
    if ($now - (int)strtotime($d['time'] ?? '') > DOUBLON_FENETRE_JOURS * 86400) continue;
    similar_text($sig, $d['caption_sig'], $pct);
    if ($pct >= DOUBLON_SEUIL) return true;
  }
  return false;
}

/* Posts triés par heure de publication (celle du champ facebook pour Facebook si $fb), sans changer la file elle-même. */
function tb_by_time($posts, $fb = false) {
  usort($posts, function ($a, $b) use ($fb) {
    $ta = strtotime(($fb ? ($a['facebook']['at'] ?? null) : null) ?? ($a['at'] ?? '')) ?: 0;
    $tb = strtotime(($fb ? ($b['facebook']['at'] ?? null) : null) ?? ($b['at'] ?? '')) ?: 0;
    return $ta <=> $tb;
  });
  return $posts;
}

/*
 * Route du Rhum sur Facebook (règle du 4 novembre 2026) : pendant la course, le post « -rhum » du jour (visuel « rhum ») est repris
 * automatiquement sur Facebook, en plus du post Facebook habituel (la garde de 90 minutes les espace). Le message vient de la légende
 * Instagram du post au moment de publier (donc de la légende mise à jour le soir), sans la ligne « lien en bio » ni les hashtags,
 * avec 2 hashtags Facebook. Un post qui a déjà un champ « facebook » (même annulé) n'est pas touché. Appliqué dès le 5 novembre
 * (les posts d'avant ne sont pas rattrapés), jusqu'au 30 novembre 2026. Appelé par publish.php juste après la lecture de la file.
 */
function tb_fb_auto($Q) {
  foreach ($Q['posts'] ?? [] as $k => $p) {
    $id = (string)($p['id'] ?? ''); $at = substr((string)($p['at'] ?? ''), 0, 10);
    if (!preg_match('/-rhum$/', $id) || isset($p['facebook']) || !empty($p['cancel'])) continue;
    if (($p['type'] ?? 'feed') === 'story' || !in_array('rhum', (array)($p['visuels'] ?? []), true)) continue;
    if ($at < '2026-11-05' || $at > '2026-11-30') continue;
    $lines = [];
    foreach (preg_split('/\R/u', trim((string)($p['caption'] ?? ''))) as $l) {
      $l = trim($l);
      if ($l === '' || stripos($l, 'lien en bio') !== false || preg_match('/^(#\S+\s*)+$/u', $l)) continue;
      $lines[] = $l;
    }
    if (!$lines) continue;
    $Q['posts'][$k]['facebook'] = [
      'message' => implode("\n", $lines) . "\n\n#TribuneBreizh #RouteDuRhum2026",
      'link' => 'https://breizh.tribuneouest.fr/evenement/route-du-rhum-2026',
      'image' => 'first',
    ];
  }
  return $Q;
}

/*
 * Exploit (13 décembre 2026) : post du fil préparé par les vérifications ou l'actu éclair (identifiant -urgent-, -actu- ou
 * -soir-HHMM, ou -exploit) dont une carte est intitulée « Exploit… » ou qui est repris sur Facebook. Il part en plus du
 * rendez-vous du jour et du quota, un par jour au maximum ; la garde de 90 minutes reste appliquée.
 */
function tb_est_exploit($p) {
  if (($p['type'] ?? 'feed') === 'story') return false;
  if (!preg_match('/-((urgent|actu|soir)-\d{4}|exploit)$/', (string)($p['id'] ?? ''))) return false;
  if (!empty($p['facebook'])) return true;
  foreach ((array)($p['cards'] ?? []) as $c) if (stripos((string)($c['kicker'] ?? ''), 'Exploit') === 0) return true;
  return false;
}
function tb_exploit_deja($D, $day) {
  foreach ($D as $d) if (!empty($d['exploit']) && in_array($d['status'] ?? '', ['publié', 'à vérifier'], true) && substr((string)($d['time'] ?? ''), 0, 10) === $day) return true;
  return false;
}

/*
 * L'affiche du mercredi part en story (13 décembre 2026), le quiz gardant le post du fil. Le match et le face-à-face deviennent
 * deux stories envoyées à la suite. Même règle pour le face-à-face d'avant-derby (-face), la veille tombant souvent un jour pris.
 * Appelé par publish.php juste après la lecture de la file (queue.json n'est pas réécrit).
 */
function tb_affiche_en_story($Q, $D) {
  $out = [];
  foreach ($Q['posts'] ?? [] as $p) {
    $id = (string)($p['id'] ?? ''); $type = $p['type'] ?? 'feed'; $d = $D[$id] ?? [];
    $dejaFil = in_array($d['status'] ?? '', ['publié', 'à vérifier'], true) && ($d['type'] ?? '') !== 'story';
    if (!preg_match('/-(affiche|face)$/', $id) || in_array($type, ['story', 'facebook'], true) || $dejaFil) { $out[] = $p; continue; }
    $p['type'] = 'story';
    $vis = array_values((array)($p['visuels'] ?? []));
    if (count($vis) < 2) { $out[] = $p; continue; }
    foreach ($vis as $k => $v) {
      $q = $p; $q['visuels'] = [$v];
      if ($k > 0) { $q['id'] = "$id-" . ($k + 1); $q['sans_garde'] = true; unset($q['facebook']); }
      $out[] = $q;
    }
  }
  $Q['posts'] = $out;
  return $Q;
}
