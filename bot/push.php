<?php
/*
 * Tribune Breizh · notifications push pour les clubs favoris.
 *
 * Aucune dépendance externe (même principe que bot/newsletter.php) : le chiffrement Web Push (aes128gcm, RFC 8291 +
 * RFC 8188) et le jeton d'identification VAPID (RFC 8292, ES256) sont faits à la main avec ext-openssl et ext-curl.
 * Validé par comparaison croisée avec la bibliothèque Python http_ece (déchiffrement indépendant du chiffrement PHP).
 *
 * Secret, HORS DE CE DÉPÔT (jamais dans GitHub), même principe que ~/newsletter/brevo.json :
 *   ~/push/vapid.json : {"private_pem":"-----BEGIN PRIVATE KEY-----…","public_raw":"BO93…(base64url, 65 octets)","subject":"mailto:contact@tribuneouest.fr"}
 *   Fabriqué une seule fois avec : php bot/push.php vapid-init
 *   La clé publique (public_raw) doit être recopiée dans ~/push/vapid.json ET utilisée telle quelle côté navigateur
 *   (applicationServerKey de pushManager.subscribe()) : les deux doivent toujours correspondre à la même paire de clés.
 * Sans ce fichier, les notifications sont silencieusement désactivées (pas d'exception fatale, pas de clé publique
 * exposée aux pages : bot/build.php et bot/seo.php n'ajoutent le <meta name="tb-vapid-key"> que si la clé existe).
 *
 * Abonnements (hors Git) : cache/push-subscriptions.json — tableau de {endpoint, p256dh, auth, clubs:[id, …]}.
 * Point d'entrée public (racine, seul moyen d'écrire ici : bot/ n'est jamais servi) : push-abonnement.php.
 *
 * Commandes (terminal cPanel, dans le dossier du dépôt) :
 *   php bot/push.php vapid-init   fabrique la paire de clés VAPID si ~/push/vapid.json n'existe pas encore, affiche la clé publique
 *   php bot/push.php subs         affiche le nombre d'abonnements et, pour chaque club, le nombre d'abonnés
 *   php bot/push.php test <id>    envoie une notification d'essai à tous les abonnés du club <id> (voir ALLCLUBS pour les id)
 */

const TB_PUSH_SUBS_LIMIT = 2000;   // abonnements gardés au plus (les plus anciens sont retirés en premier au-delà)

/** Base64url (RFC 4648 §5, sans remplissage), tel qu'utilisé partout dans Web Push. */
function tb_push_b64u_encode(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
function tb_push_b64u_decode(string $s): string|false {
  $s = strtr($s, '-_', '+/');
  $pad = strlen($s) % 4;
  if ($pad) $s .= str_repeat('=', 4 - $pad);
  return base64_decode($s, true);
}

/** Chemin du secret VAPID, hors du dépôt (même logique que tb_newsletter_config()). */
function tb_push_home(): ?string {
  return getenv('HOME') ?: (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? null) : null);
}

/** Config VAPID (clé privée PEM, clé publique brute, identité), ou null si absente/invalide. */
function tb_push_vapid_config(): ?array {
  $home = tb_push_home();
  if (!$home) return null;
  $file = rtrim($home, '/') . '/push/vapid.json';
  if (!is_file($file)) return null;
  $c = json_decode((string)file_get_contents($file), true);
  if (!is_array($c) || empty($c['private_pem']) || empty($c['public_raw'])) return null;
  $c['subject'] = $c['subject'] ?? 'mailto:contact@tribuneouest.fr';
  return $c;
}

/** Clé publique VAPID (base64url), pour le <meta> ajouté aux pages ; null si les notifications ne sont pas configurées. */
function tb_push_public_key(): ?string {
  $c = tb_push_vapid_config();
  return $c ? (string)$c['public_raw'] : null;
}

/** Point non compressé brut (65 octets) depuis les détails d'une clé EC (openssl_pkey_get_details). */
function tb_push_ec_raw(array $details): string {
  $x = str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
  $y = str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
  return "\x04" . $x . $y;
}

