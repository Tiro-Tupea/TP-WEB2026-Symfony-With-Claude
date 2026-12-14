# Déploiement sur le VPS de préproduction

Guide pas à pas, pensé pour un premier déploiement. La préproduction reste une **sandbox** : la passerelle de paiement est factice (bandeau « Mode démonstration »), aucun vrai paiement n'existe. Le déploiement est **manuel** (script lancé à la main sur le VPS), il n'y a pas de déploiement automatique depuis GitHub.

> Prérequis d'organisation : ne déployer qu'après un passage de l'agent `auditeur-securite` sur la version à publier.

Environnement de développement : [docker-setup.md](docker-setup.md). CI : [github-actions.md](github-actions.md).

## 1. Architecture

```
Internet ──80/443──> Caddy ──HTTP──> nginx ──FastCGI──> php-fpm ──> MariaDB
                     (TLS, HSTS)    (statiques,         (Symfony)     (volume)
                                     sécurité)                  worker Messenger ──> MariaDB
```

| Service | Image | Rôle | Exposé |
|---|---|---|---|
| `caddy` | `caddy:2-alpine` | HTTPS (Let's Encrypt automatique), redirection HTTP vers HTTPS, HSTS | ports 80, 443 (et 443/udp) |
| `nginx` | build `docker/php/Dockerfile.prod` (cible `nginx`) | Fichiers statiques (`public/`), uploads, en-têtes de sécurité ; délègue le PHP | réseau interne seulement |
| `php` | build `docker/php/Dockerfile.prod` (cible `php`) | PHP-FPM 8.5, code copié dans l'image, opcache sans revalidation | réseau interne seulement |
| `worker` | même image que `php` | `messenger:consume async` : envoie les emails mis en file | aucun |
| `database` | `mariadb:11.4` | Données, volume `database_data` ; `root` limité à `localhost` (sauvegardes par `exec`), l'application utilise l'utilisateur `app` | **aucun port publié**, réseau `db` sans accès à Internet |
| `init` | même image que `php` | Tâche unique au démarrage : droits d'écriture sur les volumes | aucun |
| `fixtures` | cible `tools` | Outil ponctuel (profil `tools`), jamais démarré par `up` | aucun |

Réseaux : `edge` (Caddy, nginx), `internal` (nginx, php, worker : php et worker ont une sortie Internet pour le SMTP) et `db` (`internal: true`, sans sortie : base, php, worker, fixtures).

Volumes nommés : `database_data` (base), `uploads` (`public/uploads/products`, écrit par php, lu par nginx), `media_cache` (miniatures LiipImagine, idem), `sessions` (sessions PHP : les paniers survivent aux déploiements), `caddy_data` (certificats, **à conserver**), `caddy_config`.

Choix de conception :

- **`compose.prod.yaml` autonome** et non une surcharge de `compose.yaml` : le dev monte le code en volume, publie des ports et embarque phpMyAdmin et Mailpit ; une surcharge devrait tout retirer et resterait fragile. Les deux fichiers n'ont rien en commun.
- **Une seule `Dockerfile.prod`, plusieurs cibles** (`php`, `nginx`, `tools`) : l'image nginx récupère les assets compilés dans l'étape de build, donc nginx et php voient les mêmes fichiers. Le `Dockerfile` de dev n'est pas modifié.
- **HSTS dans Caddy, pas dans nginx** : Caddy termine le TLS et sait qu'il répond en HTTPS ; nginx ne reçoit que du HTTP interne. Un seul en-tête, au bon endroit.
- **Domaine par variable** (`APP_DOMAIN`) : nginx (bloc `server_name`) et Caddy le lisent dans `.env.prod.local`. Les requêtes dont l'en-tête `Host` n'est pas ce domaine sont rejetées à trois niveaux : Caddy coupe la connexion HTTP (`http:// { abort }`) et n'a de certificat que pour le domaine ; nginx coupe aussi (bloc par défaut, `return 444`) ; Symfony refuse enfin (`TRUSTED_HOSTS`).
- **Emails** : en prod, les emails sont mis en file dans la base (transport Doctrine `async`), dans la même transaction que le changement de statut, puis envoyés par le `worker`. En dev et test ils partent en `sync`.

## 2. Prérequis du VPS

- Debian 13 ou Ubuntu 24.04 LTS, **2 Go de RAM** minimum, 20 Go de disque.
- Une adresse IPv4 publique (IPv6 facultative).
- Un nom de domaine (ou sous-domaine) dont vous gérez le DNS.
- Un accès SSH root ou sudo fourni par l'hébergeur.

## 3. DNS

Chez votre registrar, créer un enregistrement **A** de `preprod.exemple.org` vers l'IP (IPv4) du VPS. Vérifier la propagation avant le premier déploiement (Let's Encrypt en a besoin) :

