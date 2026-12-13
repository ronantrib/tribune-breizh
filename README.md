# Tribune Breizh

Site autonome de Tribune Breizh, servi sur https://breizh.tribuneouest.fr (hébergement o2switch), avec la publication automatique sur Instagram et Facebook.

Sommaire : [Site et mise à jour](#site-et-mise-à-jour) · [Pages par club, par sport et sitemap](#pages-par-club-par-sport-et-sitemap) · [Liens vers les pages de club](#liens-vers-les-pages-de-club-sur-la-page-daccueil) · [Instagram et Facebook](#instagram-et-facebook) · [Newsletter](#newsletter) · [Page d'attente (terminée)](#page-dattente-terminée)

## Site et mise à jour

La page du site est publiée sur Claude (https://claude.ai/artifact/WXvNyWF5ypo7PuAsgFRJp6), qui reste la source. Elle n'est jamais modifiée à la main ici : elle est réécrite chaque nuit.

- Chaque nuit, la tâche de mise à jour dépose la page publiée sur Claude telle quelle dans `src/index.html` (outil Artifact, `out_dir` = dossier `src` du dépôt), puis la pousse sur GitHub. Les tâches automatiques n'exécutent plus aucun script.
- Chez o2switch, une tâche cron fait `git pull` toutes les 10 minutes dans le dossier du sous-domaine.
- Sur le serveur, `gate.php` fabrique la page du site à partir de `src/index.html` (fonction de `bot/build.php`) et la garde dans `cache/` (ignoré par Git, inaccessible depuis le web). `bot/build.php` y ajoute ce que la page n'a pas : polices hébergées, mesure d'audience, bloc de liens SEO en bas de page et liens vers les pages de club.
- `index.html` à la racine n'est plus qu'une page de secours, générée à la main par `build.py` (`python3 build.py page_artifact.html`).
- Fichiers fixes : `mentions-legales.html`, `robots.txt`, `.htaccess`.

## Pages par club, par sport et sitemap

Pour le référencement, chaque club et chaque sport a sa propre adresse, fabriquée sur le serveur à partir des données de `src/index.html` :
- `/club/NOM-DU-CLUB` (ex. `/club/stade-rennais`) : résumé, derniers résultats, prochains matchs, classement avec le club surligné, fiche, données structurées schema.org (`SportsTeam`). L'ancienne forme avec l'identifiant (`/club/rennes`) redirige en 301 vers l'adresse définitive.
- `/sport/NOM-DU-SPORT` (ex. `/sport/football`) : récit du jour, clubs bretons, résultats, agenda, classements (`CollectionPage`).
- `/sport/foot-amateur` : page du foot amateur (Coupe de France, National 1 et 2, petits poucets, foot régional R1 et R2). Ses données ne sont pas dans `DATA` : `bot/seo.php` les rassemble depuis les constantes `AMATEUR`, `POUCETS`, `R1` et `R2A` à `R2D` et depuis les gabarits `renderAmateur()` et `renderRegional()` (récit, notes des classements, calendrier de la Coupe, libellés de journée). Chaque morceau est facultatif : s'il n'est plus lisible après un changement de la page, il est simplement omis ; si `AMATEUR` disparaît, la page n'est plus publiée.
- **Foot amateur féminin** (Coupe de France féminine, Régional 1 et Régional 2 féminins) : section « Le foot amateur féminin » en bas de l'onglet Foot amateur de la page, sur le même principe que le foot régional masculin. Constantes `CDFF` (Coupe de France féminine, clubs bretons), `R1F` (groupe unique de 10 clubs), `R2FA` et `R2FB`, gabarit `renderAmateurF()` ; sources Le Télégramme Live (pages `foot-feminin/regional-1-feminin`, `regional-2-feminine-groupe-a` et `-groupe-b`, à lire avec plusieurs ancres : `#direct` donne la journée la plus récente de R1F) et Ouest-France Foot amateur pour la Coupe. Une note intégrée à la page (« NOTE POUR LES MISES À JOUR ») décrit le rafraîchissement du lundi. Elle a sa propre page SEO, `/sport/foot-amateur-feminin` (`tb_seo_amateur_f()` et `tb_seo_amateur_f_page()` dans `bot/seo.php`, qui lisent `CDFF`, `R1F`, `R2FA`, `R2FB` et le gabarit `renderAmateurF()` : garder les appels `tF({name:…, head:…, rows:…, note:…})` sous cette forme) ; elle figure dans le menu des sports et dans `sitemap.xml`. La page `/sport/foot-amateur` reste celle des hommes.
- `/evenement/route-du-rhum-2026` : page de l'événement (récit, classement des Bretons, départ, flottes, skippers par classe, sources, données schema.org `SportsEvent`), fabriquée depuis la constante `RHUM` et le gabarit `renderVoile()`. Il n'y a volontairement pas de page `/sport/voile` : tout le contenu voile est la course. L'adresse porte l'année du départ : une prochaine édition aura sa propre page.
  **Archive** : à chaque mise à jour du site, une copie de l'événement est écrite dans `archive/` (ignoré par Git, jamais servi : 404). Si la mise à jour de nuit retire le Rhum de la page, la page d'événement reste en ligne avec un bandeau « Archive » et le dernier pointage, et passe en mise à jour annuelle dans le sitemap. Pour la retirer un jour : supprimer `archive/route-du-rhum-2026.json` sur le serveur. L'archive n'est que sur le serveur : si le serveur est refait, elle est perdue (copier alors `archive/` à part).
- Les récits des pages sport portent l'étiquette « Résumé IA », comme sur la page d'accueil.
- `/sitemap.xml` : généré à la volée avec toutes ces pages, sauf les mentions légales (page `noindex`, volontairement absente) (le fichier fixe `sitemap.xml` a été supprimé). La date de mise à jour vient de `version.txt`.
- En bas de la page d'accueil, un bloc de liens vers toutes ces pages (ajouté par `bot/build.php`, donc par `gate.php`, pas par `build.py`).
  Les clubs de Loire-Atlantique (`hist:true`) n'y sont visibles que si le mode « Bretagne historique » est activé (même réglage `tb-hist` que la page) ; leurs pages et le sitemap restent publics.
  Sur les pages `/sport/…`, ces clubs et les classements marqués `hist:true` (ex. volley, Ligue A) suivent le même réglage : masqués par défaut, affichés si `tb-hist` vaut `1` dans le navigateur (le réglage se change avec le bouton de la page d'accueil).
  Même règle pour la liste « Autres clubs de… » des pages `/club/…`, sauf sur la page d'un club de Loire-Atlantique, où ces clubs restent visibles.

Fichiers : `pages.php` (routeur appelé par les règles de `.htaccess`), `bot/seo.php` (lecture des données, gabarits, sitemap). Rien à faire à la main :
une nouvelle page apparaît dès qu'un club ou un sport entre dans `ALLCLUBS` ou `DATA`. Les données sont gardées dans `cache/seo-data.json` (ignoré par Git) et relues seulement quand la source change.
Si la page publiée change de forme au point que les données ne se lisent plus, l'ancien cache continue d'être servi.
Vérification à la main : `php bot/seo.php` (liste des pages), `php bot/seo.php club stade-rennais`, `php bot/seo.php sitemap`.
Après la mise en ligne : déclarer `https://breizh.tribuneouest.fr/sitemap.xml` dans la Search Console.

## Pages de match, accueil en texte, images de partage (30 novembre 2026)

- `/match/EQUIPE-EQUIPE` : une page par affiche à venir de `AGENDA` marquée mise en avant (6e champ à 1) ou dont la compétition cite « Coupe de France » ou « derby » (`tb_seo_match_page()`). Aucune page pour les clubs du 44, sauf contre un club des 22, 29, 35 ou 56. Une fois le match passé, l'adresse renvoie (302) vers la fiche d'un des clubs suivis, sinon 404. Aucune donnée à saisir.
- Compléments : la constante `MATCHS` de la page (JSON, clé = adresse de l'affiche) ajoute lieu, billetterie, diffusion, présentation, parcours et sources. Elle est remplie par la tâche programmée « Pages des grosses affiches » (mardi et vendredi).
- Accueil : `tb_seo_home_matches()` écrit les derniers résultats et les prochains matchs en texte (lisibles sans JavaScript), dans un bloc replié (`<details>`) qui s'ouvre au toucher.
- Sitemap : la date d'une page club, sport ou match ne change que si son contenu change (`cache/lastmod.json`).
- Images de partage : `og/club-ADRESSE.png` et `og/sport-ADRESSE.png` (fichiers fixes, sans score ni logo) ; sans fichier, `og.png`. Un nouveau club n'a donc que l'image générale tant que la sienne n'est pas ajoutée.
- Noms de clubs : dans les récits des pages sport et les notes des fiches, la première mention d'un club suivi devient un lien (`tb_link_clubs()`).
- Champ facultatif `pres` d'une fiche `ALLCLUBS` : présentation sourcée, affichée sur la page du club.
- Hashtags : à la publication, la dernière ligne est remise dans l'ordre #TribuneBreizh #SportBreton, 5 au plus (`tb_tags_ordre()` dans `bot/publish.php`).

## Confort de lecture de l'accueil (1er décembre 2026)

`bot/ux.php`, ajouté par `bot/build.php` (jamais dans `src/index.html`) : en-tête resserré sur téléphone, « Bretagne historique » en bas de page, Agenda retiré du menu et ouvert par un bouton calendrier à côté de la recherche, trois points clés puis « Lire la suite » pour les résumés, classements et cartes de clubs repliés, raccourcis en tête des longues rubriques, textes et boutons agrandis. Le bandeau de la lettre (`bot/newsletter.php`) n'apparaît qu'à partir de la deuxième visite, après 30 secondes ou un long défilement.

Complément du même jour : sur les fiches (pages `/club/…` et fiche dans l'accueil), les matchs passent avant le texte, replié, et les pages `/club/…` ont un bouton « Suivre ce club » (même mémoire que « Mon club »). Agenda compact avec filtres « Ce week-end » et par sport ; foot amateur filtré par niveau ; invitation à choisir son club en haut de « À la une » ; une fois `RHUM.fin` passée, l'onglet Voile montre d'abord le classement.

## Liens vers les pages de club sur la page d'accueil

`bot/clublinks.php`, appelé par `bot/build.php` (donc par `gate.php`), ajoute à la page d'accueil, au moment de la fabriquer, un lien « Page du club → » au bas de chaque carte club
et rend cliquable le nom des clubs suivis dans les classements (sauf, sur la fiche d'un club, son propre nom) et dans l'agenda ; pas de liens dans les listes de résultats et de prochains matchs (adresse `/club/NOM-DU-CLUB`, calculée comme dans `bot/seo.php`).
Rien n'est modifié dans `src/index.html`, réécrit chaque nuit. Tout ou rien : si un motif de la page n'est plus trouvé, aucun lien n'est ajouté (`php bot/clublinks.php` dit si les liens s'appliquent).

## Instagram et Facebook

### Outils
- `bot/render.js` : `node bot/render.js . /tmp/vis [ids]` dessine les visuels du site en JPEG 1080×1080 (story 1080×1920).
- `bot/queue.py` : ajoute, annule ou nettoie les posts de `insta/queue.json` ; les images vont dans `insta/img/`.
- `bot/publish.php` : lancé par le cron d'o2switch, publie chaque post à son heure via l'API Instagram. Le jeton et l'historique sont dans `~/insta/` sur le serveur, jamais dans ce dépôt. Le dossier `bot/` n'est pas servi sur le web.
- `bot/card.js` : `node bot/card.js carte.json sortie.jpg` met en forme une carte 1080×1350 (titre, texte, petit tableau) aux couleurs du site, pour les posts des jours libres.
- `bot/data.js` : `node bot/data.js` affiche en JSON l'essentiel des données du site (affiche, Rhum, agenda 7 jours, brèves…), pour que la tâche Instagram n'ait pas à lire toute la page.

### Files d'attente sans script côté Claude

Les tâches automatiques n'exécutent plus `bot/*.js` ni `bot/queue.py` (bloqués par le contrôle de sécurité des tâches).
Elles écrivent directement dans `insta/queue.json` des posts décrits par des cartes :
`{"id","at","type","caption","cards":[{…}]}` (voir l'en-tête de `bot/card.php` pour le format des cartes, dont l'affiche de match).
Au moment de publier, `bot/publish.php` dessine les cartes sur le serveur (`bot/card.php`, GD, polices `bot/fonts/`)
dans `insta/gen/` (ignoré par Git), puis les envoie à Instagram. Les posts avec `images` (JPEG déjà prêts) restent possibles.
Aperçu d'un post : `php ~/repositories/tribune-breizh/bot/publish.php apercu ID` dans le terminal de cPanel.

Visuels d'origine du site : un post peut aussi être décrit par `"visuels": ["resultats", "classement"]` (derby, classement,
resultats, resfoot|reshand|resbasket|resrugby|resvolley (résultats du week-end d'un sport : groupes datés des 4 derniers jours de DATA.<sport>.results, hors Bretagne historique ; erreur s'il n'y en a aucun), buteurs, feminin, face, rhum, story ; « feminin » = dernier match de chaque club féminin suivi, champ fem:true de ALLCLUBS). `bot/visuels.php` les redessine à l'identique de l'onglet Visuels, avec les données
de `src/index.html` au moment de publier. Test à la main : `php bot/visuels.php derby /tmp/derby.jpg`.

### Rythme, garde de 90 minutes et mentions

- **Garde** (`bot/garde.php`, utilisée par `publish.php` et `facebook.php`) : aucun nouveau post sur un réseau moins de 90 minutes après le
  précédent, urgents et stories compris. Un post qui attend n'est ni abandonné ni compté comme un essai ; il part au premier passage du cron
  où les 90 minutes sont écoulées (sinon, abandon au bout de la fenêtre de 6 h). Les posts attendent dans l'ordre de leur heure. Un statut
  « à vérifier » compte comme une publication. `php bot/publish.php check` affiche l'état de la garde.
- **Rendez-vous fixes** (13 décembre 2026, `RENDEZ_VOUS` dans `bot/garde.php`) : un post du fil par jour, **deux le vendredi et le dimanche**. Lundi résultats du week-end, mardi Les Bretonnes, mercredi quiz, jeudi club du jour, vendredi Bretons hors foot et Reel programme, samedi pronostic, dimanche récap et foot amateur du soir. Un exploit (post -urgent-, -actu-, -soir- ou -exploit avec carte « Exploit » ou reprise Facebook) part en plus, un par jour. L'affiche du mercredi et le face-à-face d'avant-derby partent en story. Les autres posts du fil attendent ; ils ne partent que si le rendez-vous n'est pas dans la file à 11h00. `"prioritaire": true` sur un post le fait passer devant.
- **Rythme** (consignes des tâches planifiées) : au moins 1 et au plus 2 posts Instagram par jour (les stories sont en plus), Facebook : voir la règle du 12 novembre 2026 ci-dessous ;
  les sujets forts en trop sont reportés aux jours creux ; heures variées par créneaux 8h-10h, 12h-14h et 18h-21h, 3 h au moins entre deux posts.
- **Facebook, règle du 12 novembre 2026** : 1 post Facebook par jour par défaut ; un second est permis seulement s'il existe un second sujet fort (jour de
  résultats le lundi, programme du week-end le vendredi, derby, exploit, temps fort de la Route du Rhum), sur un sujet différent du premier,
  jamais pour remplir. Écart d'au moins 3 heures entre les deux, et **2 posts Facebook au plus par jour, exploits et reprise automatique du Rhum compris**
  (la garde de 90 minutes de `bot/garde.php` reste inchangée). Cette règle remplace le « 1 post Facebook » et les plafonds particuliers plus bas
  (week-end, lundi, exploits en plus du post habituel) ; aucun code n'a changé.
- **Facebook et exploits** : un exploit (coupe, titre) repéré par la vérification légère est aussi publié sur Facebook (champ `facebook` du post,
  ou post `facebook` séparé si l'exploit devient une story), au plus un par jour, en plus du post Facebook habituel (90 min d'écart).
- **Mentions des clubs** : `insta/comptes.json` liste les clubs avec `instagram` (ex. `@nomducompte`) et `facebook` (nom exact de la page).
  Les tâches ne recopient que ces valeurs ; **champ vide = aucune mention**. Aucun identifiant n'est jamais deviné.
  Comptes Instagram des 18 clubs vérifiés par Ronan le 4 novembre 2026 ; comptes Facebook encore à remplir (champ vide = aucune mention).
- **Route du Rhum sur Facebook** (`tb_fb_auto` dans `bot/garde.php`, appelée par `publish.php`) : du 5 au 30 novembre 2026, le post « -rhum » du jour
  (visuel « rhum ») est repris automatiquement sur Facebook, en plus du post Facebook habituel (la garde de 90 minutes les espace). Le message est
  la légende Instagram au moment de publier, sans la ligne « lien en bio » ni les hashtags, avec `#TribuneBreizh #RouteDuRhum2026` et un lien vers
  la page de l'événement. Un post qui porte déjà un champ `facebook` (même annulé) n'est pas touché ; pour l'exclure un jour, y mettre `"facebook": {"cancel": true}`.

### Nettoyage automatique des fichiers publiés

À la fin de chaque passage, `bot/publish.php` supprime sur le serveur les fichiers de `insta/img/`, `insta/reels/` et `insta/gen/`
(`images`, `video`, `cover`) des posts terminés (`bot/cleanup.php`). Un post est « terminé » quand :
- Instagram l'a publié (statut « publié » dans `~/insta/done.json`) : un post « abandonné » ou « à vérifier » garde ses fichiers pour l'enquête ;
- s'il a un volet Facebook (et que Facebook est configuré), Facebook a fini aussi (« publié » ou « abandonné » dans `fb_done.json`) ;
- 1 h s'est écoulée depuis (`CLEAN_DELAY`) ;
- aucun autre post pas encore terminé n'utilise le même fichier.

Les cartes dessinées par le serveur (`insta/gen/ID-N-….jpg`) partent avec leur post (gardées si un post pas fini a un id qui ressemble). `insta/queue.json` et `.gitkeep` ne sont jamais touchés. Chaque suppression est notée dans `~/insta/log.txt`.
Pour voir ce qui serait supprimé sans rien supprimer : `php ~/repositories/tribune-breizh/bot/publish.php nettoyage` (terminal cPanel).
Côté dépôt GitHub, rien n'est supprimé automatiquement : `python3 bot/queue.py prune` retire les posts de plus de 7 jours
et leurs fichiers (img et reels). Sur le serveur, un fichier supprimé qui est encore suivi par Git ne gêne pas le `git pull`.

## Newsletter

La lettre du lundi : un résumé hebdomadaire envoyé par e-mail via Brevo, inscriptions sur le site, envoi en brouillon par défaut (ou automatique, voir `auto_send`).

- **Secret, hors du dépôt** (même principe que `~/insta/facebook.json`) : `~/newsletter/brevo.json` sur le serveur —
  `{"api_key":"…","list_id":N,"sender_name":"Tribune Breizh","sender_email":"…","auto_send":false}`. Sans ce fichier, le formulaire d'inscription échoue proprement et la tâche cron ne fait rien.
  `auto_send` est optionnel (défaut `false`) : à `true`, la campagne part toute seule chaque semaine, sans relecture.
- **Inscription** : `bot/newsletter.php` (`tb_newsletter_form()`) ajoute un bloc d'inscription à la page d'accueil au moment de la fabriquer (comme les liens SEO ci-dessus, jamais dans `src/index.html`, réécrit chaque nuit).
  Le formulaire envoie à `abonnement.php` (racine, seul point d'entrée public de la newsletter : `bot/` n'est jamais servi), qui ajoute le contact à la liste Brevo.
- **Numéro hebdomadaire** : `bot/newsletter.php` relit les données du site (`DATA`, `AFFICHE`, mêmes constantes que `bot/seo.php`, via `cache/seo-data.json`), condense le récit et les résultats de chaque sport suivi (foot, hand, rugby, basket, volley) et compose le HTML de l'e-mail.
- **Brouillon par défaut, envoi automatique sur option** : la tâche crée toujours la campagne dans Brevo (`POST /v3/emailCampaigns`, sans date de programmation, donc jamais envoyée par Brevo elle-même).
  Si `auto_send` est à `true` dans `~/newsletter/brevo.json`, le script appelle ensuite `POST /v3/emailCampaigns/{id}/sendNow` et l'e-mail part immédiatement, sans relecture. Sinon, la campagne reste en **brouillon** : quelqu'un doit se connecter à Brevo pour relire et cliquer sur Envoyer.
- Commandes (terminal cPanel, dans le dossier du dépôt) :
  - `php bot/newsletter.php apercu` : écrit `cache/newsletter-apercu.html` (le numéro du jour), sans rien envoyer à Brevo.
  - `php bot/newsletter.php cron` : crée la campagne de la semaine dans Brevo, et l'envoie directement si `auto_send:true`. À brancher sur une tâche cron hebdomadaire (cPanel → Tâches Cron), par exemple le lundi matin.
  - `php bot/newsletter.php abonnes` : affiche le nombre d'abonnés de la liste (vérifie que la clé et la liste sont bonnes).

## Données structurées enrichies (SportsEvent)

Les pages club (`bot/seo.php`, `tb_seo_club_page()`) publient, en plus du `SportsTeam` existant, un bloc JSON-LD `schema.org/SportsEvent`
par prochain match (`$c['nxt']`) dont la date est lisible de façon fiable dans son libellé « quand ».

- **Lecture de la date** : `tb_next_iso_date()` (juste après `tb_day_date()`) lit le libellé (ex. `"dim. 6 déc., 17h15 · Ligue 1, 13e journée…"`),
  renvoie une date-heure ISO 8601 (heure de Paris) si une heure est trouvée, une simple date sinon.
- **Dates incertaines omises** : un libellé du type `"18 ou 19 déc."` (deux dates possibles, source pas encore confirmée) renvoie `null` :
  l'événement est alors entièrement omis plutôt que de publier un `startDate` approximatif ou invalide.
- **Lieu** : si le club lui-même reçoit (son nom est l'équipe à domicile), l'événement reprend le `location` (stade/salle, coordonnées) de sa fiche.

## Dashboard de suivi du contenu

Page interne protégée par mot de passe (`dashboard.php`, racine), qui historise `BILAN_NUIT` (le compte rendu interne de chaque mise à jour :
ce qui a été fait, ce qui manque, l'affiche de la semaine, les points à décider) pour suivre la qualité des mises à jour dans le temps.

- **Secret, hors du dépôt** (même principe que `~/newsletter/brevo.json`) : `~/dashboard/auth.json` sur le serveur — `{"password_hash":"…"}`,
  fabriqué une fois avec `php -r "echo password_hash('...', PASSWORD_DEFAULT), \"\n\";"`. Sans ce fichier, `/dashboard.php` affiche un message et ne montre rien.
- **Historisation** : `tb_dashboard_record()` (`bot/dashboard.php`) est appelée depuis `tb_seo_data()` à chaque fois que le contenu du site change réellement
  (même logique que l'archivage de la Route du Rhum) ; elle ajoute une entrée à `cache/bilan-history.json` (hors Git), sans doublon si rien n'a changé.
- **Page** : identification par mot de passe (session PHP, cookie `httponly`), puis liste de l'historique (plus récent en premier), 300 entrées au plus.
  Jamais liée depuis le site public ; `noindex, nofollow` dans les en-têtes.

## PWA (installation sur l'écran d'accueil)

Le site peut s'installer comme une application (icône sur l'écran d'accueil, plein écran, sans barre d'adresse) sur mobile comme sur ordinateur.

- **`manifest.json`** (racine) : nom, couleurs, icônes (`icons/icon-192.png`, `icons/icon-512.png`, générées depuis `icons/icon.svg` — le drapeau de la marque
  sur fond `#121417`, via `rsvg-convert`). `icons/apple-touch-icon.png` (180×180) pour iOS.
- **`sw.js`** (racine, portée sur tout le site) : service worker minimal. Ne met en cache que les ressources statiques (polices, icônes) ; les pages
  (contenu réécrit chaque nuit) passent toujours par le réseau d'abord, jamais servies périmées depuis le cache. Gère aussi `push` et `notificationclick`
  (voir notifications push ci-dessous).
- **Déclaration** : `<link rel="manifest">`, `apple-touch-icon` et l'enregistrement du service worker sont ajoutés à chaque page (`bot/build.php` : `TB_PWA_HEAD`,
  repris par `bot/seo.php` : `tb_seo_layout()`), jamais dans `src/index.html` (réécrit chaque nuit).

## Notifications push (clubs favoris)

Une personne qui a mis un club en favori (« Mon club », stocké dans `localStorage` sous `tb-fav`) peut activer des notifications
envoyées dès qu'un nouveau résultat de ce club est publié.

- **Secret, hors du dépôt** (même principe que `~/newsletter/brevo.json`) : `~/push/vapid.json` — paire de clés VAPID (identité du
  serveur, RFC 8292), fabriquée une seule fois avec `php bot/push.php vapid-init`. Sans ce fichier, la fonctionnalité est
  silencieusement désactivée : pas de clé publique exposée aux pages, pas d'erreur.
- **Chiffrement sans dépendance externe** : `bot/push.php` implémente à la main le chiffrement Web Push (`aes128gcm`, RFC 8291 + RFC 8188)
  et la signature VAPID (ES256, RFC 8292) avec `ext-openssl` uniquement (même philosophie que `bot/newsletter.php`, qui n'utilise pas
  non plus de SDK). Validé par comparaison croisée avec la bibliothèque Python `http_ece` (déchiffrement indépendant du chiffrement PHP).
- **Abonnement** : la page (voir le service worker `sw.js`) demande la permission, s'abonne via `pushManager.subscribe()` avec la clé
  publique VAPID (exposée en `<meta name="tb-vapid-key">` sur chaque page, uniquement si configurée), et envoie l'abonnement à
  `push-abonnement.php` (racine, seul point d'entrée public : `bot/` n'est jamais servi) avec la liste des clubs favoris du moment.
- **Stockage** : `cache/push-subscriptions.json` (hors Git) — un enregistrement par abonnement (`endpoint`, clés, clubs suivis).
- **Détection et envoi** : `tb_push_check_results()` (appelée depuis `tb_seo_data()`, à chaque fois que le contenu du site change
  réellement) compare le dernier résultat de chaque club avant/après ; en cas de nouveau résultat, notifie les abonnés de ce club.
  Les abonnements morts (404/410, ex. désinstallation du navigateur) sont retirés automatiquement à l'envoi.
- Commandes (terminal cPanel, dans le dossier du dépôt) :
  - `php bot/push.php vapid-init` : fabrique la paire de clés VAPID si elle n'existe pas encore (affiche la clé publique).
  - `php bot/push.php subs` : nombre d'abonnements, et d'abonnés par club.
  - `php bot/push.php test <id-club>` : envoie une notification d'essai aux abonnés d'un club (id de `ALLCLUBS`).

## Page d'attente (terminée)

Du lancement jusqu'au vendredi 30 octobre 2026 à 12h00 (Paris), `gate.php` affiche `attente.html` (compte à rebours) à la place du site ;
ensuite il sert `index.html` tel quel. Aperçu du vrai site avant l'ouverture : `https://breizh.tribuneouest.fr/?apercu=CLE`
(la clé est dans `gate.php`). Les fichiers `index.html`, `build.py` et la chaîne de mise à jour ne changent pas.
Pour retirer le mécanisme après l'ouverture : dans `.htaccess`, remettre `DirectoryIndex index.html` et `ErrorDocument 404 /index.html`,
et supprimer la règle `RewriteRule ^index\.html$ / …`.
