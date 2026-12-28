# Administration

Patrimeter s'administre de deux façons, au choix et en même temps :

- **l'interface d'administration**, dans le navigateur, à l'adresse `/admin` : un compte d'administration distinct des
  utilisateurs gère les comptes, les réglages et suit l'état de l'instance ;
- **la ligne de commande**, sur le serveur (`bin/console`) ou dans le conteneur (`patrimeter-console`) : les mêmes
  opérations, plus celles qui demandent l'accès au serveur (clés, sauvegarde, mise à jour).

Le compte d'administration n'a **aucun patrimoine** et n'accède à aucune donnée patrimoniale : il voit seulement
l'identifiant de chaque utilisateur, ses dates de création et de dernière connexion et ses moyens de connexion.

## 1. Créer le compte d'administration

Tant qu'aucun compte d'administration n'existe, la page `/installation` le crée avec un **code d'installation**
affiché sur le serveur. Ce code, de 16 caractères, est valable 24 heures ; un nouveau code remplace le précédent et
met fin à une installation commencée avec l'ancien.

```sh
# Sur Linux : afficher un code d'installation
runuser -u www-data -- php /srv/patrimeter/bin/console app:admin:setup-code
# Avec Docker (le journal du conteneur rappelle seulement cette commande, jamais le code)
docker compose exec app patrimeter-console app:admin:setup-code
```

Ouvrez ensuite `/installation`, saisissez le code, choisissez un identifiant et un mot de passe, puis ajoutez le compte
dans une application d'authentification (TOTP) et saisissez un premier code. La page disparaît dès que le compte est
créé ; une nouvelle instance y mène depuis la page de connexion.

## 2. Se connecter

Cliquez sur **Administration** en pied de page de l'accueil ou de la page de connexion, ou ouvrez directement `/admin`.
Avec `ADMIN_SHORTCUT=true` ([Réglages](reglages.md)), le menu **Mon compte** de chaque utilisateur y mène aussi.
Utilisez le compte d'administration : saisissez son identifiant et son mot de passe, puis le code de son application
d'authentification dans les 5 minutes.

- un code ne sert qu'une fois ;
- après plusieurs erreurs, les essais sont retardés (par adresse IP, ou par réseau /64 en IPv6, et par identifiant) ;
- la session se termine après 15 minutes sans activité, et au plus tard 4 heures après la connexion ;
- un utilisateur connecté n'a pas accès à l'administration, et le compte d'administration n'a pas accès aux pages des
  utilisateurs.

Mot de passe ou application d'authentification perdus : sur le serveur, `app:admin:reset` supprime le compte
d'administration et affiche un nouveau code d'installation. Sur la page de connexion, le lien **Mot de passe du compte
d'administration oublié** ouvre les instructions pour Linux et Docker. Les utilisateurs et leurs données ne sont pas
touchés.

```sh
# Sur Linux
runuser -u www-data -- php /srv/patrimeter/bin/console app:admin:reset
# Avec Docker
docker compose exec app patrimeter-console app:admin:reset
```

## 3. L'interface d'administration

Après connexion, quatre pages sont proposées ; **Aller à l'application** ouvre la page de connexion des
utilisateurs.