/** Ressource de clé publique EC (P-256) à partir d'un point non compressé brut (65 octets) : voir ec_pub_from_raw du test. */
function tb_push_ec_pub_from_raw(string $raw): \OpenSSLAsymmetricKey {
  $prefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
  $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($prefix . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n";
  $k = openssl_pkey_get_public($pem);
  if ($k === false) throw new Exception('clé publique EC illisible : ' . openssl_error_string());
  return $k;
}

function tb_push_hkdf_extract(string $salt, string $ikm): string { return hash_hmac('sha256', $ikm, $salt, true); }
function tb_push_hkdf_expand(string $prk, string $info, int $len): string { return substr(hash_hmac('sha256', $info . "\x01", $prk, true), 0, $len); }

/**
 * Chiffre $plaintext pour un abonné (p256dh/auth base64url, tels que fournis par PushSubscription.toJSON().keys).
 * RFC 8291 (dérivation IKM à partir de l'ECDH, salée par le secret d'authentification) + RFC 8188 (contenu aes128gcm,
 * un seul enregistrement). Renvoie le corps binaire complet (en-tête + texte chiffré), prêt à poster à l'endpoint.
 */
function tb_push_encrypt(string $plaintext, string $p256dhB64, string $authB64): string {
  $uaPubRaw = tb_push_b64u_decode($p256dhB64);
  $authSecret = tb_push_b64u_decode($authB64);
  if ($uaPubRaw === false || strlen($uaPubRaw) !== 65 || $uaPubRaw[0] !== "\x04") throw new Exception('p256dh invalide');
  if ($authSecret === false || strlen($authSecret) !== 16) throw new Exception('auth invalide');

  $eph = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
  if ($eph === false) throw new Exception('clé éphémère impossible : ' . openssl_error_string());
  $asPubRaw = tb_push_ec_raw(openssl_pkey_get_details($eph));

  $sharedSecret = openssl_pkey_derive(tb_push_ec_pub_from_raw($uaPubRaw), $eph, 32);
  if ($sharedSecret === false) throw new Exception('ECDH impossible : ' . openssl_error_string());

  $context = "WebPush: info\x00" . $uaPubRaw . $asPubRaw;
  $ikm = tb_push_hkdf_expand(tb_push_hkdf_extract($authSecret, $sharedSecret), $context, 32);

  $salt = random_bytes(16);
  $prk = tb_push_hkdf_extract($salt, $ikm);
  $cek = tb_push_hkdf_expand($prk, "Content-Encoding: aes128gcm\x00", 16);
  $nonce = tb_push_hkdf_expand($prk, "Content-Encoding: nonce\x00", 12);

  $tag = '';
  $cipher = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
  if ($cipher === false) throw new Exception('chiffrement AES-GCM impossible : ' . openssl_error_string());

  $header = $salt . pack('N', 4096) . chr(strlen($asPubRaw)) . $asPubRaw;
  return $header . $cipher . $tag;
}

/** r||s brut (64 octets, P-256) depuis une signature ECDSA au format DER (SEQUENCE { INTEGER r, INTEGER s }). */
function tb_push_der_to_raw_rs(string $der): string {
  $pos = 0;
  $len = strlen($der);
  $readLen = function () use ($der, &$pos, $len): int {
    if ($pos >= $len) throw new Exception('DER tronqué');
    $l = ord($der[$pos++]);
    if ($l & 0x80) { $n = $l & 0x7f; $l = 0; for ($i = 0; $i < $n; $i++) $l = ($l << 8) | ord($der[$pos++]); }
    return $l;
  };
  if (ord($der[$pos++]) !== 0x30) throw new Exception('DER invalide (SEQUENCE attendue)');
  $readLen();
  $readInt = function () use ($der, &$pos, $readLen): string {
    if (ord($der[$pos++]) !== 0x02) throw new Exception('DER invalide (INTEGER attendue)');
    $l = $readLen();
    $v = ltrim(substr($der, $pos, $l), "\x00");
    $pos += $l;
    return str_pad($v, 32, "\x00", STR_PAD_LEFT);
  };
  return $readInt() . $readInt();
}

/** Jeton VAPID (ES256) pour l'audience (origine) de l'endpoint de push. */
function tb_push_vapid_jwt(string $aud, array $vapid): string {
  $priv = openssl_pkey_get_private($vapid['private_pem']);
  if ($priv === false) throw new Exception('clé privée VAPID illisible : ' . openssl_error_string());
  $header = tb_push_b64u_encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
  $payload = tb_push_b64u_encode(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $vapid['subject']]));
  $signingInput = "$header.$payload";
  $der = '';
  if (!openssl_sign($signingInput, $der, $priv, OPENSSL_ALGO_SHA256)) throw new Exception('signature VAPID impossible : ' . openssl_error_string());
  return $signingInput . '.' . tb_push_b64u_encode(tb_push_der_to_raw_rs($der));
}

