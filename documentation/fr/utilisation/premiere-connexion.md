# Première connexion

## Essayer sans compte

Si votre instance propose la démonstration, la page de connexion affiche **Essayer la démo**. Un compte temporaire
s'ouvre aussitôt, rempli de données fictives (trois ans de patrimoine, le budget d'un foyer). Il est supprimé au bout de
2 heures, ou dès que vous vous déconnectez. N'y saisissez aucune donnée réelle.

Vous voyez les mêmes menus et les mêmes pages qu'un vrai utilisateur. Seules restent sans effet les actions de sécurité,
l'import, le compte famille, Carbure et les agents IA : un message vous le dit.

Une **visite guidée** présente l'application étape par étape. **Arrêter la visite** la ferme ; le menu **Mon compte** la
relance, et rappelle l'heure à laquelle tout sera effacé.

## Créer son compte

1. Sur la page de connexion, cliquez sur **Créer un compte**.
2. Saisissez votre adresse e-mail et un mot de passe d'au moins 12 caractères : une phrase de plusieurs mots convient
   bien. L'œil montre ce que vous tapez, une barre en indique la robustesse ; un mot de passe trop faible, ou présent
   dans une fuite connue, est refusé.
3. Ouvrez l'e-mail de confirmation et suivez son lien dans les 24 heures. Sans confirmation, l'inscription est
   effacée : il suffit de recommencer.

![Page de connexion](../captures/connexion-mobile.png)

Cas particuliers :

- **Compte créé par l'administrateur** : vous recevez un **lien d'activation**, valable 7 jours, pour choisir votre
  mot de passe. S'il a expiré, demandez-en un autre à l'administrateur.
- **Instance sans e-mails** : vous choisissez un **identifiant** (3 à 40 caractères : lettres minuscules, chiffres,
  `.`, `-` ou `_`) au lieu d'une adresse e-mail, et le compte est prêt aussitôt. Si vous oubliez votre mot de passe,
  seul l'administrateur peut le redéfinir, et vos données sont alors perdues.
- **Inscriptions fermées** : demandez à l'administrateur de créer votre compte.

## Application d'authentification

La première connexion vous guide en cinq étapes, rappelées en haut de l'écran.

D'abord, configurez une **application d'authentification** (Google Authenticator, Proton Authenticator,
1Password…) : scannez le QR code, saisissez le code à 6 chiffres affiché, puis **Activer et voir mes codes de
secours**. Si l'application est sur ce même téléphone, **Ouvrir l'application** lui transmet la clé ; vous pouvez aussi
**Copier la clé**, puis la coller dans l'application.

Patrimeter affiche alors **dix codes de secours**. Chacun ne sert qu'une fois et remplace votre téléphone si vous le
perdez. Rangez-les en lieu sûr : **Copier les codes** ou **Imprimer**.

Ensuite, chaque connexion demande votre mot de passe, puis le code de l'application (ou un code de secours).

## Clé de récupération

Patrimeter affiche ensuite votre **clé de récupération**, une seule fois. Pour vérifier que vous l'avez notée, il vous
demande d'en ressaisir les huit derniers caractères.

Vos données sont chiffrées avec une clé que seul votre mot de passe ouvre. **Si vous oubliez votre mot de passe, seule
la clé de récupération permet de retrouver vos données.** Rangez-la avec vos codes de secours, par exemple dans un
gestionnaire de mots de passe.

## Organisation

Patrimeter vous demande ensuite comment vous suivez votre patrimoine :

![Comment suivez-vous votre patrimoine ?](../captures/bienvenue-organisation-mobile.png)

- **Un compte pour tout le foyer fiscal** : vous saisissez ensemble vos biens, vos comptes et vos crédits.
  **Configurer mon foyer fiscal** décrit le foyer (adultes, enfants, compte commun) et prépare le
  [budget du foyer](budget.md).
- **Un compte Famille pour réunir des comptes distincts** : pour deux personnes qui ont chacune leur compte Patrimeter.
  Un [compte famille](famille.md) réunit leurs données.

## Menus

- **Sur un ordinateur**, les menus sont dans la barre de gauche : **Patrimoine**, **Budget**, **Objectifs**,
  **Simulation**, **Défis** et **Saisie du mois**. **Mon compte**, en bas, réunit le profil, la sécurité et les agents
  IA.
