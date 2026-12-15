# Mesurer les performances

Outillage de mesure de l'extension sur une stack dédiée, dimensionnée comme un
petit serveur et peuplée bien au-delà de Montgeroult (500 foyers par défaut,
contre une cinquantaine en production). Il sert à repérer les écrans et les
actions qui se dégradent avec le volume, puis à comparer un avant et un après.

Rien ici ne touche à l'extension elle-même : tout vit dans `bin/perf-*`,
`bin/seed-perf.php`, `tests/perf/` et ce document.

## La stack de performance

| | Stack de travail | Stack de test | Stack de performance |
|---|---|---|---|
| Pilotage | `podman compose` | `bin/test-stack.sh` | `bin/perf-stack.sh` |
| Projet compose | `plugin-extrascolaire` | `psc-test` | `psc-perf` |
| URL | :8080 | :8081 | http://localhost:8082 |
| Environnement WordPress | local | local | **production** (limitation de fréquence active) |
| Horloge | figée | figée | **réelle** |
| E-mails | Mailpit | Mailpit | coupés (`pre_wp_mail`) |

Fichier compose autonome : `tests/perf/stack/docker-compose.perf.yml`.

- **WordPress** : 2 CPU, 2 Go (`PSC_PERF_WP_CPUS`, `PSC_PERF_WP_MEM`), Apache
  plafonné à 32 processus (`PSC_PERF_APACHE_WORKERS`), connexions persistantes
  coupées (`PSC_PERF_KEEPALIVE=On` pour les rétablir, voir plus bas), OPcache actif
  (`tests/perf/stack/php/zz-psc-perf.ini`), WP-Cron coupé (`PSC_PERF_WP_CRON=1`
  pour le rétablir).
- **MySQL 8** : 1 CPU, 1 Go (`PSC_PERF_DB_CPUS`, `PSC_PERF_DB_MEM`), buffer pool
  de 256 Mo (`PSC_PERF_DB_BUFFER_POOL`), journal des requêtes lentes au-delà de
  50 ms (`PSC_PERF_LONG_QUERY_TIME`, en secondes, réglable à chaque mesure ;
  `0` journalise tout).
- **mu-plugins propres** (`tests/perf/stack/mu-plugins`) : coupure des appels à
  wordpress.org, e-mails court-circuités, sonde de mesure.
- **Adresse IP du client** lue dans `X-Forwarded-For` (`PSC_CLIENT_IP_HEADER`) :
  k6 donne à chaque utilisateur virtuel sa propre adresse, comme des familles
  connectées de chez elles. Sans cela, toutes partageraient les seaux de
  limitation d'une seule adresse et la mesure porterait sur des refus 429.

Connexions persistantes : en production, le proxy garde les connexions des
navigateurs et n'occupe un processus Apache que le temps d'une réponse. Sans
proxy et avec `KeepAlive On`, chaque utilisateur virtuel k6 garde sa
connexion entre deux gestes et monopolise un processus : au-delà de
`PSC_PERF_APACHE_WORKERS` utilisateurs, les suivants attendent 60 s sans
être servis (mesures `*-keepalive` du 15/12/2026). La stack coupe donc
`KeepAlive` par défaut ; `PSC_PERF_KEEPALIVE=On` reproduit un Apache exposé
directement.

Les variables se passent devant la commande, par exemple
`PSC_PERF_WP_CPUS=1 PSC_PERF_WP_MEM=1g bin/perf-stack.sh up` ; elles
s'appliquent à la création des conteneurs. Relancer `up` avec d'autres
valeurs recrée le conteneur concerné sans toucher aux volumes (base et
WordPress conservés) ; `reset` repart d'une base vide.

Limites CPU et mémoire : elles s'appliquent dans la machine virtuelle de podman,
qui doit elle-même en disposer (`podman machine inspect` ; 6 CPU et 16 Go sur
le poste de mesure). `podman compose` délègue à `docker-compose` quand il est
installé, qui transmet `cpus` et `mem_limit` ; `podman-compose` les a
longtemps ignorés. `up` et `status` lisent donc les fichiers du cgroup
(`cpu.max`, `memory.max`) de chaque conteneur et, en l'absence de limite, les
imposent par `podman update --cpus --memory`. Mesure du 15/12/2026 :
`cpu.max` 200000/100000 (2 CPU) et `memory.max` 2 Gio pour WordPress,
100000/100000 (1 CPU) et 1 Gio pour MySQL. Sur un poste chargé
par d'autres conteneurs, les chiffres absolus varient : comparer deux mesures
prises dans les mêmes conditions, jamais un chiffre isolé.

