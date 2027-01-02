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
| `DEFAULT_URI` | — | adresse publique du site : liens des e-mails, passkeys |
| `TRUSTED_PROXIES` | vide | adresse du proxy inverse qui porte le HTTPS |
| `APP_TIMEZONE` | `Europe/Paris` | fuseau horaire des dates et du mois en cours |
| `SMTP_ENABLED` | `true` | envoi des e-mails ; `false` le coupe sans effacer les réglages |
| `SMTP_HOST`, `SMTP_USER`, `SMTP_PASSWORD` | vide | serveur d'envoi des e-mails ; `SMTP_HOST` vide : aucun e-mail |
| `SMTP_ENCRYPTION`, `SMTP_PORT` | `starttls`, vide | chiffrement et port de l'envoi ; port vide : celui du chiffrement (587, 465 ou 25) |
| `MAIL_FROM` | `Patrimeter <patrimeter@localhost>` | expéditeur des e-mails, à remplacer : un expéditeur `@localhost` est souvent refusé |
| `ADMIN_EMAIL` | `root@localhost` | destinataire des alertes du serveur |
| `REGISTRATION_ENABLED` | `true` | « Créer un compte » sur la page de connexion |
| `REGISTRATION_ALLOWED_DOMAINS` | vide | inscriptions réservées à ces domaines (`example.fr,example.com`) |
| `DEMO_MODE` | `false` | bouton « Essayer la démo » |
| `GAMIFICATION` | `true` | défis et étoiles (chacun peut aussi les masquer pour lui) |
| `API_ENABLED`, `MCP_ENABLED` | `false` | API REST et service MCP pour les agents IA ([API](api.md)) |
| `MCP_ALLOWED_ORIGINS` | vide | pages d'autres sites autorisées à appeler le service MCP depuis un navigateur (vide : le site seul) |
| `CARBURE_ALLOWED_HOSTS` | vide | instances Carbure autorisées (vide : toutes, sauf cette machine) |
| `DOCUMENTATION_URL`, `DOCUMENTATION_ON_LOGIN` | site de la documentation, `true` | lien vers cette documentation |
| `SHOW_VERSION` | `true` | version au pied des pages |
| `ADMIN_SHORTCUT` | `false` | raccourci vers l'administration dans le menu **Mon compte** de chaque utilisateur |
| `SUBSCRIPTION_ENABLED` | `false` | [faire payer l'accès](abonnement.md) à l'instance |
| `STRIPE_SECRET_KEY`, `SUBSCRIPTION_KEY` | vide | clé de votre compte Stripe, clé d'activation de ce mode |
| `STRIPE_MANAGED_PAYMENTS` | `false` | `true` : Stripe [encaisse en son nom](abonnement.md#qui-encaisse) |
| `SUBSCRIPTION_PRICE_MONTH`, `SUBSCRIPTION_PRICE_YEAR`, `SUBSCRIPTION_TRIAL_DAYS`, `SUBSCRIPTION_TERMS_URL` | vide | prix en euros, jours d'essai gratuit, adresse de vos conditions de vente ([leur texte](abonnement.md#4-vos-conditions-de-vente) se saisit dans l'administration) |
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
| Quels réglages | tous | envoi des e-mails (`SMTP_*`, `MAIL_FROM`, `ADMIN_EMAIL`), inscription et démonstration (`REGISTRATION_ENABLED`, `REGISTRATION_ALLOWED_DOMAINS`, `DEMO_MODE`), API et MCP (`API_ENABLED`, `MCP_ENABLED`, `MCP_ALLOWED_ORIGINS`), affichage (`GAMIFICATION`, `DOCUMENTATION_URL`, `DOCUMENTATION_ON_LOGIN`, `SHOW_VERSION`, `ADMIN_SHORTCUT`) ; abonnement (`STRIPE_*`, `SUBSCRIPTION_*`), [sur sa propre page](abonnement.md) |
| Prise en compte | au redémarrage du service ou du conteneur | dès la page suivante |
| Priorité | valeur par défaut | **l'emporte** sur le fichier |

Une valeur enregistrée dans l'administration est chiffrée dans la base et remplace celle du fichier. À côté de chaque
champ, la page affiche la valeur du fichier, sauf pour un secret. **Rétablir la valeur système** retire une valeur
enregistrée, et le fichier s'applique de nouveau ; **Rétablir les valeurs système**, en tête de page, les retire
toutes, sauf celles de l'abonnement, après confirmation. Si un champ est invalide, aucun réglage de son groupe n'est
enregistré.

**Envoi des e-mails** :

- **Envoyer un e-mail de test** envoie un message à l'adresse saisie (par défaut `ADMIN_EMAIL`), avec les réglages
  enregistrés, et affiche la réponse du serveur en cas d'échec. Un expéditeur `@localhost` est souvent refusé.
- Le mot de passe SMTP ne se réaffiche jamais : laissé vide, il est conservé. Il ne sert qu'avec le serveur, le port,
  le chiffrement et l'utilisateur pour lesquels il a été saisi : si l'un d'eux change, saisissez-le de nouveau, ou
  effacez l'utilisateur pour envoyer sans authentification. Celui du fichier n'est jamais envoyé à un autre serveur.
- Décocher **Activer les envois d'e-mails (SMTP)** coupe tous les envois, réinitialisations de mot de passe
  comprises, sans effacer les réglages.
- Sans envoi d'e-mails, les inscriptions se font par identifiant, sans adresse à vérifier. Une restriction de
  domaines (`REGISTRATION_ALLOWED_DOMAINS`) ne peut alors pas s'appliquer : tant que la liste n'est pas vide, les
  inscriptions restent **fermées** jusqu'au retour des envois. Videz-la pour les ouvrir à tous par identifiant.

Restent dans le fichier seulement : les secrets (`APP_SECRET`, `AUTH_SECRET_KEY`), l'adresse du site (`DEFAULT_URI`),
le proxy (`TRUSTED_PROXIES`), le fuseau horaire, le cookie de session, la base, la sauvegarde et les adresses que le
serveur interroge (`UPDATE_CHECK_URL`, `UPDATE_CHECK_TOKEN`, `CARBURE_ALLOWED_HOSTS`).
