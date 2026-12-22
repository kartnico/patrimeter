# Installer sur un NAS Synology

Patrimeter s'installe sur un NAS Synology avec l'image et le `compose.yaml` de chaque version, comme dans
[Installer avec Docker](docker.md) : Container Manager fait tourner les trois conteneurs, et le proxy inversé de DSM
les publie en HTTPS, avec un certificat Let's Encrypt. Les commandes se lancent en SSH, en root.

## 1. Prérequis

- **DSM 7.2** ou plus récent, avec le paquet **Container Manager** à jour (**Centre de paquets**) : la commande
  `docker compose` y existe depuis la version 24.0.2-1542.
- Un NAS à **processeur Intel ou AMD** (x86_64), indiqué dans **Panneau de configuration > Centre d'infos** : l'image
  n'est publiée que pour cette architecture, et ne tourne pas sur les modèles à processeur ARM.
- Un **nom de domaine** qui pointe vers le NAS, par exemple une adresse en `synology.me` (**Panneau de configuration >
  Accès externe > DDNS**), avec les ports 80 et 443 du routeur redirigés vers le NAS : HTTPS est obligatoire, et
  Let's Encrypt vérifie le nom par le port 80.
- Le **service SSH** activé (**Panneau de configuration > Terminal & SNMP**), et un compte du groupe
  `administrators`.
- Facultatif : un serveur SMTP, pour les e-mails (inscriptions, mot de passe oublié, alertes).

## 2. Installer