## Pas à pas

```bash
bin/perf-stack.sh up          # conteneurs, WordPress, extension, pages famille et intervenants
bin/perf-stack.sh seed        # peuplement (FOYERS=500, GRAINE=20261215), quelques minutes
bin/perf-stack.sh snapshot    # sauvegarde de la base peuplée (.cache/perf/snapshot.sql.gz)

PERF_LABEL=avant bin/perf-stack.sh run reservations
PERF_LABEL=avant bin/perf-stack.sh run mairie
PERF_LABEL=avant bin/perf-stack.sh run pointage
PERF_LABEL=avant bin/perf-stack.sh front
PERF_LABEL=avant bin/perf-stack.sh report
```

Résultats dans `.cache/perf/results/<libellé>/` (ignoré par git) :

| Fichier | Contenu |
|---|---|
| `k6-<scénario>.json` | durées vues du client par étiquette (médiane, p90, p95, p99, max), seuils |
| `back-<scénario>.json`, `back-front.json` | sonde serveur par étiquette, 30 formes SQL les plus lentes, journal Apache |
| `front-bureau.json`, `front-mobile.json` | métriques navigateur par écran et latence des gestes |
| `raw/` | journaux bruts (sonde, requêtes lentes, accès Apache) |
| `rapport.md` | tableaux assemblés par `report` |

## Comparer avant et après

1. Mesurer l'état de référence sous un libellé (`PERF_LABEL=avant`), comme
   ci-dessus.
2. Appliquer la modification dans le dépôt : l'extension est montée depuis le
   dépôt et OPcache revalide les fichiers toutes les 2 secondes, aucun
   redémarrage n'est nécessaire. Une modification de schéma passe par
   l'administration (mise à jour automatique) ou `bin/perf-stack.sh wp`.
3. Repartir de la même base : `bin/perf-stack.sh restore` (puis
   `bin/perf-stack.sh tokens` si les liens de connexion ont expiré, au bout
   de 7 jours par défaut).
4. Mesurer sous un autre libellé (`PERF_LABEL=apres`), mêmes scénarios, mêmes
   variables.
5. `PERF_LABEL=apres bin/perf-stack.sh report avant` : chaque valeur est
   suivie de son écart à la référence ; moins de 5 % est affiché « ≈ ».

Latence unitaire : avec un seul utilisateur virtuel et des pauses, la
machine virtuelle de podman est presque au repos et chaque requête paie son
réveil (fréquence du processeur, ordonnancement) : le 15/12/2026,
`psc_load_month` répondait en 61 ms médians avec pauses, 22 ms sans pause
(`THINK=0`) et 26 ms à 100 utilisateurs. Mesurer la latence unitaire avec
`VUS=1 THINK=0` (`PERF_RUN=…-1vu-continu`), et comparer des passages faits
dans le même régime.

