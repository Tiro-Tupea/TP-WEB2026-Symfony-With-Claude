# CI et préproduction (étape 13)

- **Date** : 2026-12-11 13:23
- **Branche** : features/15-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, questions à l'utilisateur (VPS, mode de déploiement, déclencheurs CI, périmètre des correctifs), recréation de nginx en dev, fiche, `MEMORY.md`, `PLAN.md` |
| devops | sonnet | CI GitHub Actions (`ci.yml`, doc, badge) ; commandes rejouées en local : vert |
| devops | sonnet | Préproduction : `Dockerfile.prod`, `compose.prod.yaml` (Caddy, nginx, php, worker, MariaDB, init, fixtures), nginx/Caddy prod, `when@prod`, passerelle factice conditionnable, `bin/deploy-preprod.sh`, guide `vps-preprod.md` ; validé dans un projet isolé `preprod-test` |
| auditeur-securite | opus | Audit CI + préprod : 0 critique / haute, 3 moyennes, 8 basses ; H2 et M3 de l'étape 12 fermés ; guide relu, sain |
| devops | sonnet | Correctifs M1-M3, B1-B8 (sauf épinglage SHA), I1-I5 ; job CI `prod` ; 555 tests |
| verificateur | haiku | Lints, PHPStan, CS, schéma, PHPUnit 555 / 2072 assertions, YAML, compose prod, secrets, en-têtes : OK |

**Échecs et reprises** : aucun. Incident : l'agent devops de préproduction a lancé par erreur un `git stash` / `git stash pop` pendant que l'autre agent travaillait ; arbre de travail vérifié intact. Le guide `vps-preprod.md` a été signalé modifié pendant sa rédaction (origine inconnue) : relu intégralement par `auditeur-securite`, aucun contenu suspect.

## Fichier(s) modifié(s)

- `.gitignore` — modifié
- `README.md` — modifié
- `compose.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/monolog.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/services.yaml` — modifié
- `docs/devops/docker-setup.md` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Factory/UserFactory.php` — modifié
- `src/Story/AppStory.php` — modifié
- `.dockerignore` — créé
- `.env.prod` — créé
- `.env.prod.local.dist` — créé
- `.github/workflows/ci.yml` — créé
- `bin/deploy-preprod.sh` — créé
- `compose.prod.yaml` — créé
- `docker/caddy/Caddyfile` — créé
- `docker/nginx/prod.conf` — créé
- `docker/php/Dockerfile.prod` — créé
- `docker/php/fpm-prod.conf` — créé
- `docker/php/php.prod.ini` — créé
- `docs/devops/github-actions.md` — créé
- `docs/devops/vps-preprod.md` — créé
- `tests/Functional/Controller/PaiementDesactiveTest.php` — créé
- `tests/Integration/Factory/UserFactoryMotDePasseTest.php` — créé
- `tests/Unit/Architecture/PasserelleFactiveConfigurationTest.php` — créé
- `documentation-dev/2026-12-11_13-23_CI-et-preproduction-etape-13.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- **CI** (`.github/workflows/ci.yml`) : sur chaque push et chaque PR vers `main` ; job `tests` (MariaDB 11.4, PHP 8.5, `composer validate`/`audit`, lints, PHPStan, CS, migrations, `schema:validate`, PHPUnit) et job `prod` (`--no-dev`, `cache:warmup` et `lint:container` en prod, absence des routes `_profiler`/`_wdt`). `permissions: contents: read`, aucun secret.
- **Préproduction** (rien de déployé, pas encore de VPS — choix utilisateur) : image PHP de prod multi-cibles (`php`, `nginx`, `tools`), `compose.prod.yaml` autonome (Caddy HTTPS + HSTS, nginx 1.28, php-fpm, worker Messenger `async`, MariaDB sans port, réseau `db` interne, volumes uploads/miniatures/sessions), nginx prod (profiler bloqué, Host inconnus en 444, journaux sans query string), `when@prod` (`trusted_proxies`, cookies `Secure`, Monolog `info`).
- **Passerelle factice** : `APP_FAKE_PAYMENT_ENABLED`, désactivée par défaut en prod, à activer explicitement (`true` dans `.env.prod.local.dist` pour la préproduction sandbox).
- **Données de démo** : service `fixtures` (profil `tools`) avec `CONFIRMER_FIXTURES=oui` et `DEMO_ADMIN_PASSWORD` (≥ 12 caractères) obligatoires.
- **Déploiement** : `bin/deploy-preprod.sh` (verrou, `git pull --ff-only`, sauvegarde `mariadb-dump` dès que la base a des tables, `backups/` en 700, mot de passe via `MYSQL_PWD`, migrations, vérifications HTTP) ; guide pas à pas `docs/devops/vps-preprod.md` (pas d'enregistrement AAAA, checklist de sécurité).
- nginx dev passé en 1.28 (conteneur recréé).

## Raison

Étape 13 du PLAN.md : intégration continue et préparation d'une préproduction reproductible et sûre ; fermeture des points H2/M3 de l'audit de l'étape 12 et correctifs de l'audit de l'étape 13 (choix utilisateur : tout sauf l'épinglage SHA).

## Vérification

`verificateur` : **OK** — lints, `composer phpstan` (0 erreur), `composer cs` (0 fichier), schéma synchronisé, PHPUnit 555 tests / 2072 assertions / 0 skip, `bash -n` du script (shellcheck absent de l'hôte), YAML de la CI et de `compose.prod.yaml` valides, `compose.prod.yaml config` OK avec variables factices, aucun secret réel versionné, en-têtes HTTP conformes. Non vérifié : exécution réelle de la CI sur GitHub, chaîne HTTPS Caddy / Let's Encrypt, VPS réel, envoi SMTP réel, image x86 (build arm64 seulement).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions », « Points ouverts ». `PLAN.md` : étape 13 cochée (CI) ; déploiement préparé, à exécuter quand le VPS existera.

## Message de commit proposé

```
ci: CI GitHub Actions et préparation de la préproduction (étape 13)

- Workflow CI : tests (MariaDB, lints, PHPStan, CS, migrations, PHPUnit)
  et job prod (--no-dev, cache:warmup, lint:container, routes de dev absentes)
- Image PHP de prod, compose.prod.yaml (Caddy HTTPS, worker, réseau db interne)
- nginx/Caddy prod, when@prod (trusted_proxies, cookies Secure, logs info)
- Passerelle factice explicite en prod, mot de passe de démo obligatoire
- Script de déploiement avec sauvegarde, guide VPS pas à pas
- Correctifs de l'audit de l'étape 13

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