- **Sur un téléphone**, la barre du bas garde **Saisie** au centre et range le reste sous **Plus**.
- Vos **Comptes** et vos **Biens immobiliers** s'ouvrent depuis les boutons en haut de la page **Patrimoine** ; le
  **Foyer fiscal et catégories**, depuis la page **Budget**.
- Le mois en cours est rappelé sous le logo (en haut de l'écran sur un téléphone) : un clic y ramène.

## Premiers comptes

Tant que vous n'avez aucun compte, la page **Patrimoine** vous propose de dessiner votre pyramide
(**Dessinons votre pyramide**), en deux étapes : **Votre foyer fiscal**, si vous ne l'avez pas encore configuré, puis
**Vos comptes**. Patrimeter peut ainsi vous demander à qui est chaque compte. Pour vous en passer, ouvrez **Commencer
sans configurer le foyer**.

Choisissez ensuite comment créer vos comptes :

- **Répondre à quelques questions** (recommandé) : une question à la fois, en mots simples (« Avez-vous de l'argent de
  côté, disponible tout de suite ? »), avec une réponse par tranche ou un montant exact. Dans un foyer de plusieurs
  personnes, chacun a sa ligne, et un couple en a une **En commun**. **Créer mes comptes** crée ensuite les comptes
  correspondants.
- **Construire ma pyramide** : niveau par niveau, vous indiquez le solde de chaque compte que vous avez, et son
  titulaire. **Un autre** ajoute un compte du même type, par exemple le Livret A de votre conjoint.
- **Autres façons de commencer** : **Saisie express** sur une seule page, [import d'un fichier CSV](import-csv.md),
  ou création compte par compte ([comptes et crédits](comptes.md)).

Les comptes d'une seule personne portent son prénom : « Livret A · Camille ». Vous pouvez changer ces noms et les
titulaires ensuite, dans [Comptes](comptes.md).

Propriétaire d'un logement ou d'un bien locatif ? **Créer un bien immobilier** l'ajoute, avec votre part et ses
crédits ([biens immobiliers](biens.md)).

Des montants approximatifs suffisent pour commencer : ils sont marqués **à affiner** dans la
[saisie du mois](saisie.md#lire-lecran) jusqu'à ce que vous les corrigiez.

![Construire ma pyramide](../captures/bienvenue-pyramide-mobile.png)
![Répondre à quelques questions](../captures/bienvenue-questions-mobile.png)
![Saisie express des premiers comptes](../captures/saisie-express-mobile.png)

Ensuite, la page **Défis** propose vos **premiers pas**, une étoile chacun ([défis](defis.md)).

## Thème et langue

- Le bouton du thème passe du clair au sombre. Sans choix de votre part, le thème du système s'applique.
- Le bouton de langue (**FR** ou **EN**) choisit **Français** ou **English**. Par défaut, Patrimeter suit la langue de
  votre navigateur. Les montants suivent la langue : `1 234,56 €` en français, `€1,234.56` en anglais.

![Page Patrimoine en thème sombre](../captures/tableau-de-bord-sombre.png)

## Installer l'application

L'icône du téléphone, en haut de l'écran à côté du bouclier, ouvre **Installer l'application**. Patrimeter s'ajoute
alors à votre téléphone ou à votre ordinateur : une icône l'ouvre dans sa propre fenêtre, sans barre d'adresse.

- **Sur un iPhone ou un iPad**, que vous utilisiez Safari, Edge ou Chrome, un site ne peut pas lancer l'installation.
  Touchez **Partager**, puis **Sur l'écran d'accueil** (au besoin après **En voir plus**), et enfin **Ajouter**.
- **Avec Edge ou Chrome, sur un ordinateur ou sur Android**, cliquez sur **Installer**, puis confirmez. Il faut une
  adresse en `https://` et une fenêtre qui n'est pas privée.
- **Avec Firefox, sous Windows**, cliquez sur l'icône **Ajouter l'onglet à la barre des tâches**, à droite de la barre
  d'adresse.
- **Avec Safari, sur un Mac**, choisissez **Ajouter au Dock** dans le menu **Fichier**.

![Installer l'application sur un iPhone](../captures/installation-iphone.png)

Le panneau rappelle les étapes du navigateur que vous utilisez. L'icône est aussi sur la page de connexion, et elle
disparaît dans l'application installée.

L'application montre les mêmes pages que le site : elle a besoin du serveur, et vos montants ne sont pas gardés sur
l'appareil. Sur un iPhone, connectez-vous une fois de plus dans l'application installée, qui ne partage pas la session
du navigateur. Pour la retirer, désinstallez-la comme les autres.
