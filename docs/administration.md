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

Avant validation du code d'installation, seul le contrôle HTTPS est visible.

## 2. Se connecter

Cliquez sur **Administration** en pied de page de l'accueil ou de la page de connexion, ou ouvrez directement `/admin`.
Avec `ADMIN_SHORTCUT=true` ([Réglages](reglages.md)), le menu **Mon compte** de chaque utilisateur y mène aussi. Les
boutons **Se connecter** de l'administration sont bleus, pour ne pas les confondre avec ceux de l'application.
Utilisez le compte d'administration : saisissez son identifiant et son mot de passe, puis le code de son application
d'authentification dans les 5 minutes.

- un code ne sert qu'une fois ;
- après plusieurs erreurs, les essais sont retardés (par adresse IP et par identifiant) ;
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

Dès la page de connexion, la barre du haut permet de basculer entre les thèmes clair et sombre et de choisir le
français ou
l'anglais sans quitter la page. Après connexion, **Aller à l'application** ouvre la page de connexion utilisateur.
**Documentation** apparaît à côté si son adresse est configurée. Le navigateur conserve les préférences d'affichage.

| Page | Contenu |
|---|---|
| **État** | version de Patrimeter et, vérifiée par le navigateur, la dernière version publiée ([§ 3.1](#31-version-a-jour)) ; type d'installation (archive ou conteneur), PHP, taille de la base, espace libre, nombre d'utilisateurs ; configuration actuelle : variable, valeur configurée, origine (Système ou Modifiée) et lien lorsque le réglage est modifiable, la ligne sous la souris mise en avant ; mot de passe SMTP masqué |
| **Utilisateurs** | tableau des comptes, une ligne chacun, en lecture seule ; actions déverrouillées pendant 10 minutes par un code de l'application d'authentification, puis un menu Actions dans la dernière colonne |
| **Réglages** | réglages fonctionnels de l'instance, qui remplacent ceux du fichier d'environnement ([Réglages](reglages.md#5-dans-ladministration)) : à côté de chaque champ, la valeur de l'environnement et, si elle est remplacée, « Rétablir » ; interrupteurs pour activer ou désactiver ; e-mail de test vers l'adresse de votre choix |
| **Journal** | les 200 dernières actions du compte d'administration, avec leur date, leur objet et l'adresse IP d'où elles ont été faites |

Dans **Réglages**, enregistrez chaque rubrique séparément : tant qu'une rubrique a une modification à enregistrer, son
bouton **Enregistrer** devient orange et le dit à côté. Le bouton de rétablissement d'une ligne ne concerne que ce
réglage. Celui du haut rétablit **toutes les rubriques** après confirmation, mot de passe SMTP enregistré compris.
Pour suspendre les envois sans effacer les réglages, désactivez SMTP dans **Envoi des e-mails** et enregistrez. La
réinitialisation des mots de passe par e-mail est alors indisponible. **État** continue d'afficher la configuration
enregistrée, jamais le mot de passe.

Dans **Journal**, cliquez sur un en-tête pour trier, puis à nouveau pour inverser l'ordre. Les quatre champs de filtre
se reconnaissent à leur loupe. Ils se combinent et portent sur les 200 dernières actions. Effacez un champ pour
retirer son filtre.

### 3.1 Version à jour

La page **État de l'instance Patrimeter** compare la version installée à la dernière version publiée. C'est le
**navigateur** de
l'administrateur qui la demande, pas le serveur : le serveur n'a besoin d'aucun accès à Internet. Le navigateur doit
pouvoir joindre cette adresse (à autoriser sur le pare-feu ou le proxy du poste, si besoin) :

```text
https://api.github.com/repos/kartnico/patrimeter/releases/latest
```

Sans accès, la page indique « dernière version inconnue » ; rien d'autre n'est envoyé que cette demande.

Cliquez sur le numéro de la version stable pour consulter ses notes de publication sur GitHub.
Une version en avance sur la stable est signalée séparément. Si elle est disponible, la révision suit la version.

### Déverrouiller les actions

La page **Utilisateurs** s'ouvre en **lecture seule**. Pour créer, suspendre, réactiver, réinitialiser ou supprimer
des comptes, saisissez un code de votre application d'authentification : les actions sont déverrouillées pendant
10 minutes, ou jusqu'à « Verrouiller maintenant ». Cliquez sur **Actions** dans la dernière colonne du compte concerné.
Tant que les actions sont verrouillées, **Déverrouiller les actions** mène au champ du code.
La liste s'ouvre par-dessus le tableau, sans déplacer les lignes. Échap ou un clic en dehors la referme.
Après **Supprimer**, **Annuler** ferme la confirmation et la liste des actions sans supprimer le compte.
Après cinq codes erronés, les essais sont limités pendant 15 minutes au plus, par IP et par compte administrateur.

« OTP » indique si l'application d'authentification est activée ; « Passkeys » indique le nombre de clés d'accès.
L'identifiant tient sur une ligne. S'il est abrégé, sélectionnez-le pour le lire en entier.

La flèche trie la colonne dans un sens puis dans l'autre. La loupe ouvre son champ de recherche. Les filtres se
cumulent ; refermer une recherche efface uniquement son filtre.

Sur petit écran, les informations et les actions sont regroupées sous chaque identifiant, sans défilement horizontal.

Les états restent libellés : vert pour actif, rouge pour suspendu, gris pour à activer et pour démonstration.

### Créer un utilisateur

Sans SMTP, le formulaire demande un identifiant et explique comment transmettre le lien d'activation.

Saisissez une adresse e-mail, ou un identifiant (3 à 40 caractères) pour un compte sans e-mail. Le compte est créé
**sans mot de passe** : un **lien d'activation**, valable 7 jours et à usage unique, permet à l'utilisateur de choisir
le sien. Le lien s'affiche une seule fois dans l'administration et part par e-mail si l'envoi est configuré ; sinon,
transmettez-le vous-même. À la première connexion, l'utilisateur configure son application d'authentification, comme
tout nouveau compte.

### Suspendre, réinitialiser, supprimer

- **Suspendre** : l'utilisateur ne peut plus se connecter, ni utiliser un jeton d'API, jusqu'à sa réactivation ; ses
  sessions en cours se terminent et ses données sont conservées.
- **Réinitialiser le TOTP** : l'application d'authentification et les codes de secours sont retirés ; une
  nouvelle application est demandée à la prochaine connexion.
- **Supprimer** : le compte et toutes ses données sont supprimés **tout de suite**, sans retour possible. Une fenêtre
  demande de recopier l'identifiant du compte.

Pour plusieurs comptes à la fois, cochez la case devant leur identifiant (**Tout cocher** coche les lignes affichées
par les filtres), choisissez l'action au-dessus du tableau, puis **Appliquer** : le bouton indique le nombre de comptes
cochés. Pour les supprimer, recopiez ce nombre. Les comptes de démonstration ne se cochent pas.

Chaque action est inscrite au journal d'administration, compte par compte, et, si le compte a une adresse e-mail et que
l'envoi est configuré, signalée à l'utilisateur par e-mail.

## 4. La ligne de commande

| Opération | Interface | Commande |
|---|---|---|
| Créer le compte d'administration | `/installation` | `app:admin:setup-code` (code d'installation) |
| Recréer le compte d'administration | — | `app:admin:reset` |
| Lister les utilisateurs | Utilisateurs | `app:user:list` |
| Créer un utilisateur | Utilisateurs (lien d'activation) | `app:user:create` (mot de passe saisi sur le serveur) |
| Changer le mot de passe d'un utilisateur | — | `app:user:set-password` |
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
  inverse doit faire de même ([installation, § 6.1](installation.md#61-derriere-un-proxy-inverse)).
