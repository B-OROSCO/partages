# Partages

Recueillir, partager et transmettre les recettes de cuisine et les astuces de nos grands-parents. Chaque fiche garde son histoire : qui l'a transmise, d'où elle vient, l'anecdote qui va avec.

Application PHP : tout hébergement PHP 7.4+ avec MySQL / MariaDB ou PostgreSQL (LWS, formule domaine incluse), mise en ligne par le workflow « Publier sur LWS ».

## Fonctions

- **Recettes** (ingrédients, étapes, durée, portions recalculées) et **astuces** (cuisine, maison, jardin, couture, bricolage, santé douce), avec « transmise par », région, anecdote et photo.
- **Recherche** dans les titres, histoires, textes et ingrédients ; filtres par type, catégorie, région et cercle.
- **Comptes** : inscription libre par e-mail et mot de passe ; lecture des fiches publiques sans compte.
- **Cercles familiaux** : chaque fiche est publique ou réservée à un cercle. On rejoint un cercle avec son code d'invitation (ex. `ABCD-2345`), que le gardien peut renouveler.
- **Favoris**, « Mes fiches », lien direct vers une fiche (`#fiche-12`).
- **Modération** : signalement avec motif ; une fiche signalée 3 fois est masquée jusqu'à la décision d'un modérateur. L'administrateur nomme les modérateurs depuis « Mon compte ».
- **RGPD** : page de confidentialité, suppression du compte et de tout son contenu en libre-service, aucune ressource externe (polices servies par le site).

## Publication sur LWS

- **Automatiquement** : le workflow `.github/workflows/deploy-lws.yml` teste le code puis publie le dossier `public/` par FTP à chaque mise à jour de `main`. Renseignez une fois, dans *Settings → Secrets and variables → Actions*, `FTP_SERVER` et `FTP_USERNAME` (en variables ou en secrets), la variable `FTP_DIR` (dossier web, ex. `htdocs/` ; `FTP_SERVER_DIR` est aussi accepté) et le secret `FTP_PASSWORD`.
- **À la main** : déposez le contenu de `public/` (avec le fichier caché `.htaccess`) dans le dossier web, via le gestionnaire de fichiers LWS ou un client FTP.

## Installation (une seule fois)

1. Dans le panneau LWS, créez une base MySQL (ou PostgreSQL) et notez le serveur, le nom de la base, l'utilisateur et son mot de passe. Activez le certificat SSL gratuit.
2. Par FTP, créez dans le dossier `api/` du site un fichier vide nommé `AUTORISER-INSTALLATION` (sans extension). Sans lui, la page d'installation refuse tout.
3. Ouvrez `https://votre-site/api/install.php`, saisissez la base, votre compte administrateur et, si vous le souhaitez, l'éditeur du site et l'adresse de contact RGPD.
4. La page écrit `api/config.php` sur le serveur (jamais dans le dépôt), crée les tables (préfixe `px_`) et le dossier protégé `api/data/` (photos, sessions), puis se désactive.

Les publications suivantes ne touchent ni `api/config.php` ni `api/data/`.

## Sécurité

- **Site** (`public/.htaccess`) : HTTPS imposé, HSTS, politique de contenu limitée au site, interdiction d'affichage dans un cadre, fichiers cachés et internes (`lib.php`, `config.php`) jamais servis.
- **API** : requêtes SQL préparées, mots de passe hachés (`password_hash`), session PHP en cookie `HttpOnly` rangée dans `api/data/sessions`, en-tête `X-Partages` et POST imposés pour toute modification, 10 essais de connexion ratés par quart d'heure et par adresse IP, photos vérifiées (JPEG) et enregistrées sous un nom aléatoire, fiches de cercle et leurs photos servies uniquement aux membres.

## Tests

```sh
sh tests/run.sh                                         # SQLite, sans rien installer
PX_DB=mysql PX_DB_USER=root PX_DB_PASS=root sh tests/run.sh   # sur une base MySQL vide
```

Le script installe une copie du site dans un dossier temporaire, lance le serveur PHP intégré et joue les parcours principaux (inscription, fiches, cercles, favoris, recherche, signalements, suppression de compte).

## Fichiers

| Fichier | Rôle |
| --- | --- |
| `public/index.html`, `public/assets/` | Interface (JavaScript sans bibliothèque), styles, polices |
| `public/api/index.php` | API : comptes, fiches, photos, favoris, cercles, signalements, modération |
| `public/api/lib.php` | Base de données (MySQL, PostgreSQL, SQLite pour les tests), session, tables |
| `public/api/install.php` | Installation sur le serveur |
| `tests/` | Tests de l'API |