Téléchargez `compose.yaml` et `patrimeter.env.example` depuis le dossier `docker/` du dépôt GitHub public
(<https://github.com/kartnico/patrimeter/tree/main/docker>). Avec **File Station**, créez un dossier `patrimeter`
dans le dossier partagé `docker`, que Container Manager a créé, et déposez-y les deux fichiers. Réservez ce dossier
partagé aux administrateurs : `patrimeter.env` contiendra les secrets de l'instance.

Connectez-vous en SSH avec le compte administrateur, puis ouvrez une session root par `sudo -i`, seule sur sa ligne :
elle demande le mot de passe du compte. Remplacez `volume1` ci-dessous par le volume du dossier partagé `docker` s'il
est ailleurs.

```sh
# Dossier de l'installation, avec les deux fichiers déposés
cd /volume1/docker/patrimeter
# Image publiée, et port du conteneur ouvert au seul proxy inversé de DSM
printf 'PATRIMETER_IMAGE=docker.io/kartnico/patrimeter:latest\nPATRIMETER_PORT=127.0.0.1:8080\n' > .env
cp patrimeter.env.example patrimeter.env
# Deux secrets à recopier dans patrimeter.env : APP_SECRET, puis AUTH_SECRET_KEY
openssl rand -hex 32
openssl rand -base64 32
```

Ouvrez `patrimeter.env` avec `vi`, ou avec l'**Éditeur de texte** de DSM (Centre de paquets), et renseignez :

- `APP_SECRET` et `AUTH_SECRET_KEY` : les deux valeurs affichées ;
- `DEFAULT_URI` : l'adresse publique du site, en `https://` ;
- `SMTP_*`, `MAIL_FROM` et `ADMIN_EMAIL`, pour les e-mails.

`TRUSTED_PROXIES` reste tel quel : ses plages d'adresses comprennent le réseau Docker par lequel le proxy inversé de
DSM joint le conteneur. Gardez une copie de `patrimeter.env` hors du NAS : sans `AUTH_SECRET_KEY`, les utilisateurs
doivent reconfigurer leur application d'authentification.

## 3. Démarrer

```sh
cd /volume1/docker/patrimeter
# Téléchargement de l'image, puis démarrage des trois services
docker compose up -d
# État des services : « app » doit être « healthy »
docker compose ps
```

Les trois conteneurs apparaissent aussi dans **Container Manager**, onglet **Conteneur**, avec leur journal. Seul `app`
a une sonde HTTP : `scheduler` et `backup` tournent sans la mention `healthy`.

## 4. Publier en HTTPS

**Certificat** : **Panneau de configuration > Sécurité > Certificat**, bouton **Ajouter**, puis un nouveau certificat
de Let's Encrypt pour le nom du site, par exemple `patrimeter.example.fr`.

**Proxy inversé** : **Panneau de configuration > Portail de connexion > Avancé > Proxy inversé**, bouton **Créer** :

- source : protocole HTTPS, nom d'hôte `patrimeter.example.fr`, port 443 ;
- destination : protocole HTTP, nom d'hôte `127.0.0.1`, port 8080.

Aucun en-tête personnalisé n'est nécessaire : DSM transmet le nom du site, l'adresse du visiteur et le protocole
(`Host`, `X-Forwarded-For`, `X-Forwarded-Proto`). Revenez ensuite dans **Certificat**, bouton **Paramètres**, pour
attribuer le certificat de Let's Encrypt à `patrimeter.example.fr`. Si le pare-feu de DSM est activé, il doit laisser
passer les ports 80 et 443. Si un autre service occupe déjà le port 8080, prenez-en un autre dans `.env`
(`PATRIMETER_PORT=127.0.0.1:8081`) et dans la destination, puis relancez `docker compose up -d`.

Ouvrez enfin `https://patrimeter.example.fr` : l'**assistant d'installation** vérifie la configuration (HTTPS, adresse
du site, envoi des e-mails, alertes) et crée le **compte d'administration** avec un **code d'installation** (valable
24 heures), affiché dans votre session SSH, jamais dans le journal du conteneur :

```sh
cd /volume1/docker/patrimeter
docker compose exec app patrimeter-console app:admin:setup-code
```

Si l'assistant signale que Patrimeter ne voit pas HTTPS, ajoutez à la règle du proxy inversé, onglet **En-tête
personnalisé**, l'en-tête `X-Forwarded-Proto` de valeur `https`. Les utilisateurs et les réglages se gèrent ensuite
comme avec Docker ([Installer avec Docker, § 3](docker.md#3-demarrer)).

## 5. Mettre à jour

Lisez d'abord la rubrique **Installation** du [CHANGELOG](../CHANGELOG.md) pour chaque version plus récente.

```sh
cd /volume1/docker/patrimeter
# Image de la dernière version
docker compose pull
# Redémarrage : le conteneur « app » sauvegarde la base, puis applique les migrations
docker compose up -d
```

Étiquettes de l'image et retour à la version précédente : [Installer avec Docker, § 4](docker.md#4-mettre-a-jour).

## 6. Sauvegarder hors du NAS

Le service `backup` garde 30 archives de la base dans le volume Docker `backups`, hors des dossiers partagés : Hyper
Backup ne les voit pas. Pour en déposer une copie chiffrée dans le dossier de l'installation, créez d'abord une paire de
clés age hors du NAS et gardez la clé privée en lieu sûr ([sauvegarde, § 2](backup.md#2-copie-hors-du-serveur)).

À côté de `compose.yaml`, créez ensuite `compose.override.yaml`, que `docker compose` lit avec lui, en remplaçant
`age1…` par la clé publique. Ces réglages ne concernent que le service `backup`, le seul à avoir le dossier
`/offsite`.

```yaml
# Copie chiffrée de chaque sauvegarde quotidienne dans le dossier offsite de l'installation
services:
  backup:
    environment:
      PATRIMETER_BACKUP_AGE_RECIPIENTS: age1…
      PATRIMETER_BACKUP_COPY: cp -t /offsite
    volumes:
      - ./offsite:/offsite
```

```sh
cd /volume1/docker/patrimeter
mkdir -p offsite
# Nouvelle configuration, puis sauvegarde immédiate
docker compose up -d
docker compose exec backup patrimeter-backup
# L'archive chiffrée (.age) doit y être
ls -l offsite
```

Dans **Hyper Backup**, sauvegardez ensuite le dossier `docker/patrimeter` vers une destination hors du NAS (disque
USB, autre NAS, stockage en ligne), avec le **chiffrement côté client** : ce dossier contient aussi `patrimeter.env`.
Une copie s'ajoute chaque jour à `offsite` : supprimez de temps en temps les plus anciennes.

Pour restaurer une archive, suivez [Installer avec Docker, § 5](docker.md#5-sauvegarder-et-restaurer) depuis
`/volume1/docker/patrimeter`. Une copie chiffrée se déchiffre d'abord sur la machine de la clé privée
([sauvegarde, § 2](backup.md#2-copie-hors-du-serveur)) ; déposée dans `offsite`, elle se restaure sous le nom
`/offsite/patrimeter-AAAAMMJJ-HHMMSS.sqlite.gz`.
