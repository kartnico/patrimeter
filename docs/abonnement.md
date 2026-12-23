# Faire payer l'accès

Vous hébergez Patrimeter pour d'autres et voulez qu'ils paient ? Le **mode abonnement** leur demande un abonnement à la
création de leur compte, réglé sur **votre** compte [Stripe](https://stripe.com/fr). Il est éteint par défaut, et la
démonstration reste gratuite.

## 1. Ce qu'il faut

- Une instance en `https://`, avec les inscriptions ouvertes et les tâches planifiées en service
  ([Linux](installation.md#7-services), [Docker](docker.md#3-demarrer)).
- Un compte Stripe.
- Pour de vrais paiements, une **clé d'activation** : elle s'achète une fois sur
  [patrimeter.fr](https://patrimeter.fr/activation.html), vaut pour l'adresse exacte d'une instance (`DEFAULT_URI`) et
  ne périme jamais.

La clé finance le développement de Patrimeter, qui reste un logiciel libre sous licence MIT, mode abonnement compris.

## 2. Essayer, sans payer

1. Dans Stripe, en **mode test**, créez une clé secrète limitée (**Développeurs > Clés API**), avec le droit d'écriture
   sur : *Checkout Sessions*, *Customer portal*, *Customers*, *Prices*, *Products* et *Subscriptions*.
2. Dans l'administration, page **Réglages**, rubrique **Abonnement** : collez cette clé, fixez un prix par mois, par an
   ou les deux, cochez **Faire payer l'accès à cette instance**, puis **Enregistrer**.
3. **Vérifier la clé Stripe** dit si Stripe l'accepte.
4. Créez un compte d'essai et payez avec la carte `4242 4242 4242 4242`, une date future et un code quelconque.

Aucune clé d'activation n'est demandée en mode test.

## 3. Passer aux vrais paiements

1. Dans Stripe, activez votre compte, puis enregistrez une fois les réglages du **portail client** (**Paramètres >
   Billing > Portail client**), avec la résiliation permise : vos utilisateurs s'en servent pour arrêter.
2. Créez une clé de production, avec les mêmes droits que celle d'essai.
3. Dans la rubrique **Abonnement**, remplacez la clé Stripe, collez votre clé d'activation et indiquez l'adresse de vos
   conditions de vente : elles sont alors à accepter avant de payer.

Les abonnements du mode test s'arrêtent là. Les comptes qui existent au premier démarrage du mode gardent un accès offert.

## 4. Ce que voient vos utilisateurs

| Situation | Accès |
|---|---|
| Nouveau compte | le prix, puis la page de paiement de Stripe ; rien d'autre avant l'abonnement |
| Essai gratuit, abonnement en cours | tout |
| Paiement refusé | tout, avec un rappel, tant que Stripe retente le paiement |
| Abonnement terminé | lecture et export seulement ; tout revient s'ils se réabonnent |
| Accès offert | tout, sans rien payer |

L'API et les agents IA suivent la même règle. Dans **Mon compte**, l'onglet **Abonnement** mène au portail de Stripe :
carte, factures et résiliation.

## 5. Au quotidien

- **Offrir l'accès** à quelqu'un, ou le retirer : page **Utilisateurs**, menu **Actions**.
- **Changer un prix** : il vaut pour les prochains abonnés. Les autres gardent le leur ; changez-le dans Stripe.
- **Supprimer un compte** arrête son abonnement ; Stripe garde ses factures. Le **suspendre** ne l'arrête pas : faites-le
  dans Stripe.
- **Arrêter le mode** rend l'accès gratuit, mais Stripe continue de prélever : arrêtez aussi les abonnements chez Stripe.
- **Rembourser** ou retrouver une facture : dans Stripe.
- Patrimeter relit chaque abonnement au moins une fois par jour. Stripe n'a pas besoin de joindre votre serveur.

Stripe reçoit l'adresse e-mail de l'utilisateur, un identifiant technique et la formule choisie. Jamais son patrimoine.
Patrimeter ne voit pas les cartes.

## 6. Vos obligations

Vous vendez un service et gardez les données d'autrui : conditions de vente, résiliation en ligne, factures, taxes,
protection des données personnelles. Patrimeter et Stripe vous aident, mais la conformité vous revient : faites-vous
conseiller.

## 7. Le mode ne tourne pas

La rubrique **Abonnement** dit ce qui manque ; en attendant, l'accès reste gratuit.

- **Clé d'activation refusée** : elle doit porter l'adresse de `DEFAULT_URI`, sans `https://`. Un changement d'adresse
  demande une nouvelle clé.
- **« Le service de paiement ne répond pas »** : la réponse de Stripe est dans les
  [journaux](supervision.md) de l'application, souvent un droit qui manque à la clé.