| Page | Contenu |
|---|---|
| **État** | version de Patrimeter et, vérifiée par le navigateur, la dernière version publiée ([§ 3.1](#31-version-a-jour)) ; type d'installation (archive ou conteneur), PHP, taille de la base, espace libre, nombre d'utilisateurs ; configuration actuelle : variable, valeur configurée, origine (Système ou Modifiée) et lien lorsque le réglage est modifiable, la ligne sous la souris mise en avant ; mot de passe SMTP masqué |
| **Utilisateurs** | tableau des comptes, une ligne chacun, en lecture seule ; actions déverrouillées pendant 10 minutes par un code de l'application d'authentification, puis un menu Actions dans la dernière colonne ; état de l'abonnement si [l'accès est payant](abonnement.md) |
| **Réglages** | réglages fonctionnels de l'instance, qui remplacent ceux du fichier d'environnement ([Réglages](reglages.md#5-dans-ladministration)) : à côté de chaque champ, la valeur de l'environnement et, si elle est remplacée, « Rétablir » ; interrupteurs pour activer ou désactiver ; e-mail de test vers l'adresse de votre choix ; le bouton **Régler l'abonnement** ouvre la page qui permet de [faire payer l'accès](abonnement.md) |
| **Journal** | les 200 dernières actions du compte d'administration, avec leur date, leur objet et l'adresse IP d'où elles ont été faites |

Dans **Réglages**, enregistrez chaque rubrique séparément. Le détail des réglages est dans
[Réglages](reglages.md#5-dans-ladministration).

### 3.1 Version à jour

La page **État de l'instance Patrimeter** compare la version installée à la dernière version publiée. C'est le
**navigateur** de
l'administrateur qui la demande, pas le serveur : le serveur n'a besoin d'aucun accès à Internet. Le navigateur doit
pouvoir joindre cette adresse (à autoriser sur le pare-feu ou le proxy du poste, si besoin) :

```text
https://api.github.com/repos/kartzone-org/patrimeter/releases/latest
```

Sans accès, la page indique « dernière version inconnue » ; rien d'autre n'est envoyé que cette demande.

Un clic sur le numéro de la dernière version ouvre ses notes de publication.

### Déverrouiller les actions

La page **Utilisateurs** s'ouvre en **lecture seule**. Pour créer, suspendre, réactiver, réinitialiser ou supprimer
des comptes, saisissez un code de votre application d'authentification : les actions sont déverrouillées pendant
10 minutes, ou jusqu'à **Verrouiller maintenant**. Le menu **Actions** de chaque ligne propose alors les opérations.
Après cinq codes erronés, les essais sont limités pendant 15 minutes au plus.

### Créer un utilisateur

Saisissez une adresse e-mail ou, pour un compte sans e-mail, un identifiant (3 à 40 caractères). Le compte est créé
**sans mot de passe** : un **lien d'activation**, valable 7 jours et à usage unique, permet à l'utilisateur de choisir
le sien. Le lien s'affiche une seule fois dans l'administration et part par e-mail si l'envoi est configuré ; sinon,
transmettez-le vous-même. À la première connexion, l'utilisateur configure son application d'authentification, comme
tout nouveau compte.

### Aider un utilisateur qui a perdu son mot de passe

**Lien de nouveau mot de passe**, dans le menu **Actions**, crée un lien valable 24 heures et à usage unique. Il
s'affiche une seule fois : transmettez-le vous-même. Il sert quand l'instance n'envoie pas d'e-mails, ou pour un compte
sans adresse. Avec sa **clé de récupération**, l'utilisateur garde ses données ; sans elle, elles sont perdues. Le lien
seul n'ouvre jamais les données.

### Suspendre, réinitialiser, supprimer

- **Suspendre** : l'utilisateur ne peut plus se connecter, ni utiliser un jeton d'API, jusqu'à sa réactivation ; ses
  sessions en cours se terminent et ses données sont conservées.
- **Réinitialiser le TOTP** : l'application d'authentification et les codes de secours sont retirés ; une
  nouvelle application est demandée à la prochaine connexion.
- **Supprimer** : le compte et toutes ses données sont supprimés **tout de suite**, sans retour possible. Une fenêtre
  demande de recopier l'identifiant du compte.

Pour agir sur plusieurs comptes à la fois, cochez-les, choisissez l'action au-dessus du tableau, puis **Appliquer**.

Chaque action est inscrite au journal d'administration, compte par compte, et, si le compte a une adresse e-mail et que
l'envoi est configuré, signalée à l'utilisateur par e-mail.

## 4. La ligne de commande

| Opération | Interface | Commande |
|---|---|---|
| Créer le compte d'administration | `/installation` | `app:admin:setup-code` (code d'installation) |
| Recréer le compte d'administration | — | `app:admin:reset` |
| Lister les utilisateurs | Utilisateurs | `app:user:list` |
| Créer un utilisateur | Utilisateurs (lien d'activation) | `app:user:create` (mot de passe saisi sur le serveur) |
| Changer le mot de passe d'un utilisateur | Utilisateurs (lien de nouveau mot de passe) | `app:user:set-password` (efface ses données chiffrées, s'il en a : `--erase-data`) |
| Réinitialiser le TOTP (application d'authentification) | Utilisateurs | `app:user:reset-2fa` |
| Suspendre, réactiver, supprimer un utilisateur | Utilisateurs | — |
| Changer un réglage fonctionnel | Réglages | fichier d'environnement ([Réglages](reglages.md)) |
| Changer un secret, l'adresse du site, le proxy | — | fichier d'environnement ([Réglages](reglages.md)) |
| Changer la clé `AUTH_SECRET_KEY` | — | `app:auth-secrets:rotate` ([installation](installation.md#changer-la-cle-auth_secret_key)) |
| Sauvegarder, restaurer, mettre à jour | — | [Sauvegarde](backup.md), [Mise à jour](mise-a-jour.md) |

Sur Linux, les commandes se lancent par `runuser -u www-data -- php /srv/patrimeter/bin/console <commande>` ; avec
Docker, par `docker compose exec app patrimeter-console <commande>`. `list app` donne toutes les commandes.

## 5. Sécurité

- Le compte d'administration est distinct des utilisateurs : il ne peut pas ouvrir un patrimoine ni modifier ses
  soldes. Il peut
  cependant supprimer un compte et toutes ses données. Un utilisateur ne peut pas s'accorder les droits
  d'administration.
- Son secret d'authentification, les réglages enregistrés et l'objet des lignes du journal sont chiffrés avec une
  sous-clé de `AUTH_SECRET_KEY`, et suivent sa [rotation](installation.md#changer-la-cle-auth_secret_key).
- Les secrets (`APP_SECRET`, `AUTH_SECRET_KEY`), l'adresse du site, le proxy et les adresses que le serveur interroge
  (`UPDATE_CHECK_URL`, `CARBURE_ALLOWED_HOSTS`) ne se changent que dans le fichier d'environnement.
- La page de connexion `/admin/connexion` est limitée par nginx comme les autres formulaires de connexion.
- Le code d'installation ne s'écrit dans aucun journal, et les jetons à usage unique des adresses (lien d'activation,
  réinitialisation du mot de passe…) sont masqués dans le journal d'accès de nginx (format `patrimeter`). Un proxy
  inverse doit faire de même ([installation, § 6.1](installation.md#61-derriere-un-proxy-inverse) ; avec Docker,
  [§ 3.3](docker.md#33-derriere-votre-proxy-inverse)).
