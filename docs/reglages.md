# Réglages

Les réglages de Patrimeter sont des variables, une par ligne (`NOM=valeur`), dans un seul fichier :

- **sur Linux** : `/srv/patrimeter/.env.local` ([installation](installation.md#3-configurer)) ;
- **avec Docker** : `patrimeter.env`, à côté de `compose.yaml` ([Docker](docker.md)).

Ils se changent à tout moment, sans toucher aux données. La liste complète, commentée, est dans
[`.env.example`](../.env.example). Les réglages fonctionnels se changent aussi dans l'**interface d'administration**,
qui l'emporte alors sur ce fichier ([§ 5](#5-dans-ladministration)).

## 1. Changer un réglage

### Sur Linux

```sh
# Version de PHP installée
PHP=8.5
# Ouvrir le fichier des réglages et modifier la ligne voulue
nano /srv/patrimeter/.env.local
# Prise en compte : le site et les tâches planifiées repartent avec les nouveaux réglages
systemctl restart "php$PHP-fpm" patrimeter-scheduler.service
```

### Avec Docker

```sh
cd /srv/patrimeter-docker
# Ouvrir le fichier des réglages et modifier la ligne voulue
nano patrimeter.env
# Prise en compte : le conteneur est recréé avec les nouveaux réglages, la base est conservée
docker compose up -d
```

Dans `patrimeter.env`, les valeurs s'écrivent sans guillemets (`MAIL_FROM=Patrimeter <patrimeter@example.fr>`) ; dans
`.env.local`, une valeur qui contient des espaces se met entre guillemets.

## 2. Exemples

### Activer le mode démonstration

Le bouton « Essayer la démo » de la page de connexion ouvre un compte temporaire, rempli de données d'exemple, sans
inscription ; il est effacé au bout de 2 heures ou à la déconnexion. Désactivé par défaut : ne l'activez que sur une
instance montrée à des visiteurs.

```text
DEMO_MODE=true
```

### Changer de serveur d'envoi des e-mails

```text
SMTP_HOST=smtp.example.fr
SMTP_PORT=587
SMTP_USER=patrimeter@example.fr
SMTP_PASSWORD=mot-de-passe-du-compte-smtp
SMTP_ENCRYPTION=starttls
MAIL_FROM="Patrimeter <patrimeter@example.fr>"
```

`SMTP_ENCRYPTION` : `starttls` (port 587), `tls` (port 465) ou `none` (relais local). Après le redémarrage, un e-mail
d'essai part vers `ADMIN_EMAIL` :

```sh
# Sur Linux
runuser -u www-data -- php /srv/patrimeter/bin/console app:alert 'Essai'
# Avec Docker
docker compose exec app patrimeter-console app:alert 'Essai'
```

## 3. Principaux réglages

| Réglage | Par défaut | Effet |
|---|---|---|
| `DEFAULT_URI` | — | adresse publique du site : liens des e-mails, clés d'accès |
| `TRUSTED_PROXIES` | vide | adresse du proxy inverse qui porte le HTTPS |
| `APP_TIMEZONE` | `Europe/Paris` | fuseau horaire des dates et du mois en cours |
| `SMTP_ENABLED` | `true` | Autoriser les envois sans modifier les réglages enregistrés. |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASSWORD`, `SMTP_ENCRYPTION`, `MAIL_FROM` | vide | envoi des e-mails ; `SMTP_HOST` vide : aucun e-mail |
| `ADMIN_EMAIL` | `root@localhost` | destinataire des alertes du serveur |
| `REGISTRATION_ENABLED` | `true` | « Créer un compte » sur la page de connexion |
| `REGISTRATION_ALLOWED_DOMAINS` | vide | inscriptions réservées à ces domaines (`example.fr,example.com`) |
| `DEMO_MODE` | `false` | bouton « Essayer la démo » |
| `GAMIFICATION` | `true` | défis et étoiles (chacun peut aussi les masquer pour lui) |
| `API_ENABLED`, `MCP_ENABLED` | `false` | API REST et service MCP pour les agents IA ([API](api.md)) |
| `CARBURE_ALLOWED_HOSTS` | vide | instances Carbure autorisées (vide : toutes, sauf cette machine) |
| `DOCUMENTATION_URL`, `DOCUMENTATION_ON_LOGIN` | site de la documentation, `true` | lien vers cette documentation |
| `SHOW_VERSION` | `true` | version au pied des pages |
| `ADMIN_SHORTCUT` | `false` | raccourci vers l'administration dans le menu **Mon compte** de chaque utilisateur |
| `UPDATE_CHECK_URL`, `UPDATE_CHECK_TOKEN` | vide | vérification quotidienne des nouvelles versions ([supervision](supervision.md)) |

## 4. À ne pas changer

- `APP_SECRET` : le changer déconnecte tout le monde.
- `AUTH_SECRET_KEY` : se change seulement par la procédure prévue
  ([changer la clé](installation.md#changer-la-cle-auth_secret_key)), sans quoi chaque utilisateur devrait reconfigurer
  son application d'authentification.
- `SESSION_COOKIE_NAME` et `DATABASE_URL` : fixés par l'installation.

## 5. Dans l'administration

Deux façons de régler Patrimeter, qui se combinent :

| | Fichier d'environnement | Interface d'administration |
|---|---|---|
| Où | `.env.local` (Linux) ou `patrimeter.env` (Docker) | `/admin`, page **Réglages** ([Administration](administration.md)) |
| Quels réglages | tous | envoi des e-mails (`SMTP_*`, `MAIL_FROM`, `ADMIN_EMAIL`), inscription et démonstration (`REGISTRATION_ENABLED`, `REGISTRATION_ALLOWED_DOMAINS`, `DEMO_MODE`), API et MCP (`API_ENABLED`, `MCP_ENABLED`, `MCP_ALLOWED_ORIGINS`), affichage (`GAMIFICATION`, `DOCUMENTATION_URL`, `DOCUMENTATION_ON_LOGIN`, `SHOW_VERSION`, `ADMIN_SHORTCUT`) |
| Prise en compte | au redémarrage du service ou du conteneur | dès la page suivante |
| Priorité | valeur par défaut | **l'emporte** sur le fichier |

Une valeur enregistrée dans l'administration est chiffrée dans la base et remplace celle du fichier ; le bouton
« Rétablir » la retire, et le fichier s'applique de nouveau. À côté de chaque champ, la page affiche la valeur du fichier
(sauf celle d'un secret). Le mot de passe SMTP ne se réaffiche jamais : laissé vide, il est conservé. « Envoyer un
e-mail de test » envoie, avec les réglages enregistrés, un message à l'adresse saisie (par défaut `ADMIN_EMAIL`) et
affiche la réponse du serveur d'envoi en cas d'échec ; un expéditeur `@localhost` est souvent refusé.

Dans **Envoi des e-mails**, en bas de la page **Réglages**, chaque ligne présente la variable, sa configuration,
sa description et sa valeur par défaut dans le système. **Rétablir la valeur système** annule la modification de
cette seule ligne. Le mot de passe SMTP reste masqué.

Le mot de passe est lié au serveur SMTP, au port, au chiffrement et à l'utilisateur. Si l'un change, saisissez le mot
de passe de cette configuration ou effacez l'utilisateur pour envoyer sans authentification. Un mot de passe enregistré
dans une ancienne version de l'administration doit être ressaisi une fois. Rétablir uniquement le mot de passe ne
transmet pas celui du système à un autre relais.

Désactivez **Activer les envois d'e-mails (SMTP)** (`SMTP_ENABLED`) pour masquer les champs et le test d'envoi.
Enregistrer coupe tous les envois, y compris les réinitialisations de mot de passe. Les réglages et le mot de passe
SMTP sont conservés. Pour reprendre les envois, réactivez SMTP et enregistrez.

Sans serveur SMTP configuré ou si SMTP est désactivé, les inscriptions ouvertes se font par identifiant, sans adresse
à vérifier. Une restriction de domaines (`REGISTRATION_ALLOWED_DOMAINS`) ne peut alors pas s'appliquer : tant que la
liste n'est pas vide, les inscriptions restent **fermées**, plutôt qu'ouvertes à tous. Elles reprennent par e-mail avec
les envois ; videz la liste pour les ouvrir à tous par identifiant.

Les tableaux **Inscription et démonstration**, **API et MCP** et **Affichage** présentent, dans l'ordre, la variable
d'environnement, la configuration, la description et la valeur par défaut du système (.env).
Si une valeur a été remplacée, le bouton
**Rétablir la valeur système** dans la dernière colonne restaure uniquement ce réglage. Si un champ est invalide,
aucun réglage du groupe n'est enregistré.

En tête de page, seul le fichier de l'installation est indiqué : `patrimeter.env` en conteneur, `.env.local` sinon.
À côté du texte d'introduction, **Rétablir les valeurs système** demande confirmation avant de retirer les valeurs
enregistrées dans **toutes** les rubriques, mot de passe SMTP compris. Pour un seul réglage, utilisez son bouton dédié.

Le lien **Documentation** se trouve dans la barre du haut, à côté d'**Aller à l'application**, si l'adresse de la
documentation est configurée.

Restent dans le fichier seulement : les secrets (`APP_SECRET`, `AUTH_SECRET_KEY`), l'adresse du site (`DEFAULT_URI`),
le proxy (`TRUSTED_PROXIES`), le fuseau horaire, le cookie de session, la base, la sauvegarde et les adresses que le
serveur interroge (`UPDATE_CHECK_URL`, `UPDATE_CHECK_TOKEN`, `CARBURE_ALLOWED_HOSTS`).
