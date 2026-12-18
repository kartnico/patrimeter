# Mettre à jour Patrimeter

Avant chaque mise à jour, lisez la rubrique **Installation** du [CHANGELOG](../CHANGELOG.md) pour chaque version plus
récente que la vôtre, et faites ce qu'elle demande (une nouvelle variable de configuration, par exemple). Le plus
souvent, il n'y a rien à faire. La version installée est affichée au pied de chaque page.

Dans les deux cas, la base est **sauvegardée automatiquement** avant tout changement.

## 1. Avec Docker

Voir [Installer avec Docker, § 4](docker.md#4-mettre-a-jour) : `docker compose pull`, puis `docker compose up -d`.

## 2. Sur Linux

Téléchargez l'archive de la nouvelle version et son empreinte (projet GitLab, *Deploy > Releases*) dans `/tmp`, puis,
en **root** :

<!-- ci:update -->
```sh
# La plus récente des archives téléchargées dans /tmp
ARCHIVE="$(ls /tmp/patrimeter-v*.tar.gz | sort -V | tail -n 1)"
# Sauvegarde de la base, puis installation de cette version
patrimeter-update "$ARCHIVE"
```

À partir de l’outil 3.5, `patrimeter-update` prépare la nouvelle version avant de couper le service web et les tâches
planifiées. Il sauvegarde alors la dernière saisie validée, vérifie la copie, applique les migrations et redémarre.
La copie reste avec la version précédente, hors rotation des sauvegardes. Si sa création ou sa vérification échoue,
l’ancienne version redémarre. Un retour arrière vérifie la copie avant d’interrompre le site.

Avec l’outil 3.7.1 ou ultérieur, le fichier `.sha256` de la Release est obligatoire et doit désigner exactement
l’archive téléchargée. Le contrôle porte sur une copie privée, avant l’arrêt du site. Une deuxième mise à jour ou
un retour arrière simultané est refusé. Si un déplacement de répertoire échoue avant les migrations, l’outil remet
le code et les données en place et redémarre les services. Un retour arrière nécessite assez d’espace libre pour une
copie supplémentaire de `var/`. Avec un ancien outil, vérifiez vous-même l’empreinte avant de lancer la mise à jour.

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
# Paquets du système, PHP compris, puis PHP-FPM relancé sur sa nouvelle version
PHP=8.5
apt-get update && apt-get upgrade
systemctl restart "php$PHP-fpm"
```

Avec Docker, l'image publiée est reconstruite chaque jour avec les derniers paquets : `docker compose pull`, puis
`docker compose up -d`.
