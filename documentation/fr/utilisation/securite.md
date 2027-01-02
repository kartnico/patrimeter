# Mon compte

Le bouton **Mon compte** (icône de profil), en bas de la barre de gauche sur un ordinateur ou en haut à droite sur un
téléphone, ouvre le menu du compte : **Mon profil**, **Agents IA** (si l'administrateur les a activés, voir
[API et MCP](api.md)), **Documentation** et **Déconnexion**.

La page **Mon compte** réunit tous les réglages, en onglets :

| Onglet | Pour |
|---|---|
| Profil | Adresse, mot de passe, [rappel de saisie](#rappel-de-saisie), [langue des e-mails](#langue-des-e-mails), [vos données](donnees.md), [suppression du compte](#supprimer-votre-compte) |
| Connexion et sécurité | Second facteur, passkeys, [sessions ouvertes](#sessions-ouvertes), [navigateurs de confiance](#navigateurs-de-confiance), journal des connexions |
| Comptes | Vos [comptes et crédits](comptes.md) |
| Biens immobiliers | Vos [biens](biens.md) |
| Foyer fiscal et catégories | Le foyer et les catégories du [budget](budget.md) |
| Carbure | Le lien avec [Carbure](carbure.md) |
| Agents IA | Les jetons et applications de l'[API et du service MCP](api.md) |
| Abonnement | Votre abonnement, si l'administrateur [fait payer l'accès](../exploitation/abonnement.md) : prochain paiement, carte, factures, résiliation, rétractation |

![Page Mon compte, onglet Profil](../captures/securite-ordinateur.png)

Les actions sensibles (changer d'application d'authentification, créer un jeton, exporter ses données, supprimer le
compte…) demandent de **confirmer votre identité** avec votre mot de passe, pour 5 minutes.

![Page Mon compte, onglet Connexion et sécurité](../captures/securite-connexion-ordinateur.png)

Un e-mail vous prévient de chaque changement de sécurité. Si vous n'en êtes pas l'auteur, il indique la marche à suivre.

## Vos données chiffrées

Vos comptes, soldes, biens, budget, objectifs et scénarios sont chiffrés avec une clé qui n'appartient qu'à vous,
verrouillée par votre mot de passe. Le bouclier le rappelle, sur la page de connexion puis en haut à droite de chaque
page ; un clic dessus détaille ce qui est protégé. Le détail technique est dans
[Chiffrement](../exploitation/encryption.md).

## Sessions ouvertes

**Sessions ouvertes**, dans l'onglet **Connexion et sécurité**, liste chaque appareil où vous êtes connecté. Une
session se ferme seule après 30 minutes sans activité, et au plus tard 12 heures après la connexion.

**Déconnecter** ferme une session ; **Déconnecter mes autres sessions** les ferme toutes sauf la vôtre. Si vous ne
reconnaissez pas un appareil, déconnectez-le, puis changez de mot de passe.

## Navigateurs de confiance

À la connexion, **Faire confiance à ce navigateur pendant 30 jours** évite de redemander le code de vérification sur ce
navigateur pendant 30 jours. Ne le cochez jamais sur un ordinateur partagé.

**Navigateurs de confiance**, dans l'onglet **Connexion et sécurité**, les liste ; **Retirer** en retire un. Changer de
mot de passe les retire tous.

## Rappel de saisie

Dans l'onglet Profil, **Rappel de saisie** vous envoie un e-mail, avec un lien vers la saisie, si les soldes du mois ne
sont pas encore saisis. Répondez à **Quand ?** :

| Choix | Exemples |
|---|---|
| **Jamais** | aucun e-mail (réglage de départ) |
| **Chaque mois, à date fixe** | le 25, le dernier jour |
| **Chaque mois, un jour de la semaine** | le 1er lundi, le dernier vendredi |
| **Chaque semaine** | tous les lundis, tant que le mois n'est pas saisi |

Choisissez aussi l'heure, de 7 h à 21 h. Une fois le réglage enregistré, **Prochain rappel** en donne la date. Le rappel
ne contient aucun montant ; un lien en bas de l'e-mail le désactive.

Ajoutez l'adresse de l'expéditeur, indiquée dans la section, à vos contacts, pour que le rappel n'arrive pas dans les
indésirables.

Le rappel et la langue des e-mails, ci-dessous, ne concernent que les comptes qui ont une adresse e-mail, sur une
instance qui envoie des e-mails.

## Langue des e-mails

Dans l'onglet Profil, **Langue des e-mails** : **Français**, **English**, ou celle de l'interface au moment de l'envoi
(par défaut).

## Sur un téléphone

La barre du bas garde quatre entrées : **Patrimoine**, **Budget**, **Saisie** au centre, et **Objectifs**. Les autres
pages sont sous **Plus**.

## Supprimer votre compte

Dans l'onglet **Profil**, **Supprimer mon compte** : confirmez votre identité, saisissez l'adresse e-mail de votre
compte (ou son identifiant, s'il a été créé sans adresse), puis confirmez.

- Tout est supprimé, et rien ne peut être récupéré, pas même par l'administrateur : **exportez d'abord vos données**
  si vous voulez les garder ([vos données](donnees.md)).
- Un e-mail confirme la suppression.
- Les données exportées vers un compte famille y restent : c'est ce compte qui les retire.

## Mot de passe oublié

**Mot de passe oublié ?**, sur la page de connexion, envoie un lien valable 30 minutes. Rien reçu après quelques
minutes ? Vérifiez l'adresse rappelée à l'écran et vos indésirables, puis **Demander un autre lien**. Si votre instance
n'envoie pas d'e-mails, ou si votre compte n'a pas d'adresse, demandez ce lien à l'administrateur. Ensuite :

- **avec votre clé de récupération** : vous choisissez un nouveau mot de passe, et vos données sont conservées ;
- **sans elle** : vous retrouvez l'accès, mais **vos données sont perdues**. Personne, pas même l'administrateur, ne
  peut les récupérer.

Avec une passkey qui déverrouille vos données, aucun lien n'est nécessaire : connectez-vous avec elle, puis, dans
l'onglet **Profil**, section **Mot de passe**, choisissez **Confirmer avec une passkey (FIDO2)**. Votre ancien mot de
passe n'est plus demandé.

## Téléphone perdu

Connectez-vous avec un **code de secours**, puis changez d'application d'authentification dans Mon compte. Sans code
de secours, l'administrateur peut réinitialiser votre second facteur, après avoir vérifié votre identité.
