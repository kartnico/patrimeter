# Comptes et crédits

Un **compte** est ce que vous possédez (compte courant, livret, assurance-vie, PEA…), un **crédit** ce que vous devez
(prêt immobilier, prêt à la consommation…). Ils se gèrent depuis le bouton **Comptes**, en haut de la page
**Patrimoine**. Les biens immobiliers ont leur propre page : [biens immobiliers](biens.md). Pour créer beaucoup de
comptes d'un coup depuis un tableur : [import CSV](import-csv.md).

La liste range vos comptes par niveau de la pyramide, avec leur solde du mois et leur statut : **saisi** ce mois-ci,
ou **reporté** (dernier solde connu). Un crédit porte la mention **dû**. Le nom d'un compte ouvre sa fiche.

![Liste des comptes](../captures/comptes-ordinateur.png)

## Ajouter un compte ou un crédit

Cliquez sur **+ Ajouter**, en haut de la page **Patrimoine** ou de la liste des comptes, puis choisissez ce que vous
ajoutez : compte courant, livret, assurance-vie, PEA, crédit, or… Vous pouvez aussi le taper dans **Chercher**
(« LDDS », « voiture », « prêt ») : Entrée ouvre la première proposition.

![Ce que vous pouvez ajouter](../captures/ajouter-ordinateur.png)

Le formulaire ne demande que l'essentiel :

| Champ | Rôle |
|---|---|
| Type | Le type exact (Livret A, LDDS, LEP…) : il donne le niveau de la pyramide |
| Nom | Facultatif, comme vous l'appelez (« Livret A de Marie ») ; laissé vide, le nom du type |
| Solde actuel | Facultatif : le solde du mois en cours. Pour un crédit, le **capital restant dû** |
| Bien financé | Pour un crédit, le bien qu'il a payé, s'il est déjà dans Patrimeter |
| Titulaire | À qui il appartient : le couple (avec la part de chacun), un adulte ou un enfant. Proposé dès que le foyer compte deux personnes |
| Plus de détails | Date d'ouverture (le compte entre dans votre patrimoine à partir de ce mois) et niveau de la pyramide, déjà remplis |

![Nouveau compte](../captures/nouveau-compte-ordinateur.png)

Bon à savoir :

- Pour un crédit, saisissez le **capital restant dû**, en positif : Patrimeter le déduit du niveau.
- Pour un objet de valeur (or, bijoux, montre, voiture…), saisissez sa valeur de revente estimée ; il compte au niveau
  Exotique.
- Gérant ou associé d'une société : choisissez **Entreprise**, puis **Parts de société non cotée** ou **Compte courant
  d'associé**.
- Rien ne correspond ? **Autre** montre tous les types, avec le niveau et la nature à choisir : **actif** (ce que vous
  possédez) ou **passif** (ce que vous devez).

## Soldes mensuels

La fiche d'un compte commence par son dernier solde connu, et liste les autres mois par mois. **Ajouter ou corriger le
solde** corrige un mois passé. Pour le mois en cours, la [saisie du mois](saisie.md) va plus vite : tous les comptes sur
un seul écran.

### Lire un relevé bancaire

Plutôt que de recopier un solde, **Ou lire le solde d'un relevé bancaire** lit le fichier que votre banque exporte au
format **OFX** (ou QFX) ou **CAMT.053**. Patrimeter remplit le mois et le montant : vérifiez-les, puis enregistrez.
Pour un crédit, le solde négatif du relevé devient le capital restant dû.

Les fichiers **QIF** et **CSV** des banques ne contiennent que les opérations, pas le solde : exportez plutôt un relevé
OFX ou CAMT.053.

## Clôturer, réactiver, supprimer

- **Archiver**, avec une date de clôture : le compte ne compte plus à partir du mois de sa clôture, mais son
  historique reste.
- **Réactiver le compte** : remet en service un compte archivé.
- **Supprimer définitivement** : le compte et tous ses soldes disparaissent, historique compris.