/**
 * Envoie une notification à un abonné. Renvoie 'ok', 'gone' (abonnement mort : 404/410, à retirer) ou 'erreur'.
 * $payload : tableau encodé en JSON, lu par sw.js (title, body, url, tag).
 */
function tb_push_send(string $endpoint, string $p256dh, string $auth, array $payload, array $vapid): string {
  $aud = (($u = parse_url($endpoint)) && isset($u['scheme'], $u['host'])) ? $u['scheme'] . '://' . $u['host'] : '';
  if ($aud === '') return 'erreur';
  try {
    $body = tb_push_encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE), $p256dh, $auth);
    $jwt = tb_push_vapid_jwt($aud, $vapid);
  } catch (Throwable $e) {
    if (function_exists('tb_alerte')) tb_alerte('Push : ' . $e->getMessage());
    return 'erreur';
  }
  $ch = curl_init($endpoint);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => [
      'Content-Type: application/octet-stream',
      'Content-Encoding: aes128gcm',
      'TTL: 86400',
      'Urgency: normal',
      'Authorization: vapid t=' . $jwt . ', k=' . $vapid['public_raw'],
    ],
  ]);
  curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);
  if ($code >= 200 && $code < 300) return 'ok';
  if ($code === 404 || $code === 410) return 'gone';
  if (function_exists('tb_alerte')) tb_alerte("Push : échec HTTP $code vers $aud" . ($err ? " ($err)" : ''));
  return 'erreur';
}

/** Abonnements actuels (lecture simple, sans verrou : voir tb_push_save_subscriptions pour l'écriture atomique). */
function tb_push_load_subscriptions(string $file): array {
  $s = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
  return is_array($s) ? $s : [];
}

function tb_push_save_subscriptions(array $subs, string $file): void {
  @mkdir(dirname($file), 0755, true);
  if (count($subs) > TB_PUSH_SUBS_LIMIT) $subs = array_slice($subs, -TB_PUSH_SUBS_LIMIT);
  $tmp = $file . '.' . getmypid() . '.tmp';
  if (@file_put_contents($tmp, json_encode(array_values($subs), JSON_UNESCAPED_UNICODE)) === false || !@rename($tmp, $file)) @unlink($tmp);
}

