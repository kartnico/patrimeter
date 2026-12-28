# Mettre à jour Patrimeter

Avant chaque mise à jour, lisez la rubrique **Installation** du [CHANGELOG](../CHANGELOG.md) pour chaque version plus
récente que la vôtre, et faites ce qu'elle demande (une nouvelle variable de configuration, par exemple). Le plus
souvent, il n'y a rien à faire. La version installée est affichée au pied de chaque page.

Dans les deux cas, la base est **sauvegardée automatiquement** avant tout changement.

## 1. Avec Docker

Voir [Installer avec Docker, § 5](docker.md#5-mettre-a-jour) : `docker compose pull`, puis `docker compose up -d`. Sur
un NAS Synology : [Installer sur Synology, § 5](synology.md#5-mettre-a-jour).

## 2. Sur Linux

Téléchargez l'archive et son empreinte dans `/tmp`, depuis les fichiers joints à la
[dernière version sur GitHub](https://github.com/kartzone-org/patrimeter/releases/latest), puis, en **root** :

<!-- ci:update -->
```sh
# La plus récente des archives téléchargées dans /tmp
ARCHIVE="$(ls /tmp/patrimeter-v*.tar.gz | sort -V | tail -n 1)"
# Sauvegarde de la base, puis installation de cette version
patrimeter-update "$ARCHIVE"
```

`patrimeter-update` vérifie l'archive avec son fichier `.sha256` (obligatoire), prépare la nouvelle version, puis
arrête le site le temps de sauvegarder la base, d'appliquer les migrations et de redémarrer. Si une étape échoue,
l'ancienne version redémarre. La sauvegarde est gardée pour un [retour arrière](#3-revenir-en-arriere-linux), qui
demande assez d'espace libre pour une copie de `var/`.

Vérifiez ensuite :

```sh
# Version de PHP installée
PHP=8.5
# Les trois services tournent : la commande répond trois fois « active »
systemctl is-active "php$PHP-fpm" nginx patrimeter-scheduler.service
# L'application répond : état « pass »
curl -fsS https://patrimeter.example.org/sante
```

Connectez-vous : vos montants sont ceux d'avant, et le pied de page affiche la nouvelle version.

## 3. Revenir en arrière (Linux)

Si la nouvelle version ne fonctionne pas :

<!-- ci:rollback -->
```sh
# Version précédente et base d'avant la mise à jour
patrimeter-update --rollback
```

Les saisies faites depuis la mise à jour sont perdues.

## 4. PHP et le système (Linux)

Les correctifs de sécurité de PHP (dépôt de Surý) et de Debian arrivent par les paquets du système, sans attendre une
version de Patrimeter. Appliquez-les au moins chaque semaine, et le jour même d'une alerte de sécurité de PHP, en
**root** :

```sh
# Version de PHP installée
PHP=8.5
# Paquets du système, PHP compris, puis php-fpm relancé sur sa nouvelle version
apt-get update && apt-get upgrade
systemctl restart "php$PHP-fpm"
```

Avec Docker, l'image publiée est reconstruite chaque jour avec les derniers paquets : `docker compose pull`, puis
`docker compose up -d`.
