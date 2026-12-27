# Installer avec Docker

Patrimeter tourne dans trois conteneurs décrits par `compose.yaml` : l'application, les tâches planifiées et la
sauvegarde quotidienne. Un quatrième s'y ajoute s'il publie lui-même le site en HTTPS. Les commandes se lancent en
**root** (ou avec un utilisateur du groupe `docker`). Sur un NAS Synology :
[Installer sur un NAS Synology](synology.md).

## 1. Prérequis

- Linux avec **Docker** et **Docker Compose** (ou Podman 4.7 et plus récent, avec `podman compose`).
- Un **nom de domaine** pour le site, et de quoi le publier en HTTPS, obligatoire : les ports 80 et 443 du serveur, ou
  un proxy inverse ([§ 3](#3-publier-en-https)).
- Facultatif : un serveur SMTP, pour les e-mails (inscriptions, mot de passe oublié, alertes).

## 2. Installer

Téléchargez les deux fichiers de la dernière version, puis préparez la configuration :

```sh
# Dossier de l'installation
mkdir -p /srv/patrimeter-docker
cd /srv/patrimeter-docker
# Les deux fichiers de la dernière version, publiés sur GitHub
curl -fsSLO https://raw.githubusercontent.com/kartnico/patrimeter/main/docker/compose.yaml
curl -fsSLO https://raw.githubusercontent.com/kartnico/patrimeter/main/docker/patrimeter.env.example
# Configuration à partir du modèle, lisible par root seulement
printf 'PATRIMETER_IMAGE=docker.io/kartnico/patrimeter:latest\n' > .env
cp patrimeter.env.example patrimeter.env
chmod 600 patrimeter.env
# Deux secrets à recopier dans patrimeter.env : APP_SECRET, puis AUTH_SECRET_KEY
openssl rand -hex 32
openssl rand -base64 32
```

Dans `patrimeter.env`, renseignez aussi :

- `DEFAULT_URI` : l'adresse publique du site, en `https://` ;
- `SMTP_*`, `MAIL_FROM` et `ADMIN_EMAIL`, pour les e-mails.

Gardez une copie de `patrimeter.env` hors du serveur : sans `AUTH_SECRET_KEY`, les utilisateurs doivent reconfigurer
leur application d'authentification.

## 3. Publier en HTTPS

Choisissez **une** des trois façons. Pour en changer plus tard : `docker compose down`, modifiez `.env`, puis
redémarrez.

### 3.1 Avec un certificat de Let's Encrypt

Patrimeter demande un certificat gratuit, puis le renouvelle tout seul. Le nom du site doit pointer vers le serveur, et
les ports 80 et 443 être ouverts depuis Internet : Let's Encrypt vérifie le nom par le port 80. En l'activant, vous
acceptez ses [conditions](https://letsencrypt.org/repository/).

```sh
cd /srv/patrimeter-docker
# HTTPS par Let's Encrypt ; le port 8080, en HTTP, reste réservé au serveur lui-même
printf 'COMPOSE_PROFILES=letsencrypt\nPATRIMETER_PORT=127.0.0.1:8080\n' >> .env
```

### 3.2 Avec votre propre certificat

```sh
cd /srv/patrimeter-docker
# Dossier du certificat, lisible par root seulement
install -d -m 0700 certificate
# HTTPS avec ce certificat ; le port 8080, en HTTP, reste réservé au serveur lui-même
printf 'COMPOSE_PROFILES=certificate\nPATRIMETER_PORT=127.0.0.1:8080\n' >> .env
```

Déposez dans ce dossier `certificate.pem`, le certificat suivi de sa chaîne, et `key.pem`, sa clé privée sans mot de
passe. Quand vous les remplacez, Patrimeter les relit dans la minute, sans redémarrage.

### 3.3 Derrière votre proxy inverse

Le conteneur sert le site en HTTP sur le port 8080, et le proxy inverse le publie en HTTPS. Indiquez son adresse dans
`patrimeter.env`, à `TRUSTED_PROXIES`. Exemple avec nginx sur la même machine ; son format de journal `patrimeter`, qui
masque les jetons à usage unique des adresses, est défini dans `patrimeter-limits.conf` :

```sh
# Format de journal et limites de Patrimeter, dans le contexte http de nginx
curl -fsSL -o /etc/nginx/conf.d/patrimeter-limits.conf \
    https://raw.githubusercontent.com/kartnico/patrimeter/main/docs/nginx/patrimeter-limits.conf
```

```nginx
server {
    listen 443 ssl;
    server_name patrimeter.example.fr;
    # ssl_certificate et ssl_certificate_key : votre certificat

    # Jetons à usage unique masqués dans le journal (format de patrimeter-limits.conf)
    access_log /var/log/nginx/access.log patrimeter;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Forwarded-Proto https;
        proxy_set_header X-Forwarded-Port 443;
    }
}
```

## 4. Démarrer

```sh
cd /srv/patrimeter-docker
# Démarrage de tous les services
docker compose up -d
# État des services : « app », et « letsencrypt » ou « certificate », doivent être « healthy »
docker compose ps
```

`scheduler` et `backup` n'ont pas de sonde : ils doivent être en cours d'exécution, sans mention `healthy`. Le journal
d'un service dit ce qui lui manque, par exemple `docker compose logs letsencrypt` pour le certificat.

Ouvrez enfin le site : l'**assistant d'installation** vérifie la configuration (HTTPS, adresse du site, envoi des
e-mails, alertes) et crée le **compte d'administration** avec un **code d'installation** (valable 24 heures), affiché
dans votre terminal, jamais dans le journal du conteneur :

```sh
docker compose exec app patrimeter-console app:admin:setup-code
```

Créez ensuite les comptes des utilisateurs dans l'[administration](administration.md), ou laissez-les s'inscrire
depuis la page de connexion. Pour changer un réglage plus tard (mode démonstration, serveur d'e-mails…) :
l'administration ou [Réglages](reglages.md).

## 5. Mettre à jour

Lisez d'abord la rubrique **Installation** du [CHANGELOG](../CHANGELOG.md) pour chaque version plus récente.

```sh
cd /srv/patrimeter-docker
# Image de la dernière version
docker compose pull
# Redémarrage : le conteneur « app » sauvegarde la base, puis applique les migrations
docker compose up -d
```

À chaque nouvelle version, la base est sauvegardée avant tout changement, dans le volume des données
(`var/backups-before-update`, les trois dernières). Le pied de chaque page affiche la version installée.

**Mise à jour automatique**, facultative : une fois vos sauvegardes testées, vous pouvez planifier
`docker compose pull && docker compose up -d --wait` depuis le dossier de l'installation, et surveiller ses échecs. Ne
lancez jamais `docker compose down -v`, qui effacerait les volumes de données.

**Étiquettes de l'image** : `latest` suit la version la plus récente ; `vX.Y.Z` reste sur cette version. Chaque jour,
l'image de la dernière version est reconstruite avec les correctifs de sécurité de Debian et de PHP, puis `vX.Y.Z` et
`latest` y pointent ; `vX.Y.Z-AAAAMMJJ-p<ID>` désigne une construction précise, qui ne change jamais.

**Revenir en arrière** : redémarrez sur l'image de la version précédente, puis restaurez la sauvegarde faite avant la
mise à jour.

```sh
cd /srv/patrimeter-docker
# Version précédente (exemple)
export PATRIMETER_IMAGE=docker.io/kartnico/patrimeter:vX.Y.Z
# Arrêt, puis restauration de la dernière sauvegarde d'avant la mise à jour
docker compose stop app scheduler backup
docker compose run --rm --no-deps app sh -c \
    'patrimeter-restore "$(ls var/backups-before-update/patrimeter-*.sqlite.gz | sort | tail -n 1)"'
# Redémarrage sur la version précédente
docker compose up -d
```

## 6. Sauvegarder et restaurer

Le service `backup` sauvegarde la base dans le volume `backups` (30 archives gardées), puis contrôle la dernière
archive. Si les deux opérations réussissent, la prochaine sauvegarde a lieu 24 heures plus tard par défaut
(`PATRIMETER_BACKUP_INTERVAL`, en secondes). Si la sauvegarde ou le contrôle échoue, le service journalise l’échec
et recommence par une nouvelle sauvegarde une heure plus tard. Copiez les archives et `patrimeter.env` hors du
serveur ([sauvegarde](backup.md)).

```sh
cd /srv/patrimeter-docker
# Sauvegarde immédiate, puis liste des archives
docker compose exec backup patrimeter-backup
docker compose exec backup ls -l /var/backups/patrimeter
```

Restaurer une archive :

```sh
cd /srv/patrimeter-docker
# Archive à restaurer (exemple)
ARCHIVE=/var/backups/patrimeter/patrimeter-20270115-031500.sqlite.gz
# Arrêt, contrôle de l'archive, restauration, redémarrage
docker compose stop app scheduler backup
docker compose run --rm --no-deps backup patrimeter-restore --check "$ARCHIVE"
docker compose run --rm --no-deps backup patrimeter-restore "$ARCHIVE"
docker compose up -d
```

Pour une copie chiffrée de chaque sauvegarde hors du serveur, créez une paire de clés age hors du serveur
([sauvegarde, § 2](backup.md#2-copie-hors-du-serveur)), puis indiquez dans `patrimeter.env` la clé publique et la
commande de copie :

```text
PATRIMETER_BACKUP_AGE_RECIPIENTS=age1…
PATRIMETER_BACKUP_COPY=cp -t /offsite
```

Le dossier de destination, hors du serveur (partage réseau, disque USB), se monte dans le seul service `backup`, par
un fichier `compose.override.yaml` à côté de `compose.yaml`. `docker compose up -d` applique ensuite les deux
changements.

```yaml
# Dossier /offsite du service backup : la copie chiffrée de chaque sauvegarde
services:
  backup:
    volumes:
      - /mnt/sauvegarde/patrimeter:/offsite
```

## 7. Podman

`compose.yaml` fonctionne tel quel avec `podman compose`, y compris sans root : gardez alors le port 8080 (un port
au-dessus de 1024) derrière un proxy inverse, ou autorisez les ports 80 et 443 avec
`sysctl net.ipv4.ip_unprivileged_port_start=80`.
