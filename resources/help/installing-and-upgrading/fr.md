# Installation et mise à niveau

lo-cms s'exécute dans une seule image Docker (nginx et PHP-FPM). Tout ce qu'il conserve (la base de données SQLite, les pièces jointes et les manuels produits) se trouve dans un seul répertoire de données, `/data` dans le conteneur.

## Installer {#installing}

Avec Docker Compose, depuis le dépôt des sources :

```sh
cp .env.example .env        # définir au moins SECURITY_SALT et APP_FULL_BASE_URL
docker compose up -d --build
docker compose logs lo-cms  # le premier démarrage affiche le mot de passe de l'administrateur
```

Sur TrueNAS SCALE, installez `deploy/truenas-custom-app.yaml` comme application personnalisée (Apps › Discover Apps › Custom App › Install via YAML) après avoir changé les valeurs marquées CHANGE. TrueNAS récupère l'image dans un registre : construisez-la à partir du `Dockerfile` du dépôt et poussez-la vers un registre que TrueNAS peut joindre.

Les paramètres essentiels sont des variables d'environnement :

| Variable | Rôle |
|---|---|
| `SECURITY_SALT` | Longue chaîne aléatoire ; chiffre les sessions et les clés d'API stockées. **Ne la changez jamais** après l'installation, sinon les clés stockées deviennent illisibles |
| `APP_FULL_BASE_URL` | L'adresse qu'utilisent les gens, pour les liens dans les courriels |
| `EMAIL_TRANSPORT_DEFAULT_URL`, `EMAIL_FROM` | Le courriel sortant, pour les invitations et les réinitialisations de mot de passe |
| `DATABASE_URL` | MariaDB au lieu de SQLite, par exemple `mysql://user:pass@db/locms` |
| `ADMIN_USERNAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Le premier administrateur |
| `GUEST_ACCESS` | `true` permet aux personnes non connectées de lire le matériel publié |

À sa première connexion, l'administrateur configure l'authentification à deux facteurs.

## Ce qui se passe à chaque démarrage {#setup}

Le conteneur exécute `bin/cake setup` à chaque démarrage : il applique les migrations de la base de données, charge les données de référence (langues, verbes, environnements, listes) si elles manquent et crée le premier administrateur s'il n'y en a aucun. L'exécuter de nouveau ne change rien : un redémarrage est donc toujours sans risque.

Pour une démonstration ou un serveur de formation, définissez `REFERENCE_DATA=true` (ou exécutez `bin/cake setup --reference-data`) : la configuration charge aussi *Responsable d'étage*, un ensemble inventé de compétences et deux tableaux de compétences, s'ils ne sont pas déjà là, et son matériel pédagogique (références, objets d'apprentissage, activités d'apprentissage et un examen) s'il n'y a pas encore de matériel pédagogique, avec le cours *FFW-101* s'il n'y a pas encore de cours.

## Mettre à niveau {#upgrading}

Récupérez le code de la nouvelle version et reconstruisez l'image (`git pull && docker compose up -d --build`) ; sur TrueNAS, poussez la nouvelle image et changez la version dans l'application. Les migrations s'exécutent au démarrage. Sauvegardez d'abord le répertoire de données.

## Sauvegardes {#backups}

Sauvegardez le répertoire de données (avec SQLite, arrêtez le conteneur ou copiez pendant qu'il est inactif) ou la base MariaDB, avec votre fichier `.env` : sans le même `SECURITY_SALT`, les clés d'API stockées ne peuvent pas être lues.