/** Enregistre ou met à jour un abonnement (identifié par son endpoint) avec la liste de clubs (id ALLCLUBS) à suivre. */
function tb_push_subscribe(array $sub, array $clubs, string $file): bool {
  $endpoint = (string)($sub['endpoint'] ?? '');
  $p256dh = (string)($sub['keys']['p256dh'] ?? '');
  $auth = (string)($sub['keys']['auth'] ?? '');
  if ($endpoint === '' || $p256dh === '' || $auth === '' || !preg_match('#^https://#', $endpoint)) return false;
  $clubs = array_values(array_unique(array_filter(array_map('strval', $clubs))));
  $subs = tb_push_load_subscriptions($file);
  $found = false;
  foreach ($subs as &$s) {
    if (($s['endpoint'] ?? '') === $endpoint) { $s = ['endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth, 'clubs' => $clubs]; $found = true; break; }
  }
  unset($s);
  if (!$found) {
    if (!$clubs) return true;   // rien à suivre : pas la peine d'enregistrer un abonnement vide
    $subs[] = ['endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth, 'clubs' => $clubs];
  }
  tb_push_save_subscriptions($subs, $file);
  return true;
}

/** Retire un abonnement (désinscription explicite depuis le navigateur, ou endpoint mort détecté à l'envoi). */
function tb_push_unsubscribe(string $endpoint, string $file): void {
  $subs = array_values(array_filter(tb_push_load_subscriptions($file), fn($s) => ($s['endpoint'] ?? '') !== $endpoint));
  tb_push_save_subscriptions($subs, $file);
}

/** Envoie $payload à tous les abonnés d'un club (id ALLCLUBS) ; retire au passage les abonnements morts. */
function tb_push_notify_club(string $clubId, array $payload, string $file): int {
  $vapid = tb_push_vapid_config();
  if (!$vapid) return 0;
  $subs = tb_push_load_subscriptions($file);
  $sent = 0;
  $dead = [];
  foreach ($subs as $i => $s) {
    if (!in_array($clubId, $s['clubs'] ?? [], true)) continue;
    $r = tb_push_send($s['endpoint'], $s['p256dh'], $s['auth'], $payload, $vapid);
    if ($r === 'ok') $sent++;
    if ($r === 'gone') $dead[] = $i;
  }
  if ($dead) tb_push_save_subscriptions(array_values(array_diff_key($subs, array_flip($dead))), $file);
  return $sent;
}

/**
 * Compare les résultats des clubs avant/après une mise à jour (appelé depuis tb_seo_data()) et notifie les abonnés
 * des clubs dont le dernier résultat a changé (nouveau match ajouté en tête de res[]). $root : racine du dépôt.
 */
function tb_push_check_results(array $oldClubs, array $newClubs, string $root): void {
  if (!tb_push_vapid_config()) return;   // pas configuré : on ne perd pas de temps à comparer
  $byId = [];
  foreach ($oldClubs as $c) if (is_array($c) && !empty($c['id'])) $byId[(string)$c['id']] = $c;
  $slugs = [];
  foreach (tb_seo_clubs(['clubs' => $newClubs]) as $c) $slugs[(string)$c['id']] = $c['url'];
  $file = $root . '/cache/push-subscriptions.json';
  foreach ($newClubs as $c) {
    if (!is_array($c) || empty($c['id']) || empty($c['res'][0])) continue;
    $id = (string)$c['id'];
    $new0 = $c['res'][0];
    $old0 = $byId[$id]['res'][0] ?? null;
    if ($old0 !== null && $new0 === $old0) continue;   // pas de nouveau résultat
    if ($old0 === null && !isset($byId[$id])) continue;   // club inédit : rien à comparer (pas de « nouveau » résultat), on ne notifie pas au hasard
    if (!is_array($new0) || count($new0) < 4) continue;
    [$home, $sh, $sa, $away] = $new0;
    if (!is_numeric($sh) || !is_numeric($sa)) continue;
    $label = (string)($new0[4] ?? '');
    $body = "$home " . (int)$sh . '-' . (int)$sa . " $away" . ($label !== '' ? " · $label" : '');
    $payload = ['title' => (string)$c['n'], 'body' => $body, 'url' => $slugs[$id] ?? '/', 'tag' => "club-$id"];
    tb_push_notify_club($id, $payload, $file);
  }
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
  require_once __DIR__ . '/seo.php';
  require_once __DIR__ . '/build.php';
  $root = dirname(__DIR__);
  $cmd = $argv[1] ?? '';
  if ($cmd === 'vapid-init') {
    $home = tb_push_home();
    if (!$home) { fwrite(STDERR, "Dossier personnel introuvable (HOME)\n"); exit(1); }
    $file = rtrim($home, '/') . '/push/vapid.json';
    if (is_file($file)) { echo "Déjà fabriquée : $file\n"; $cfg = json_decode((string)file_get_contents($file), true); echo "Clé publique : {$cfg['public_raw']}\n"; exit(0); }
    $priv = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if ($priv === false) { fwrite(STDERR, "Génération de clé impossible : " . openssl_error_string() . "\n"); exit(1); }
    openssl_pkey_export($priv, $pem);
    $pub = tb_push_ec_raw(openssl_pkey_get_details($priv));
    @mkdir(dirname($file), 0700, true);
    file_put_contents($file, json_encode(['private_pem' => $pem, 'public_raw' => tb_push_b64u_encode($pub), 'subject' => 'mailto:contact@tribuneouest.fr'], JSON_PRETTY_PRINT));
    @chmod($file, 0600);
    echo "Clés VAPID créées : $file\nClé publique (applicationServerKey) : " . tb_push_b64u_encode($pub) . "\n";
  } elseif ($cmd === 'subs') {
    $subs = tb_push_load_subscriptions("$root/cache/push-subscriptions.json");
    echo count($subs) . " abonnement(s)\n";
    $perClub = [];
    foreach ($subs as $s) foreach ($s['clubs'] ?? [] as $id) $perClub[$id] = ($perClub[$id] ?? 0) + 1;
    arsort($perClub);
    foreach ($perClub as $id => $n) echo "  $id : $n\n";
  } elseif ($cmd === 'test') {
    $id = $argv[2] ?? '';
    if ($id === '') { fwrite(STDERR, "Usage : php bot/push.php test <id-club>\n"); exit(2); }
    $n = tb_push_notify_club($id, ['title' => 'Tribune Breizh', 'body' => 'Notification de test', 'url' => '/', 'tag' => 'test'], "$root/cache/push-subscriptions.json");
    echo "$n notification(s) envoyée(s)\n";
  } else {
    echo "Usage : php bot/push.php vapid-init | subs | test <id-club>\n";
  }
}
