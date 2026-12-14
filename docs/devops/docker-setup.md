# Stack Docker de développement

Toute la stack de développement tourne dans des conteneurs orchestrés par `compose.yaml`. Les commandes PHP, Composer et Symfony s'exécutent **dans le conteneur `php`**, jamais sur la machine hôte (pas de `symfony serve`).

Vue d'ensemble de l'application : [overview.md](../architecture/overview.md).

## Services

| Service | Image | Ports (hôte) | Volumes | Rôle |
|---|---|---|---|---|
| `nginx` | `nginx:1.28-alpine` | `8000` → 80 (toutes interfaces) | `.` → `/var/www/app` (lecture seule), `docker/nginx/default.conf` | Sert `public/`, relaie le PHP à `php:9000`, sert directement `/uploads/products/`. Taille max des requêtes : 12 Mo |
| `php` | build `docker/php` (`php:8.5-fpm`) | aucun (port 9000 interne) | `.` → `/var/www/app` | PHP-FPM, Composer, console Symfony. Extensions `intl`, `pdo_mysql`, `gd`, `zip`, opcache. `php.ini` de dev : `memory_limit` 512M, upload 10M, fuseau `Europe/Paris` |
| `database` | `mariadb:11.4` | `127.0.0.1:3306` (`DB_PORT`) | volume `database_data` → `/var/lib/mysql` ; `docker/mariadb/init` → `/docker-entrypoint-initdb.d` (lecture seule) | Base `app`, utilisateur `app` |
| `phpmyadmin` | `phpmyadmin:5` | `127.0.0.1:8080` (`PMA_PORT`) | aucun | Interface d'administration SQL, connectée à `database`, **sans auto-login** : connexion par formulaire |
| `mailer` | `axllent/mailpit` | `127.0.0.1:8025` (`MAILPIT_PORT`) | aucun | Capture les emails. Interface web sur 8025, SMTP `mailer:1025` (interne) |

Le conteneur `php` reçoit les UID et GID de l'hôte (`UID`, `GID`, défaut `1000`) pour éviter des fichiers appartenant à `root` dans le dépôt. `php` attend que `database` soit `healthy` (healthcheck MariaDB).

Liaison entre les services (`.env`) :

- `DATABASE_URL=mysql://app:app@database:3306/app?serverVersion=11.4.14-MariaDB&charset=utf8mb4`
- `MAILER_DSN=smtp://mailer:1025`
- `TRUSTED_HOSTS='^(localhost|127\.0\.0\.1)$'`, `DEFAULT_URI=http://localhost:8000`

Identifiants de développement (`MARIADB_*` dans `compose.yaml`) : base `app` / utilisateur `app` / mot de passe `app` ; `root` / `root`. Ils ne sont pas sensibles, mais **ne servent qu'en local**.

## Démarrage

```bash
docker compose up -d --build
docker compose ps                                   # tous les services doivent être running / healthy
docker compose exec -T php composer install         # premier démarrage (vendor/ n'est pas versionné)
docker compose exec -T php php bin/console doctrine:migrations:migrate -n
docker compose exec -T php php bin/console doctrine:fixtures:load -n
```

Adresses de développement :

| Interface | URL |
|---|---|
| Site (via Nginx), français | http://localhost:8000/fr |
| Site (via Nginx), anglais | http://localhost:8000/en |
| Racine | http://localhost:8000 redirige vers `/fr` ou `/en` selon `Accept-Language` (repli `fr`) |
| phpMyAdmin | http://localhost:8080 (formulaire : `app` / `app`, ou `root` / `root` pour les droits d'administration) |
| Mailpit (emails) | http://localhost:8025 |

Les ports se changent avec les variables de `compose.yaml` (`NGINX_PORT`, `PMA_PORT`, `MAILPIT_PORT`, `DB_PORT`), par exemple `NGINX_PORT=8001 docker compose up -d`.

## Exposition réseau et accès

