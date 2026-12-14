[![CI](https://github.com/Tiro-Tupea/TP-WEB2026-Symfony-With-Claude/actions/workflows/ci.yml/badge.svg)](https://github.com/Tiro-Tupea/TP-WEB2026-Symfony-With-Claude/actions/workflows/ci.yml)

# Souffle & Anche — E-Commerce Sandbox (Symfony 7.4 LTS)

Plateforme e-commerce factice, sur le thème des **instruments à vent**, réalisée dans le cadre des cours Webdev 2026. C'est un démonstrateur technique : la logique métier (panier, commande, stock, TVA, workflow) suit les règles d'un code de production, tandis que le paiement, l'expédition et l'envoi d'emails sont simulés.

- **Public cible** : passionnés d'instruments à vent.
- **Famille d'instruments** : instruments à vent.
- **Pays de référence** : Belgique (prix TTC, TVA belge, livraison en Belgique).
- **Langues** : français (défaut) et anglais, pour l'interface publique. Le back-office et le contenu des produits restent en français. Préfixe d'URL `/fr` ou `/en`.

## Stack

Instruments à vent

## Prérequis

- Docker (Docker Desktop, ou Docker Engine sous WSL2 sous Windows 11) et Git.
- Un terminal pour lancer les commandes. Le projet s'exécute **dans les conteneurs** : PHP, Composer et Symfony ne sont pas nécessaires sur la machine hôte.

Guide d'installation pas à pas : [PREREQUIS.md](PREREQUIS.md).

## Démarrage rapide

```bash
docker compose up -d --build
docker compose exec -T php composer install
docker compose exec -T php php bin/console doctrine:migrations:migrate -n
docker compose exec -T php php bin/console doctrine:fixtures:load -n
```

Ensuite :

| Interface | URL |
|---|---|
| Site (français) | http://localhost:8000/fr |
| Site (anglais) | http://localhost:8000/en |
| Back-office | http://localhost:8000/admin |
| phpMyAdmin | http://localhost:8080 |
| Mailpit (emails) | http://localhost:8025 |

**Objectif** : Présentation d'une famille d'instruments de musique à vent. Ce dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Public cible** : Passionnés de musique et d'instruments à vent.

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Par contre, il sera dans un second temps traduit dans des langues étrangères : anglais.

## Documentation

| Document | Contenu |
|---|---|
| [docs/architecture/overview.md](docs/architecture/overview.md) | Architecture, couches, parcours, workflow de commande, sécurité |
| [docs/architecture/database-schema.md](docs/architecture/database-schema.md) | Tables, colonnes, relations, règles de calcul |
| [docs/architecture/traduction.md](docs/architecture/traduction.md) | Traduction : où mettre un texte, parité fr/en, ajouter une langue |
| [docs/architecture/decisions/](docs/architecture/decisions/) | Décisions d'architecture (ADR 0001 à 0006) |
| [docs/devops/docker-setup.md](docs/devops/docker-setup.md) | Services Docker, commandes, base de test, dépannage |
| [PLAN.md](PLAN.md) | Feuille de route du projet |
| [RESUME.md](RESUME.md) | Résumé des commandes Claude Code du cours |
