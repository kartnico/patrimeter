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
- L'[envoi des e-mails](reglages.md#5-dans-ladministration) réglé : vos abonnés reçoivent leur contrat et leurs
  confirmations par e-mail.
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
3. **Les e-mails** : dans les paramètres de **Billing**, laissez Stripe prévenir vos clients d'un paiement refusé et de
   la fin d'un essai. Patrimeter n'envoie pas ces deux messages ; il envoie [les autres](#7-les-e-mails-envoyes).

Rien d'autre à régler : Patrimeter prépare lui-même, chez Stripe, le portail où vos utilisateurs changent de carte et
lisent leurs factures.

### Qui encaisse ?

À l'étape 2 de la page **Abonnement**, choisissez qui encaisse : vous, ou Stripe en son nom (*Managed Payments*).

| | Vous | Stripe, en son nom |
|---|---|---|
| Page de paiement | votre nom public | Link, la marque de Stripe, et votre nom public |
| Relevé bancaire | votre libellé | `LINK.COM*`, puis votre libellé |
| TVA | à votre charge | prise sur vos prix, puis reversée par Stripe |
| Litiges | à votre charge | traités par Stripe |
| Remboursements | vous seul | vous ; ou Stripe, sans votre accord, pendant 60 jours |
| Frais | ceux de Stripe | les mêmes, plus 3,5 % par paiement (en janvier 2027) |

**Dans les deux cas, vous restez le vendeur** : le [contrat de Stripe](https://stripe.com/fr/legal/managed-payments)
le précise. Vos conditions de vente, votre identité et votre médiateur de la consommation restent donc obligatoires.

Stripe n'accepte pas tous les comptes ni tous les pays
([conditions](https://docs.stripe.com/payments/managed-payments/eligibility)) : **Vérifier Stripe** vous le dit. Un
changement vaut pour les prochains abonnés ; les autres gardent la formule de départ.

## 3. Essayer, sans payer

1. Sur la page **Abonnement**, collez la clé de test, saisissez un code de votre application d'authentification, puis
   **Enregistrer la clé**.
2. Fixez un prix par mois, par an ou les deux, cochez **Faire payer l'accès à cette instance**, puis **Enregistrer**.
   Patrimeter essaie aussitôt Stripe : il ouvre puis referme une page de paiement, sans rien prélever, et prépare le
   portail de vos utilisateurs. **Vérifier Stripe** recommence cet essai.
3. Créez un compte d'essai et payez avec la carte `4242 4242 4242 4242`, une date future et un code quelconque.

Aucune clé d'activation n'est demandée avec une clé de test.

## 4. Vos conditions de vente

Collez leur texte à l'étape 3 de la page **Abonnement**, sans mise en forme, en français et si possible en anglais. Vos
utilisateurs les lisent et les acceptent avant de payer, puis les reçoivent en entier par e-mail : en France, un simple
lien ne suffit pas. Elles restent à un clic de chaque page, en bas de l'écran.

Elles disent au moins :

- qui vend : nom, adresse, téléphone et adresse e-mail ;
- ce qui est vendu, le prix, l'essai gratuit, la durée et le renouvellement ;
- comment résilier, et comment renoncer au contrat dans les quatorze jours ;
- ce que deviennent les données personnelles ;
- les garanties légales, et votre médiateur de la consommation.

Finissez par le formulaire de rétractation, dont le modèle est fixé par le
[code de la consommation](https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000045418600) :

```text
(Veuillez compléter et renvoyer le présent formulaire uniquement si vous
souhaitez vous rétracter du contrat.)

À l'attention de [votre nom, votre adresse et votre adresse e-mail] :

Je/nous (*) vous notifie/notifions (*) par la présente ma/notre (*)
rétractation du contrat portant sur la vente du bien (*)/pour la prestation de
services (*) ci-dessous :

Commandé le (*)/reçu le (*) :
Nom du (des) consommateur(s) :
Adresse du (des) consommateur(s) :
Signature du (des) consommateur(s) (uniquement en cas de notification du présent
formulaire sur papier) :
Date :

(*) Rayez la mention inutile.
```

Ces textes se saisissent dans l'administration seulement. Sans eux, **Adresse d'une page** montre vos conditions avant le
paiement, mais l'e-mail n'en donne que le lien.

## 5. Passer aux vrais paiements

1. Activez votre compte Stripe et refaites les réglages du [§ 2](#2-regler-stripe) en mode production.
2. Sur la page **Abonnement**, collez la clé de production et un code, puis **Remplacer la clé**. Collez ensuite votre
   clé d'activation et vérifiez vos conditions de vente.

Les abonnements d'essai s'arrêtent là. Les comptes qui existent au premier démarrage du mode gardent un accès offert.

## 6. Ce que voient vos utilisateurs

| Situation | Accès |
|---|---|
| Nouveau compte | vos prix, puis la page de paiement de Stripe ; rien d'autre avant l'abonnement |
| Essai gratuit, abonnement en cours | tout |
| Paiement refusé | tout, avec un rappel, tant que Stripe relance le paiement |
| Abonnement terminé, ou aucun mais des données déjà saisies | lecture et export seulement ; tout revient avec un abonnement |
| Accès offert | tout, sans rien payer |

Dans **Mon compte**, l'onglet **Abonnement** dit ce que chacun paie et la date du prochain paiement, avec trois
boutons : **Changer de carte**, **Voir mes factures** et **Résilier mon contrat**. Après un paiement refusé, **Payer
maintenant** mène à la facture en retard. L'API et les agents IA suivent la même règle.

- **Résilier mon contrat** : l'utilisateur donne son nom, vérifie un récapitulatif, puis confirme. Il garde son accès
  jusqu'à la fin de la période payée ou de l'essai, et peut reprendre son abonnement d'ici là.
- **Renoncer au contrat ici** : le lien est visible pendant les quatorze jours qui suivent l'abonnement, jusqu'au jour
  ouvrable suivant si le dernier tombe un samedi, un dimanche ou un jour férié. L'abonnement s'arrête aussitôt.

Ces demandes comptent tout de suite. Si Stripe ne répond pas, Patrimeter les lui répète toutes les heures.

## 7. Les e-mails envoyés

| Quand | Ce que Patrimeter envoie |
|---|---|
| À l'abonnement | le contrat : prix, dates, droit de renoncer et conditions de vente en entier |
| 45 jours avant un renouvellement annuel | la date limite pour ne pas renouveler, dans un encadré |
| À la résiliation | la confirmation, avec la date de fin |
| À la rétractation | l'accusé de réception, avec la date et l'heure ; et pour vous, à l'adresse `ADMIN_EMAIL`, qui rembourser |

Un contrat ou un rappel de renouvellement qui n'a pas pu partir est retenté chaque jour.

## 8. Au quotidien

- **Suivre** : la page **Abonnement** compte les abonnés, les essais, les paiements en retard et les accès offerts.
- **Offrir l'accès** à quelqu'un, ou le retirer : page **Utilisateurs**, menu **Actions**.
- **Remplacer ou retirer la clé Stripe** : étape 1 de la page **Abonnement**, avec un code de votre application
  d'authentification. Supprimez ensuite l'ancienne clé chez Stripe.
- **Changer un prix** : il vaut pour les prochains abonnés. Les autres gardent le leur ; changez-le dans Stripe.
- **Supprimer un compte** arrête son abonnement ; Stripe garde ses factures. Le **suspendre** ne l'arrête pas : faites-le
  dans Stripe.
- **Arrêter le mode** rend l'accès gratuit, mais Stripe continue de prélever : arrêtez aussi les abonnements chez Stripe.
  Vos abonnés gardent l'onglet **Abonnement** pour résilier eux-mêmes.
- **Rembourser une rétractation** : la page **Abonnement** liste celles des 30 derniers jours, avec la date limite et le
  lien vers Stripe. Pendant l'essai gratuit, il n'y a rien à rembourser.
- **Rembourser** quelqu'un d'autre ou retrouver une facture : dans Stripe.

Patrimeter relit chaque abonnement au moins une fois par jour. Stripe n'a pas besoin de joindre votre serveur.

Stripe reçoit l'adresse e-mail de l'utilisateur, un identifiant technique et la formule choisie. Jamais son patrimoine.
Patrimeter ne voit pas les cartes.

## 9. Vos obligations

Patrimeter suit les étapes que le code de la consommation français demande pour vendre un abonnement en ligne à des
particuliers : commande, confirmation, rétractation, résiliation et renouvellement. Le reste vous revient : le contenu de
vos conditions, un médiateur de la consommation, les remboursements, les factures, les taxes et la protection des données
personnelles. Faites-vous conseiller, surtout si vous vendez hors de France.

## 10. En cas de problème

La page **Abonnement** dit ce qui manque ; en attendant, l'accès reste gratuit.

- **Clé d'activation refusée** : elle doit porter l'adresse de `DEFAULT_URI`, sans `https://`. Un changement d'adresse
  demande une nouvelle clé.
- **« Stripe refuse la demande »** : sa réponse suit, en anglais. Elle nomme souvent l'autorisation qui manque à la clé.
- **« Le service de paiement ne répond pas »**, chez un utilisateur : **Vérifier Stripe** dit pourquoi ; le détail est dans
  les [journaux](supervision.md) de l'application.
- **« Les e-mails ne partent pas »** : réglez leur envoi dans l'administration ; les contrats en attente partent ensuite.
- **« Les abonnements ne sont pas relus »** : les tâches planifiées ne tournent pas, ou la clé Stripe ne vaut plus.
- **Mode activé par le fichier d'environnement** (`SUBSCRIPTION_ENABLED`) : les comptes déjà créés n'ont alors pas d'accès
  offert et passent en lecture seule. Offrez-leur l'accès depuis la page **Utilisateurs**.