- Le site (nginx, `8000`) reste publié sur **toutes les interfaces** : il est joignable depuis un mobile du réseau local (`http://<IP-du-poste>:8000`, avec `TRUSTED_HOSTS` à adapter dans `.env.local` si besoin).
- phpMyAdmin (`8080`), Mailpit (`8025`) et MariaDB (`3306`) sont liés à `127.0.0.1` : inaccessibles depuis le réseau local. Le port `3306` n'est utile qu'à un client SQL sur l'hôte ; l'application et phpMyAdmin passent par le réseau interne (`database:3306`).
- phpMyAdmin n'a plus d'auto-login `root` (`PMA_USER` / `PMA_PASSWORD` retirés) : on se connecte avec `app` / `app` (suffit pour `app` et `app_test`) ou `root` / `root`. Choix : un accès sans mot de passe à un compte `root` est un risque dès que le port est joignable, et `app` couvre l'usage courant.

## En-têtes de sécurité (nginx)

`docker/nginx/default.conf` ajoute, avec `always` (donc aussi sur les 404 et erreurs), au niveau `server` :

| En-tête | Valeur |
|---|---|
| `X-Frame-Options` | `DENY` |
| `Content-Security-Policy` | `frame-ancestors 'none'` (seule directive) |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |

Points d'attention :

- Un `add_header` dans un bloc `location` annule ceux du `server` : aucun n'y est défini (`expires` n'est pas concerné), donc `/uploads/products/` et les assets héritent bien des quatre en-têtes. Tout futur `add_header` dans un `location` devra répéter l'ensemble.
- La barre de debug et le profiler Symfony n'utilisent pas d'iframe vers le site (seul le panneau Mailer utilise une iframe `data:`, non concernée) : `DENY` reste compatible en dev.
- `server_tokens off` (nginx) et `expose_php = Off` (`docker/php/php.ini`) masquent les versions.
- La CSP complète (compatible AssetMapper / importmap, Symfony UX, EasyAdmin) reste à étudier.

