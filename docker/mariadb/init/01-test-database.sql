-- Initialisation de la base de test PHPUnit (dev uniquement).
--
-- Doctrine suffixe le nom de la base en environnement de test
-- (`dbname_suffix: _test`) : l'application utilise donc `app_test`.
-- L'utilisateur `app` (créé par l'image via MARIADB_USER) n'a de droits
-- que sur `app` : on crée `app_test` et on lui en donne l'accès.
--
-- ATTENTION : les scripts de /docker-entrypoint-initdb.d ne s'exécutent
-- qu'à la première initialisation du volume `database_data` (volume vide).
-- Sur un volume existant, appliquer ces instructions à la main (en root).

CREATE DATABASE IF NOT EXISTS `app_test`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

-- Le `_` est échappé : sinon c'est un joker SQL (un caractère quelconque).
-- Le `%` final couvre aussi d'éventuelles bases parallèles (ex. `app_test2`).
GRANT ALL PRIVILEGES ON `app\_test%`.* TO 'app'@'%';

FLUSH PRIVILEGES;