Règles pour une comparaison honnête : même graine et même nombre de foyers,
base rechargée entre deux mesures (les scénarios défont leurs écritures, mais
le journal d'audit et les compteurs de limitation grossissent), même machine
au même moment de charge, au moins deux passages de chaque côté si l'écart est
faible. Le seuil de 5 % n'est pas un seuil de signification : un écart de
10 % sur un p95 de 40 ms relève souvent du bruit.

## Le peuplement

`bin/seed-perf.php` (commande WP-CLI `seed-perf`), lancé par
`bin/perf-stack.sh seed`. Il refuse de tourner hors de la stack de performance
(constante `PSC_PERF_STACK`) et sur une base déjà peuplée (`--wipe` pour
vider les tables de l'extension, ou `bin/perf-stack.sh reset`).

| Variable / option | Défaut | Effet |
|---|---|---|
| `FOYERS` / `--foyers` | 500 | nombre de foyers (~1,7 enfant par foyer) |
| `GRAINE` / `--graine` | 20261215 | même graine et même jour = mêmes données |
| `--audit` | 300000 | lignes du journal d'audit |
| `--token-hours` | 168 | validité des liens de connexion exportés |

Contenu : trois années scolaires (deux archivées, l'active couvre la date du
jour), vacances de zone C approchées, fériés, corrections manuelles et
fermetures de prestation, rythmes et exceptions, cantine sans repas, tarifs
datés (une hausse en cours d'année), 18 mois de factures (une par foyer et par
mois, 4 % rectifiées avec leur version archivée, mandats SEPA), menus et
commandes fournisseur, 50 diffusions et leurs destinataires, échanges,
personnes autorisées et leur historique, six intervenants et six semaines de
pointages, journal d'audit chaîné (vérifié en fin de peuplement sur les 2 000
dernières lignes). Les volumes par table s'affichent à la fin.

L'année active et le calendrier dépendent de la **vraie** date du jour :
l'écran des intervenants ignore l'horloge figée des tests et n'accepte que la
semaine réelle. Des vacances qui couvriraient la semaine en cours sont donc
retirées du calendrier (avertissement à l'écran). Un lancement le week-end ne
trouve aucun jour à pointer : le scénario `pointage` compte alors des refus
`not_open`, qui ne sont pas des erreurs.

L'export (`.cache/perf/seed/`) contient les liens de connexion de chaque foyer
(`families.json`) et les codes des intervenants (`perf-seed.json`) : des
secrets de la stack jetable, jamais à réutiliser ailleurs.

## Les scénarios de charge (k6)

`bin/perf-stack.sh run <scénario>` lance `docker.io/grafana/k6` dans l'espace
réseau du conteneur WordPress (`tests/perf/k6/`). Les options k6 placées après
le nom du scénario lui sont transmises (`--quiet`, `--summary-mode=full`…) ;
pour la charge, préférer les variables ci-dessous : `--vus` et `--duration`
remplaceraient les scénarios définis dans les scripts.

| Scénario | Qui | Variables (défaut) |
|---|---|---|
| `reservations` | familles : lien de connexion, Planning, deux mois chargés, une case retirée puis remise, parfois un jour du rythme, le tableau de bord, les factures, la validation | `VUS` (75), `RAMP` (1m), `DURATION` (5m) |
| `mairie` | secrétaires : tableau de bord, présences, calendrier et aperçu de fermeture, familles, fiche, factures du mois précédent, échanges, commande, journal | `SECRETAIRES` (2), `DURATION` |
| `pointage` | intervenants : déverrouillage, données de la semaine, présences pointées puis remises, contacts | `INTERVENANTS` (6), `PACE` (60 s), `PERF_ALL_PRESENT` (0) |
| `mixte` | les trois à la fois | toutes les précédentes |

`PERF_RUN` nomme la mesure (`k6-<nom>.json`, `back-<nom>.json`) : plusieurs
passages d'un même scénario coexistent sous un libellé, par exemple
`PERF_RUN=reservations-1vu VUS=1` puis `PERF_RUN=reservations-100vu VUS=100`.

`THINK` multiplie les pauses entre deux gestes (1 par défaut, 0 pour les
supprimer et mesurer le débit maximal).

Chaque requête porte une étiquette (`endpoint`) identique à celle de la sonde
serveur : `front:lien_magique`, `front:cantine2`, `ajax:psc_toggle_exception`,
`admin:psc_dashboard`… Les seuils (p95 sous 800 ms pour les familles et les
intervenants, 1,5 s pour l'administration) servent d'alerte, pas d'objectif :
un seuil franchi rend un code de sortie non nul, sans interrompre la mesure.
Les refus métier attendus (jour verrouillé, prestation fermée : HTTP 400, 403)
sont comptés à part (`psc_refus_metier`) ; un 429 ou un 5xx est un échec.

Plafonds de la limitation de fréquence à garder en tête, par adresse et par
heure : déverrouillage, données et contacts intervenants 60, pointage 300 ;
validation du planning 5 par foyer et par 10 minutes.

## La mesure front (Playwright)

`bin/perf-stack.sh front` lance `tests/perf/front.perf.ts` avec sa propre
configuration (`tests/perf/playwright.perf.config.ts`), en dehors de la suite
normale, sur deux profils : `bureau` et `mobile` (processeur ×4, réseau
« Fast 3G »). `bin/perf-stack.sh front --project=mobile` pour un seul.

Écrans : connexion par lien, portail, Planning, factures du portail, tableau
de bord, calendrier, factures et familles de la mairie, écran des
intervenants. Pour chacun : TTFB, FCP, LCP, CLS, TBT, DOMContentLoaded,
load, nombre de requêtes et poids transféré par type.

Gestes, latence clic → mise à jour visible mesurée dans la page : popin
d'annulation, case du Planning (aller-retour AJAX et nouveau rendu compris),
aperçu de fermeture d'un jour au calendrier, pointage d'un enfant (l'écran
des intervenants est optimiste : seul le rendu est mesuré, le temps serveur
est dans `back-front.json`). Chaque geste est défait aussitôt.

`PERF_REPEAT` (3) mesures après une chauffe, médiane retenue ; cache du
navigateur coupé (`PERF_CACHE=1` pour le garder).

## La sonde serveur

`tests/perf/stack/mu-plugins/psc-perf-probe.php`, inerte hors de la stack
de performance. Une ligne JSON par requête PHP dans
`wp-content/uploads/psc-perf/probe.jsonl` : étiquette, code HTTP, durée PHP,
nombre de requêtes SQL, pic mémoire. Aucune URL ni donnée personnelle.

- Toujours : la fin de chaque étape de WordPress (`phases` : sonde chargée,
  `plugins_loaded`, `init`, `wp_loaded`, `admin_init` ou `template_redirect`).
  Le rapport en tire la durée médiane de chaque étape et du traitement propre
  à l'écran : amorçage et travail de l'extension se lisent séparément.
- `PSC_PERF_SAVEQUERIES=1` (au `up`) ajoute le temps passé en base, les
  trois requêtes les plus lentes de chaque appel avec leur appelant, les
  formes SQL exécutées au moins trois fois dans la même requête (N+1, avec la
  fonction de l'extension qui les lance) et le temps en base par fonction.
  Coûteux : à réserver à une passe de profilage à faible concurrence
  (`VUS=1`, `PERF_RUN=profil-…`), pas à une mesure de charge. Relancer `up`
  sans la variable pour revenir à la mesure normale.
- `PSC_PERF_HEADERS=1` ajoute un en-tête `Server-Timing` lisible dans les
  outils du navigateur ; la sortie est alors retenue jusqu'à la fin de la
  requête, ce qui fausse le TTFB.

`bin/perf-collect.php` agrège la sonde, le journal lent de MySQL (formes de
requêtes normalisées, temps cumulé, lignes examinées) et le journal d'accès
Apache après chaque `run` et chaque `front`.

## Commandes

| Commande | Effet |
|---|---|
| `up` / `down` / `reset` | démarrer / détruire (volumes compris) / repartir de zéro |
| `seed [options]` | peupler, exporter liens et codes |
| `tokens` | renouveler les liens de connexion exportés |
| `snapshot` / `restore` | sauvegarder / recharger la base peuplée |
| `run <scénario> [options k6]` | charge k6, collecte des journaux |
| `front [options Playwright]` | mesure front, collecte des journaux |
| `report [libellé de référence]` | `rapport.md` du libellé `PERF_LABEL` (`courant` par défaut) |
| `wp <args>` | WP-CLI dans le conteneur |
| `status` | conteneurs, site, export, sauvegarde, libellés mesurés |

## Ce que la stack ne mesure pas

- le relais SMTP (e-mails coupés) et les envois en file (WP-Cron coupé) ;
- la génération et le téléchargement des PDF de facture (le peuplement n'en
  écrit aucun) ;
- le réseau réel et le proxy de la production (TLS, Nginx Proxy Manager) ;
- l'hébergement réel : les limites CPU et mémoire approchent un petit
  serveur, elles ne le reproduisent pas.