Application : `docker compose up -d --build` recrée `nginx`, `php` (php.ini copié dans l'image), `database`, `phpmyadmin` et `mailer`.

## Préproduction (VPS)

Le dev (`compose.yaml`) et la préproduction (`compose.prod.yaml`) sont deux stacks distinctes : en préproduction, le code est copié dans l'image (pas de volume), il n'y a ni phpMyAdmin ni Mailpit, un reverse proxy Caddy fournit le HTTPS et un worker Messenger consomme les emails. Fichiers : `docker/php/Dockerfile.prod`, `docker/php/php.prod.ini`, `docker/php/fpm-prod.conf`, `docker/nginx/prod.conf`, `docker/caddy/Caddyfile`, `.dockerignore`, `.env.prod`, `.env.prod.local.dist`, `bin/deploy-preprod.sh`.

Guide complet (VPS, DNS, durcissement, déploiement, sauvegarde, retour arrière, checklist) : [vps-preprod.md](vps-preprod.md).

Le build de dev n'est pas modifié (`docker/php/Dockerfile` et `compose.yaml` restent ceux de ce document).

## Exécuter les commandes

Format de référence : `docker compose exec -T php <commande> </dev/null`.

- `-T` désactive le pseudo-terminal, nécessaire hors terminal interactif (scripts, agents).
- `</dev/null` évite qu'une commande reste bloquée en attendant l'entrée standard.

```bash
docker compose exec -T php php bin/console debug:router
docker compose exec -T php php bin/console workflow:dump order_process
docker compose exec -T php php bin/console doctrine:mapping:info
docker compose exec -T php composer require <paquet>
docker compose exec -T php php bin/console lint:container
docker compose exec -T php php bin/console lint:twig templates/
docker compose exec -T php php bin/console lint:yaml config/
```

### macOS

Sur macOS, la CLI `docker` est installée dans `~/.docker/bin`, qui n'est pas dans le `PATH` des sessions non interactives. Pour une session de terminal ou d'agent :

```bash
export PATH="$HOME/.docker/bin:$PATH"
```

Les commandes ci-dessus fonctionnent ensuite à l'identique.

## Migrations

Le schéma est géré uniquement par migrations (jamais `doctrine:schema:update --force`).

```bash
docker compose exec -T php php bin/console make:migration
docker compose exec -T php php bin/console doctrine:migrations:migrate -n
docker compose exec -T php php bin/console doctrine:migrations:status
docker compose exec -T php php bin/console doctrine:schema:validate
```

Le dossier `migrations/` ne contient pour l'instant que le schéma initial (`Version20261210125720`). `doctrine:schema:validate` vérifie le mapping et la synchronisation avec la base.

## Base de test (`app_test`)

PHPUnit utilise la base `app_test` : Doctrine ajoute le suffixe `_test` au nom de la base (`dbname_suffix` dans `config/packages/doctrine.yaml`). L'utilisateur `app` doit y avoir accès.

Le script `docker/mariadb/init/01-test-database.sql` crée `app_test` et accorde les droits sur `app_test%` à `app`. MariaDB n'exécute ces scripts **que lorsque le volume `database_data` est neuf**.

Sur un volume existant, appliquer le script à la main (idempotent, sans risque pour les données) :

```bash
docker compose exec -T database mariadb -uroot -proot < docker/mariadb/init/01-test-database.sql
```

Vérification :

```bash
docker compose exec -T database mariadb -uroot -proot -e "SHOW GRANTS FOR 'app'@'%';"
```

La sortie doit contenir `GRANT ALL PRIVILEGES ON \`app\\_test%\`.* TO \`app\`@\`%\``.

## Données de démonstration

```bash
docker compose exec -T php php bin/console doctrine:fixtures:load -n
```

`doctrine:fixtures:load` vide les tables avant de charger les données (sauf avec `--append`). `AppFixtures` délègue à `App\Story\AppStory`, qui crée des catégories, marques, produits (images dans `public/uploads/products/demo/`), utilisateurs et commandes dans différents états.

Comptes de démonstration :

| Rôle | Email | Mot de passe |
|---|---|---|
| Administrateur (`ROLE_ADMIN`) | `admin@example.com` | `demo1234` |
| Client | `client@example.com` | `demo1234` |

**Réservé au développement.** Ce mot de passe est public (il figure dans le dépôt) : ne jamais charger ces fixtures hors dev ou test. Une garde empêchant le chargement hors dev/test reste à ajouter.

## Tests

```bash
docker compose exec -T php php bin/phpunit
docker compose exec -T php php bin/phpunit tests/Unit/Pricing/VatTest.php
docker compose exec -T php php bin/phpunit --filter nomDeLaMethode
```

Les tests sont répartis en `tests/Unit`, `tests/Integration` (Doctrine, workflow, services) et `tests/Functional` (contrôleurs, parcours). Ils utilisent l'environnement `test` (`.env.test` : `MAILER_DSN=null://null`, `APP_SECRET` de test) et la base `app_test`.

## Fichiers générés et volumes

- `public/uploads/products/` : images téléversées depuis le back-office (ignorées par Git). Seul `public/uploads/products/demo/` est versionné (images de démo).
- `public/media/cache/` : miniatures LiipImagine, générées à la demande (ignorées par Git).
- `var/` et `vendor/` : cache, logs et dépendances (ignorés par Git).
- Volume `database_data` : données MariaDB. Pour repartir de zéro : `docker compose down -v` (supprime la base, puis relancer migrations et fixtures).

## Dépannage

| Symptôme | Cause probable et correction |
|---|---|
| `docker: command not found` (macOS) | CLI absente du `PATH` : `export PATH="$HOME/.docker/bin:$PATH"` |
| Port déjà utilisé au démarrage | Changer la variable de port (`NGINX_PORT`, `DB_PORT`, `PMA_PORT`, `MAILPIT_PORT`) |
| Erreur `Untrusted Host` ou requêtes refusées | Le nom d'hôte ne correspond pas à `TRUSTED_HOSTS` (défaut : `localhost`, `127.0.0.1`) |
| Tests : base `app_test` introuvable ou accès refusé | Volume existant sans le script d'init : appliquer la commande « Base de test » ci-dessus |
| `php` ne démarre pas, `database` non `healthy` | `docker compose logs database` ; le premier démarrage peut prendre plusieurs dizaines de secondes (`start_period` 20 s) |
| Modification de `compose.yaml` ou du `Dockerfile` non prise en compte | `docker compose up -d --build` (un simple `restart` ne reconstruit pas l'image) |
| Fichiers `var/` ou `vendor/` en `root` ou non modifiables | Reconstruire avec les UID de l'hôte : `UID=$(id -u) GID=$(id -g) docker compose up -d --build` |
| Emails introuvables | Ouvrir http://localhost:8025. En dev et test, les emails sont envoyés immédiatement (`sync`) ; vérifier `MAILER_DSN` |
| Erreur de version serveur Doctrine | `serverVersion=11.4.14-MariaDB` dans `DATABASE_URL` doit correspondre à l'image `mariadb:11.4` |
