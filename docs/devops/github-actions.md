# CI GitHub Actions

Le workflow `.github/workflows/ci.yml` est l'environnement de **préproduction** de l'intégration continue : il installe le projet, lance les contrôles statiques, rejoue les migrations sur une base éphémère et exécute les tests.

[![CI](https://github.com/Tiro-Tupea/TP-WEB2026-Symfony-With-Claude/actions/workflows/ci.yml/badge.svg)](https://github.com/Tiro-Tupea/TP-WEB2026-Symfony-With-Claude/actions/workflows/ci.yml)

## Déclencheurs

- **chaque push**, sur toutes les branches ;
- **chaque pull request vers `main`**.

Une nouvelle exécution sur la même branche (ou la même PR) **annule la précédente** (`concurrency`). Droits du jeton limités à `contents: read`. Durée maximale : 20 minutes.

## Environnement

- Runner `ubuntu-latest`, deux jobs indépendants : `ci` (lints, migrations, tests) et `prod` (démarrage en prod sans dépendances de dev, voir plus bas).
- PHP **8.5** via `shivammathur/setup-php@v2` (identique à l'image `docker/php`), extensions `intl`, `pdo_mysql`, `gd`, `zip`, `ctype`, `iconv`, sans couverture de code, `memory_limit=1G`.
- Actions épinglées sur une version majeure : `actions/checkout@v4`, `shivammathur/setup-php@v2`, `actions/cache@v4`.
- `APP_ENV=test` pour tout le job, sauf les deux étapes PHPStan (voir plus bas).
- **Aucun secret** : tout est jetable et propre au runner.

### Service MariaDB

Service `mariadb:11.4` avec healthcheck (`healthcheck.sh --connect --innodb_initialized`) ; le job attend qu'il soit `healthy` avant la première étape.

| Élément | Valeur |
|---|---|
| Base créée par l'image | `app_test` (`MARIADB_DATABASE`) |
| Utilisateur / mot de passe | `app` / `app` (droits complets sur `app_test`) |
| `DATABASE_URL` | `mysql://app:app@127.0.0.1:3306/app?serverVersion=11.4.14-MariaDB&charset=utf8mb4` |

`DATABASE_URL` pointe sur la base `app` : en environnement `test`, Doctrine y ajoute le suffixe `_test` (`dbname_suffix` de `config/packages/doctrine.yaml`), donc l'application utilise **`app_test`**. La base est créée directement sous ce nom : le script `docker/mariadb/init/` (dev) n'est pas utile ici, l'utilisateur `app` a déjà les droits via `MARIADB_USER`.

## Étapes (dans l'ordre)

1. Récupérer le code, installer PHP, restaurer le cache Composer (clé : `composer.lock`).
2. `composer install --no-interaction --no-progress --prefer-dist` (les `auto-scripts` vident le cache et installent l'importmap).
3. `composer validate --strict --no-check-publish` : `--no-check-publish` écarte les champs `name` et `description`, requis seulement pour publier un paquet sur Packagist, ce qui n'est pas le cas du projet.
4. `composer audit` : échoue si une dépendance a une faille connue.
5. `lint:container`, `lint:twig templates/`, `lint:yaml config/ translations/`.
6. `cache:warmup --env=dev` puis `composer phpstan`, tous deux en `APP_ENV=dev` : `phpstan.dist.neon` lit le conteneur de dev (`var/cache/dev/App_KernelDevDebugContainer.xml`) et `tests/object-manager.php` démarre le noyau selon `APP_ENV`.
7. `composer cs` (PHP CS Fixer en `--dry-run`, ne modifie rien).
8. `doctrine:migrations:migrate -n --env=test` puis `doctrine:schema:validate --env=test` (migrations et mapping cohérents).
9. Contrôle d'écriture sur `public/uploads/products/` (utilisé par les tests d'upload ; le dossier est versionné via `.gitkeep` et appartient à l'utilisateur du runner).
10. `php bin/phpunit`.

## Job `prod` : démarrage en production

Il s'exécute en parallèle de `ci` et protège contre une régression propre à la prod : une classe de dev (Foundry, fixtures, profiler) requise par le conteneur ne se voit pas dans `ci`, où tout est installé.

1. `composer install --no-dev --optimize-autoloader --classmap-authoritative` (comme l'image `docker/php/Dockerfile.prod`).
2. `APP_ENV=prod APP_DEBUG=0 php bin/console cache:warmup`.
3. `lint:container` en prod.
4. `debug:router` ne doit contenir ni `_profiler` ni `_wdt` (sinon le job échoue).

Variables d'environnement du job (factices, jetables, **en clair** car rien ne s'y connecte) : `APP_SECRET`, `DATABASE_URL`, `TRUSTED_HOSTS`, `TRUSTED_PROXIES`, `DEFAULT_URI`, `MAILER_DSN=null://null`. Aucune base n'est démarrée : ces étapes ne s'y connectent pas.

Pour le rejouer en local **sans toucher au conteneur `php` de dev** (`--no-dev` y casserait `vendor/`), utiliser un conteneur jetable de l'image de prod, qui contient déjà `vendor/` sans dev :

```bash
docker compose --env-file <fichier-env> -f compose.prod.yaml build php
docker compose --env-file <fichier-env> -f compose.prod.yaml run --rm --no-deps php php bin/console cache:warmup
docker compose --env-file <fichier-env> -f compose.prod.yaml run --rm --no-deps php php bin/console lint:container
docker compose --env-file <fichier-env> -f compose.prod.yaml run --rm --no-deps php sh -c "php bin/console debug:router | grep -E '_profiler|_wdt' && exit 1 || echo OK"
```

## Reproduire en local

Dans le conteneur `php` (la base `app_test` doit exister, voir `docker-setup.md`), dans le même ordre :

```bash
docker compose exec -T php composer validate --strict --no-check-publish
docker compose exec -T php composer audit
docker compose exec -T php php bin/console lint:container
docker compose exec -T php php bin/console lint:twig templates/
docker compose exec -T php php bin/console lint:yaml config/ translations/
docker compose exec -T -e APP_ENV=dev php php bin/console cache:warmup --env=dev
docker compose exec -T -e APP_ENV=dev php composer phpstan
docker compose exec -T php composer cs
docker compose exec -T php php bin/console doctrine:migrations:migrate -n --env=test
docker compose exec -T php php bin/console doctrine:schema:validate --env=test
docker compose exec -T php php bin/phpunit
```

Correction automatique du style : `composer cs:fix`.

## Lire un échec

Onglet **Actions** du dépôt, ouvrir l'exécution, puis l'étape en rouge : son nom indique la catégorie.

| Étape en échec | Cause probable | Correction |
|---|---|---|
| Valider composer.json | JSON ou `composer.lock` incohérent | `composer update --lock`, relire l'erreur |
| Auditer les dépendances | faille connue | mettre à jour le paquet signalé |
| Linter | service, Twig ou YAML invalide | corriger le fichier indiqué |
| PHPStan | erreur de typage | corriger (pas de baseline) |
| PHP CS Fixer | style non conforme | `composer cs:fix` puis recommitter |
| Migrations / schéma | migration manquante ou mapping modifié | `make:migration` puis `migrate` |
| PHPUnit | test en échec | relancer localement avec `--filter` |

## Badge

Déjà présent en première ligne de `README.md` :

```markdown
[![CI](https://github.com/Tiro-Tupea/TP-WEB2026-Symfony-With-Claude/actions/workflows/ci.yml/badge.svg)](https://github.com/Tiro-Tupea/TP-WEB2026-Symfony-With-Claude/actions/workflows/ci.yml)
```

## Limites

- Le workflow ne déploie rien : le déploiement du VPS de préproduction est décrit dans `vps-preprod.md`.
- Le test du premier push réel reste à faire (voir le compte rendu de l'étape).