```bash
dig +short preprod.exemple.org     # doit afficher l'IP du VPS
dig +short AAAA preprod.exemple.org   # doit ne rien afficher
```

> **Ne créez PAS d'enregistrement AAAA (IPv6).** Docker publie les ports 80/443 de Caddy par son `docker-proxy` : pour le trafic IPv6, la connexion arrive à Caddy depuis l'adresse de la passerelle Docker, et **tous les clients IPv6 apparaissent avec la même IP**. Les limiteurs par IP (connexion, inscription, commande) seraient alors **partagés par tous ces visiteurs** : un seul abus bloquerait tout le monde. Tant que l'IPv6 n'est pas configurée proprement (Docker avec `ip6tables`, ou proxy hôte qui préserve l'IP), rester en IPv4 seul.

## 4. Durcissement minimal du VPS

Se connecter en root une première fois, puis :

```bash
# 1. Utilisateur non root avec sudo
adduser deploy
usermod -aG sudo deploy

# 2. Clé SSH : depuis VOTRE poste (pas depuis le VPS)
ssh-copy-id deploy@IP_DU_VPS
```

Tester `ssh deploy@IP_DU_VPS` dans un **second terminal** avant de continuer. Puis, sur le VPS, interdire la connexion root et les mots de passe :

```bash
sudo tee /etc/ssh/sshd_config.d/99-durcissement.conf >/dev/null <<'EOF'
PermitRootLogin no
PasswordAuthentication no
EOF
sudo sshd -t && sudo systemctl restart ssh
```

Pare-feu `ufw` limité à SSH, HTTP et HTTPS :

```bash
sudo apt update && sudo apt install -y ufw
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow 22/tcp
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp      # HTTP/3 (facultatif)
sudo ufw enable
sudo ufw status
```

> Docker modifie `iptables` directement et **contourne `ufw`** pour les ports qu'il publie. Ce n'est pas un problème ici : seuls 80 et 443 sont publiés (par Caddy), la base n'a aucun port publié. Ne jamais ajouter de `ports:` à `database`, `php` ou `nginx`.

Mises à jour de sécurité automatiques :

```bash
sudo apt install -y unattended-upgrades
sudo dpkg-reconfigure -plow unattended-upgrades     # répondre « Oui »
```

## 5. Installer Docker

Dépôt officiel Docker (fonctionne pour Debian et Ubuntu) :

```bash
sudo apt update && sudo apt install -y ca-certificates curl git
sudo install -m 0755 -d /etc/apt/keyrings
. /etc/os-release
sudo curl -fsSL "https://download.docker.com/linux/${ID}/gpg" -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/${ID} ${VERSION_CODENAME} stable" \
  | sudo tee /etc/apt/sources.list.d/docker.list >/dev/null
sudo apt update
sudo apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo usermod -aG docker deploy      # puis se déconnecter / reconnecter
docker compose version
```

Au besoin, suivre la documentation officielle à jour : https://docs.docker.com/engine/install/.

> Appartenir au groupe `docker` équivaut à avoir les droits root sur la machine : ne l'accorder qu'à l'utilisateur de déploiement.

## 6. Récupérer le dépôt et configurer l'environnement

```bash
git clone https://github.com/<compte>/<depot>.git ~/app
cd ~/app
cp .env.prod.local.dist .env.prod.local
chmod 600 .env.prod.local
nano .env.prod.local
```

(Pour un dépôt privé : créer une clé de déploiement en lecture seule, ou un jeton d'accès, côté GitHub.)

Générer les secrets (un par variable, ne jamais les réutiliser entre variables) :

```bash
openssl rand -hex 32     # APP_SECRET
openssl rand -hex 24     # DB_PASSWORD
openssl rand -hex 24     # DB_ROOT_PASSWORD
```

Variables à renseigner dans `.env.prod.local` (pas de guillemets) :

| Variable | Exemple | Remarque |
|---|---|---|
| `APP_DOMAIN` | `preprod.exemple.org` | Sans `https://` |
| `ACME_EMAIL` | `vous@exemple.org` | Alertes Let's Encrypt |
| `APP_SECRET` | (hex 64 caractères) | Ne plus le changer : invalide les cookies « se souvenir de moi » et les liens de suivi signés |
| `TRUSTED_HOSTS` | `^preprod\.exemple\.org$` | Regex ; points échappés |
| `DEFAULT_URI` | `https://preprod.exemple.org` | Liens des emails |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | (hex) | Valeurs distinctes |
| `MAILER_DSN` | `null://null` ou `smtp://user:mdp@smtp.exemple.org:587` | Voir ci-dessous |
| `HSTS_MAX_AGE` | `300` | Commencer court, voir la checklist |
| `APP_FAKE_PAYMENT_ENABLED` | `true` | **Obligatoire.** Passerelle factice : `true` en préproduction sandbox |
| `DEMO_ADMIN_PASSWORD` | (aléatoire) | Seulement pour charger les données de démo (§ 12) |
| `ACME_CA` | (défaut) | Autorité de test : voir § 7 |

`.env.prod.local` est ignoré par Git (motif `.env.*.local`) et exclu des images (`.dockerignore`) : **ne jamais le committer ni le copier ailleurs que sur le VPS**.

Emails : avec `MAILER_DSN=null://null`, les emails sont mis en file puis jetés par le worker (aucun email n'est envoyé, mais le circuit complet fonctionne). Pour de vrais envois, renseigner le DSN d'un service SMTP. Si les emails sont refusés, noter que l'expéditeur par défaut (`app.mailer.from` dans `config/services.yaml`) est un domaine fictif : à remplacer par une adresse du domaine autorisé chez votre fournisseur SMTP.

Pour raccourcir les commandes suivantes, ajouter à `~/.bashrc` :

```bash
alias dcp='docker compose --env-file .env.prod.local -f compose.prod.yaml'
```

(puis `source ~/.bashrc`, depuis `~/app`). Dans la suite, `dcp` désigne cette commande.

## 7. Premier déploiement

Conseil : valider d'abord avec l'autorité de **test** de Let's Encrypt (pas de limite de débit, certificat non reconnu par les navigateurs). Dans `.env.prod.local` :

```
ACME_CA=https://acme-staging-v02.api.letsencrypt.org/directory
```

Puis :

```bash
cd ~/app
./bin/deploy-preprod.sh
```

Le script : vérifie `.env.prod.local`, fait `git pull --ff-only`, construit les images (première fois : 5 à 10 minutes), démarre la base, **sauvegarde la base si elle existait déjà**, applique les migrations, démarre ou met à jour les services, puis vérifie `GET /` (200) et `/_profiler` (404) depuis nginx.

Vérifier :

```bash
dcp ps                            # database, nginx, php healthy ; worker, caddy up
curl -I https://preprod.exemple.org/       # -k tant que l'autorité de test est utilisée
```

Quand tout fonctionne avec l'autorité de test : supprimer la ligne `ACME_CA` (ou remettre `https://acme-v02.api.letsencrypt.org/directory`), puis :

```bash
dcp up -d --force-recreate caddy
```

Le certificat réel est obtenu en quelques secondes ; suivre `dcp logs -f caddy`.

### Créer le premier administrateur

Le dépôt ne fournit aucun administrateur en préproduction. Recommandé (sans données de démo) :

1. S'inscrire normalement sur `https://preprod.exemple.org/fr/inscription`.
2. Donner le rôle administrateur à ce compte :

```bash
dcp exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot app' <<'SQL'
UPDATE user SET roles = '["ROLE_ADMIN"]' WHERE email = 'vous@exemple.org';
SQL
```

3. Se reconnecter ; l'accès à `/admin` est alors possible.

Alternative : charger les données de démo (§ 12) avec un mot de passe de démo choisi par vous (`DEMO_ADMIN_PASSWORD`), le compte `admin@example.com` est alors administrateur. Le mot de passe public `demo1234` n'est jamais utilisé sur le serveur.

## 8. Mises à jour

Sur le VPS, après avoir poussé (et audité) la nouvelle version sur la branche déployée :

```bash
cd ~/app
./bin/deploy-preprod.sh
```

Le script est **relançable sans risque** : sans changement, rien n'est recréé. Il refuse de s'exécuter s'il existe des modifications locales non committées. Options : `--no-pull` (ne pas faire `git pull`), `--no-backup` (déconseillé).

Dans l'image, le cache Symfony est préchauffé et opcache ne revalide pas les fichiers : aucun `cache:clear` n'est nécessaire, une nouvelle image suffit. Les images de démo embarquées ne sont copiées dans le volume `uploads` qu'à sa création : une image de démo ajoutée plus tard n'apparaît pas toute seule.

## 9. Sauvegarde et restauration

**Sauvegarde automatique** à chaque déploiement : `backups/app-AAAAMMJJ-HHMMSS-<commit>.sql.gz` (dossier en mode 700, fichiers en mode 600, 14 conservées ; une base non vide est toujours sauvegardée, même si son conteneur était arrêté). Le script s'arrête si la sauvegarde échoue.

**Sauvegarde manuelle** (le mot de passe reste dans le conteneur, passé par `MYSQL_PWD` et non par `-p`, qui serait visible dans la liste des processus ; `umask 077` rend le fichier illisible pour les autres utilisateurs) :

```bash
umask 077; mkdir -p backups && chmod 700 backups
dcp exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --routines --events app' \
  | gzip > backups/manuelle-$(date +%Y%m%d-%H%M%S).sql.gz
```

Les uploads (`uploads`) ne sont pas dans cette sauvegarde. En préproduction (images de démo, peu de téléversements) ce n'est pas critique ; sinon sauvegarder le volume :

```bash
umask 077
docker run --rm --user "$(id -u):$(id -g)" -v souffle-preprod_uploads:/data:ro -v "$PWD/backups":/backup alpine \
  tar czf /backup/uploads-$(date +%Y%m%d).tar.gz -C /data .
```

Pensez à copier `backups/` hors du VPS de temps en temps (`scp`/`rsync`) : une sauvegarde sur la même machine ne protège pas de la perte de la machine.

**Restauration** (le dump contient `DROP TABLE IF EXISTS` : il remplace les données actuelles). **Opération destructive : elle écrase la base actuelle.**

```bash
dcp stop php worker                       # plus d'écritures pendant la restauration
gzip -dc backups/app-AAAAMMJJ-HHMMSS-xxxxxxx.sql.gz \
  | dcp exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot app'
dcp start php worker
```

## 10. Retour arrière

1. Repérer la version précédente : le script l'affiche à la fin (« Retour arrière si besoin : `git checkout <sha>` … »), ou `git log --oneline`.
2. Revenir au code précédent :

```bash
git checkout <sha-precedent>
./bin/deploy-preprod.sh --no-pull
```

3. **Si la nouvelle version avait appliqué une migration** qui n'est pas compatible avec l'ancien code, restaurer aussi la base avec la sauvegarde faite juste avant (§ 9) : les migrations ne sont jamais annulées automatiquement.
4. Pour repartir ensuite de la branche : `git checkout <branche>` (le `git pull` du script ne fonctionne pas en `HEAD` détaché).

## 11. Logs, worker et exploitation

```bash
dcp ps                                   # état et santé
dcp logs -f --tail=100 php               # application (JSON : erreurs, + accès php-fpm)
dcp logs -f --tail=100 nginx caddy       # accès HTTP, certificats
dcp logs -f --tail=100 worker            # emails
```

Niveau des journaux : en prod, Monolog n'écrit que sur erreur (tampon `fingers_crossed`) et, à ce moment-là, vide le tampon au niveau `info` (et non `debug`). Choix : le niveau `debug` emporterait les requêtes SQL avec leurs paramètres (emails, hachages) ; `info` garde les événements de sécurité (échecs de connexion) utiles à l'audit, ce qu'une exclusion du canal `security` aurait supprimé.

**URL signées et journaux d'accès.** Le lien de suivi d'une commande invitée (`/fr/commande/{id}/suivi?...&_hash=...`, ou `/en/…`) est une URL signée : quiconque la lit tant qu'elle est valide accède à la commande. Pour qu'elle ne traîne pas dans les journaux, nginx journalise sans query string (`$uri`) et Caddy efface le paramètre `_hash`. Par prudence, la **rotation des journaux est obligatoire** (ci-dessous : 5 fichiers de 10 Mo par conteneur) et leur durée de vie doit rester inférieure à la validité du lien (7 jours). Un changement de `APP_SECRET` invalide d'un coup tous les liens signés déjà émis.

Les journaux de l'application vont sur `stderr` au format JSON (Monolog) : ils sont lus par `docker compose logs`. Configurer la rotation du pilote de log Docker (`/etc/docker/daemon.json` : `{"log-driver":"json-file","log-opts":{"max-size":"10m","max-file":"5"}}`, puis `sudo systemctl restart docker`).

**Worker** : `messenger:consume async --time-limit=3600 --memory-limit=256M`. Il s'arrête proprement après une heure ou si la mémoire dépasse 256 Mo, puis Docker le relance (`restart: unless-stopped`). S'il redémarre en boucle, lire `dcp logs worker`. Si la table `messenger_messages` n'existe pas, les migrations n'ont pas été appliquées.

```bash
dcp exec php php bin/console messenger:stats            # messages en attente / en échec
dcp exec php php bin/console messenger:failed:show      # messages en échec (après 3 tentatives)
dcp exec php php bin/console messenger:failed:retry     # les rejouer
```

Commandes console dans l'application :

```bash
dcp exec php php bin/console debug:router
dcp exec php php bin/console doctrine:migrations:status
```

## 12. Données de démonstration (facultatif)

L'image de production est construite **sans** les dépendances de dev : elle ne contient ni Foundry ni les fixtures. Le plus sûr est de **ne rien charger** et de créer ses propres données dans `/admin`. Si vous voulez le catalogue de démonstration (produits, commandes d'exemple), un conteneur ponctuel basé sur une image de dev est fourni (service `fixtures`, profil `tools`, jamais démarré par `up`).

> **DESTRUCTIF** : `doctrine:fixtures:load` **vide toutes les tables** (utilisateurs, commandes, produits…) avant de recharger les données. À n'utiliser que sur une base neuve ou jetable. Le service refuse de s'exécuter sans `CONFIRMER_FIXTURES=oui`.

Renseigner d'abord dans `.env.prod.local` un mot de passe de démo **propre à ce serveur** (12 caractères minimum) :

```bash
echo "DEMO_ADMIN_PASSWORD=$(openssl rand -base64 18)" >> .env.prod.local     # puis noter la valeur
```

```bash
CONFIRMER_FIXTURES=oui dcp --profile tools run --rm fixtures
```

Le service **refuse de s'exécuter** sans `CONFIRMER_FIXTURES=oui` ni sans `DEMO_ADMIN_PASSWORD` (12 caractères minimum). Tous les comptes de démo (`admin@example.com`, `client@example.com` et les autres clients) reçoivent ce mot de passe, jamais `demo1234`. Le premier appel construit l'image `tools` (installation des dépendances de dev, quelques minutes).

> Pourquoi : `demo1234` figure dans le dépôt et serait connu de tous. Si, malgré tout, des comptes ont été créés avec lui, changer le mot de passe tout de suite :

```bash
# 1. Calculer le hachage (saisir le nouveau mot de passe)
dcp run --rm --no-deps php php bin/console security:hash-password
# 2. L'appliquer : remplacer HASH par le hachage affiché (heredoc entre quotes : les $ restent littéraux)
dcp exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot app' <<'SQL'
UPDATE user SET password = 'HASH' WHERE email = 'admin@example.com';
SQL
```

Le plus simple et sûr reste de ne pas charger les fixtures sur un serveur public.

## 13. Passerelle de paiement factice

Son activation est **explicite** : sans `APP_FAKE_PAYMENT_ENABLED`, elle est désactivée en prod, et `compose.prod.yaml` exige la variable. Elle reste **active** en préproduction (`APP_FAKE_PAYMENT_ENABLED=true` dans `.env.prod.local`) : la page de paiement affiche le bandeau « Mode démonstration », aucun débit réel. Avec `APP_FAKE_PAYMENT_ENABLED=false`, les pages `/paiement/*` répondent 404 (aucune commande ne peut alors être payée : à réserver à un environnement où une vraie passerelle existerait).

## 14. Checklist de sécurité avant d'ouvrir l'accès

À faire dans l'ordre, après un déploiement réussi et **avant de communiquer l'adresse** :

- [ ] `APP_ENV=prod` et `APP_DEBUG=0` dans le conteneur : `dcp exec php printenv APP_ENV APP_DEBUG` affiche `prod` et `0`.
- [ ] `/_profiler`, `/_wdt/x`, `/_error/404` : réponse **404** (`curl -s -o /dev/null -w '%{http_code}\n' https://preprod.exemple.org/_profiler`). Le script de déploiement vérifie `/_profiler`.
- [ ] HTTPS valide avec le **vrai** certificat (autorité de test retirée) ; `http://preprod.exemple.org` redirige vers `https://`.
- [ ] HSTS présent : `curl -sI https://preprod.exemple.org/ | grep -i strict-transport`. Démarré à `max-age=300` ; une fois tout validé, passer `HSTS_MAX_AGE=31536000` dans `.env.prod.local` puis `dcp up -d caddy`. (Un HSTS long est difficile à annuler : ne l'activer qu'une fois certain du domaine.)
- [ ] Cookies `Secure` : `curl -sI -X POST -d 'x=1' https://preprod.exemple.org/fr/connexion | grep -i set-cookie` montre `secure; httponly; samesite=lax`.
- [ ] **Aucun enregistrement AAAA (IPv6)** pour le domaine (`dig +short AAAA preprod.exemple.org` vide) : sinon tous les clients IPv6 partageraient la même IP et les limiteurs par IP (§ 3).
- [ ] Ports ouverts : seuls 22, 80 et 443 répondent depuis Internet (`nmap IP_DU_VPS` depuis un autre poste) ; `dcp ps` ne montre aucun port publié pour `database`, `php`, `nginx`, `worker`.
- [ ] Un hôte inconnu est refusé : `curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: autre.exemple' http://IP_DU_VPS/` ne renvoie pas de page (réponse vide, connexion coupée par Caddy, code `000`).
- [ ] `.env.prod.local` en mode `600`, absent de Git (`git status` propre), secrets propres à ce serveur ; `APP_SECRET` n'est pas celui de dev.
- [ ] Mots de passe de démo changés ou comptes de démo absents (§ 12).
- [ ] SSH par clé uniquement, `ufw` actif, mises à jour automatiques actives.
- [ ] Une sauvegarde existe dans `backups/` et une restauration a été essayée au moins une fois.

## 15. Dépannage

| Symptôme | Piste |
|---|---|
| Le script s'arrête : « `X` est vide ou absent » | Compléter `.env.prod.local` |
| `Untrusted Host` / erreur 400 | `TRUSTED_HOSTS` ne correspond pas au domaine (regex, points échappés) |
| Pas de certificat, `dcp logs caddy` parle de défi échoué | DNS non propagé, ports 80/443 fermés (`ufw`, pare-feu de l'hébergeur), ou limite de débit : repasser par l'autorité de test |
| Boucle de redirections / liens en `http://` | `TRUSTED_PROXIES` (défaut `private_ranges`) ; vérifier que l'accès passe bien par Caddy |
| Tout le monde est bloqué par les limiteurs (connexion, inscription, commande) | Même cause : l'IP vue par Symfony est celle du proxy, `TRUSTED_PROXIES` ne couvre pas le réseau Docker |
| Miniatures en 404 | Volume `media_cache` ; relancer `dcp up -d` (la tâche `init` rétablit les droits) |
| Upload refusé | Limite à 2 Mo (php) / 3 Mo (nginx, `client_max_body_size`) |
| Emails jamais reçus | `MAILER_DSN` ; `dcp logs worker` ; `messenger:failed:show` |
| Connecté puis déconnecté tout de suite | Cookies `Secure` : accéder uniquement en HTTPS |
| `no space left on device` | `docker system df` ; `docker image prune -f` (supprime les images inutilisées, pas les volumes) |

> `docker compose down -v` et `docker volume rm` **suppriment définitivement** la base et les uploads : ne jamais les lancer sur le VPS sans sauvegarde.
