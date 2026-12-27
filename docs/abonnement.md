# Faire payer l'accès

Vous hébergez Patrimeter pour d'autres et voulez qu'ils paient ? Le **mode abonnement** leur demande un abonnement à la
création de leur compte, réglé sur **votre** compte [Stripe](https://stripe.com/fr). Il est éteint par défaut, et la
démonstration reste gratuite.

Pour l'activer : dans l'administration, page **Réglages**, rubrique **Abonnement**, bouton **Régler l'abonnement**. La
page qui s'ouvre suit cinq étapes, coche celles qui sont faites et dit ce qui manque.

![Administration : régler l'abonnement](https://docs.patrimeter.fr/fr/captures/administration-abonnement-ordinateur.png)

## 1. Ce qu'il faut

- Une instance en `https://`, avec les inscriptions ouvertes et les tâches planifiées en service
  ([Linux](installation.md#7-services), [Docker](docker.md#4-demarrer)).
- Un compte Stripe.
- Pour de vrais paiements, une **clé d'activation** : elle s'achète une fois sur
  [patrimeter.fr](https://patrimeter.fr/activation.html), vaut pour l'adresse exacte d'une instance (`DEFAULT_URI`) et
  ne périme jamais.

La clé finance le développement de Patrimeter, qui reste un logiciel libre sous licence MIT, mode abonnement compris.

## 2. Régler Stripe

Stripe sépare l'essai et les vrais paiements : faites ces réglages d'abord dans un **environnement de test**, puis, plus
tard, en **mode production**.

1. **La clé** : dans **Développeurs > Clés API**, cliquez sur **Créer une clé secrète** et choisissez ses
   autorisations : écriture sur *Checkout Sessions*, *Customer portal*, *Customers*, *Prices*, *Products* et
   *Subscriptions*, et rien d'autre.
2. **Les paiements refusés** : par défaut, Stripe les représente pendant deux semaines, puis annule l'abonnement. Gardez
   ce réglage (**Billing > Recouvrement de revenus > Relances**) : sinon, un utilisateur qui ne paie plus garde son accès.
3. **Les e-mails** : dans les paramètres de **Billing**, laissez Stripe prévenir vos clients d'un paiement refusé, d'une
   fin d'essai ou d'un renouvellement. Patrimeter n'envoie pas ces messages.

Rien d'autre à régler : Patrimeter prépare lui-même, chez Stripe, le portail où vos utilisateurs changent de carte,
lisent leurs factures et résilient.

## 3. Essayer, sans payer

1. Sur la page **Abonnement**, collez la clé de test, avec un code de votre application d'authentification : il protège
   le compte qui reçoit les paiements. Fixez un prix par mois, par an ou les deux, cochez **Faire payer l'accès à cette
   instance**, puis **Enregistrer**.
2. Patrimeter essaie aussitôt Stripe : il ouvre puis referme une page de paiement, sans rien prélever, et prépare le
   portail de vos utilisateurs. **Vérifier Stripe** recommence cet essai.
3. Créez un compte d'essai et payez avec la carte `4242 4242 4242 4242`, une date future et un code quelconque.

Aucune clé d'activation n'est demandée avec une clé de test.

## 4. Passer aux vrais paiements

1. Activez votre compte Stripe et refaites les réglages du [§ 2](#2-regler-stripe) en mode production.
2. Sur la page **Abonnement**, remplacez la clé Stripe, collez votre clé d'activation et indiquez l'adresse de vos
   conditions de vente : elles sont alors à accepter avant de payer.

Les abonnements d'essai s'arrêtent là. Les comptes qui existent au premier démarrage du mode gardent un accès offert.

## 5. Ce que voient vos utilisateurs

| Situation | Accès |
|---|---|
| Nouveau compte | vos prix, puis la page de paiement de Stripe ; rien d'autre avant l'abonnement |
| Essai gratuit, abonnement en cours | tout |
| Paiement refusé | tout, avec un rappel, tant que Stripe relance le paiement |
| Abonnement terminé, ou aucun mais des données déjà saisies | lecture et export seulement ; tout revient avec un abonnement |
| Accès offert | tout, sans rien payer |

Dans **Mon compte**, l'onglet **Abonnement** dit ce que chacun paie et la date du prochain paiement, avec trois
boutons : **Changer de carte**, **Voir mes factures** et **Résilier**. Après un paiement refusé, **Payer maintenant** mène
à la facture en retard. L'API et les agents IA suivent la même règle.

## 6. Au quotidien

- **Suivre** : la page **Abonnement** compte les abonnés, les essais, les paiements en retard et les accès offerts.
- **Offrir l'accès** à quelqu'un, ou le retirer : page **Utilisateurs**, menu **Actions**.
- **Changer un prix** : il vaut pour les prochains abonnés. Les autres gardent le leur ; changez-le dans Stripe.
- **Supprimer un compte** arrête son abonnement ; Stripe garde ses factures. Le **suspendre** ne l'arrête pas : faites-le
  dans Stripe.
- **Arrêter le mode** rend l'accès gratuit, mais Stripe continue de prélever : arrêtez aussi les abonnements chez Stripe.
  Vos abonnés gardent l'onglet **Abonnement** pour résilier eux-mêmes.
- **Rembourser** ou retrouver une facture : dans Stripe.

Patrimeter relit chaque abonnement au moins une fois par jour. Stripe n'a pas besoin de joindre votre serveur.

Stripe reçoit l'adresse e-mail de l'utilisateur, un identifiant technique et la formule choisie. Jamais son patrimoine.
Patrimeter ne voit pas les cartes.

## 7. Vos obligations

Vous vendez un service et gardez les données d'autrui : conditions de vente, résiliation en ligne, factures, taxes,
protection des données personnelles. Patrimeter et Stripe vous aident, mais la conformité vous revient : faites-vous
conseiller.

## 8. En cas de problème

La page **Abonnement** dit ce qui manque ; en attendant, l'accès reste gratuit.

- **Clé d'activation refusée** : elle doit porter l'adresse de `DEFAULT_URI`, sans `https://`. Un changement d'adresse
  demande une nouvelle clé.
- **« Stripe refuse la demande »** : sa réponse suit, en anglais. Elle nomme souvent l'autorisation qui manque à la clé.
- **« Le service de paiement ne répond pas »**, chez un utilisateur : **Vérifier Stripe** dit pourquoi ; le détail est dans
  les [journaux](supervision.md) de l'application.
- **« Les abonnements ne sont pas relus »** : les tâches planifiées ne tournent pas, ou la clé Stripe ne vaut plus.
- **Mode activé par le fichier d'environnement** (`SUBSCRIPTION_ENABLED`) : les comptes déjà créés n'ont alors pas d'accès
  offert et passent en lecture seule. Offrez-leur l'accès depuis la page **Utilisateurs**.
