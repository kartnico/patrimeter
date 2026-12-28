# Patrimoine et historique

## Patrimoine

La page **Patrimoine** s'ouvre à la connexion. Elle montre votre **patrimoine net** du mois sous forme de
**pyramide**, en six niveaux :

| Niveau | Exemples |
|---|---|
| Résidence principale | Votre résidence et son crédit |
| Épargne de précaution | Compte courant, livrets, espèces |
| Fonds euros | Fonds euros d'assurance-vie |
| Actions | PEA, compte-titres, unités de compte, PER, épargne salariale |
| Immobilier | Biens locatifs, résidence secondaire, terrain, parking, SCPI |
| Exotique | Parts de société non cotée, capital-investissement, cryptoactifs, or, œuvres d'art, voiture |

- Chaque niveau affiche sa **valeur nette** (ses actifs moins ses crédits) et sa part du total.
- Les flèches et le sélecteur changent de mois.
- Un compte sans solde pour le mois garde son **dernier solde connu**. Il compte de son mois d'ouverture jusqu'au mois
  qui précède sa clôture.
- Les boutons **Comptes**, **Biens immobiliers** et **Indicateurs**, en haut, mènent au détail : [comptes](comptes.md),
  [biens](biens.md), [indicateurs](indicateurs.md).
- Un clic sur un niveau de la pyramide surligne ses lignes dans les tableaux de la page ; **Échap** retire le
  surlignage.

![Page Patrimoine sur téléphone](../captures/tableau-de-bord-mobile.png)

Avec un [budget](budget.md), la page montre aussi où vous en êtes de votre **Indépendance financière**, avec vos
hypothèses de [Simulation › Long terme](simulation.md#a-long-terme).

Si le foyer du budget compte deux personnes, choisissez **Tout le foyer** ou une personne : la page ne garde alors que
sa part de chaque compte, selon le **titulaire** du compte. Dans un [compte famille](famille.md), le choix porte sur
**Toute la famille**, un membre ou **Comptes de la famille**.

## Tendances du patrimoine

**Tendances du patrimoine** compare l'évolution de votre patrimoine net sur 3, 6 et 12 mois à celle de la période
d'avant : progresse-t-il plus vite ou moins vite ?

À partir du 20 du mois, si le mois en cours n'est pas saisi, la page le rappelle, avec un lien vers la
[saisie](saisie.md).

## Partager un rapport

**Partager**, à côté du choix du mois, ouvre un **rapport** à montrer à vos proches : le patrimoine net, son évolution
sur 1 mois et sur 1 an, la pyramide, ce que vous possédez et ce que vous devez.

![Rapport à partager, sur téléphone](../captures/rapport-mobile.png)

- Le rapport montre les niveaux de la pyramide, jamais le nom de vos comptes ni de vos banques.
- **Masquer les montants** ne garde que les **pourcentages**.
- **Afficher mes étoiles** ajoute l'étage atteint de votre pyramide d'habitudes et vos étoiles ([défis](defis.md)).
- **Partager l'image** ouvre le partage de votre appareil : WhatsApp, Signal, e-mail… Là où il n'y en a pas, comme sur
  certains ordinateurs, le même bouton l'enregistre.
- Patrimeter ne publie rien : seule l'image que vous partagez quitte votre appareil. Avec les montants, elle les
  rend publics.

![Rapport sans montants, en pourcentages](../captures/rapport-pourcentages-mobile.png)

## Répartition de vos placements

Ce tableau compare la part de chaque niveau dans vos **placements** à l'allocation « équilibrée »
d'[Avenue des Investisseurs](https://avenuedesinvestisseurs.fr/allocation-patrimoniale-repartition-allocation-ideale-actifs/)
(février 2026), dont s'inspire la pyramide :

| Niveau | Repère |
|---|---|
| Fonds euros | 45 % |
| Actions | 25 % |
| Immobilier | 25 % |
| Exotique | 5 % (10 % au plus) |

La résidence principale et l'épargne de précaution ne comptent pas dans les placements.

### Depuis le début de l'année

Le tableau suivant montre de combien chaque niveau a varié depuis fin décembre. La variation comprend vos versements
et vos retraits, mais aussi les **plus-values**, les **moins-values** et le capital remboursé des crédits.

## Recommandations

L'encadré **Recommandations** lit la pyramide du mois avec votre [budget](budget.md) :

- **Épargne de précaution** : combien de mois de dépenses elle couvre, face à la cible du foyer (3 mois par défaut, à
  régler dans **Foyer fiscal et catégories**) ;
- **Pyramide** : elle se construit par la base. L'encadré signale par exemple des actions détenues alors que l'épargne
  de précaution n'atteint pas sa cible, ou un écart de 15 points ou plus avec le repère de répartition.

Chaque constat porte un mot (**Alerte**, **Attention**, **Bon point**, **À noter**) et une icône, en plus de sa
couleur. Sans budget pour le mois, l'encadré invite à le saisir.

## Votre place parmi les ménages et les adultes

Deux cartes situent votre patrimoine net :

- parmi les **ménages français**, d'après l'Insee (enquête Histoire de vie et Patrimoine 2023-2024, médiane :
  148 100 €) ;
- parmi les **adultes du monde**, d'après UBS (Global Wealth Report 2026), seuils convertis en euros au cours de la BCE
  du 31 décembre 2025.

**Repères et source** détaille les seuils. Le calcul se fait sur votre serveur. Si vous ne suivez que votre part, votre
place parmi les ménages est sous-estimée ; si vous suivez un couple, votre place parmi les adultes est surestimée.

## Historique

En bas de la page, une courbe montre chaque mois :

- **Brut** : tout ce que vous possédez ;
- **Dettes** : ce que vous devez ;
- **Net** : le brut moins les dettes, seul affiché si vous n'avez aucun crédit.

Passez la souris ou le doigt sur la courbe : les chiffres du mois s'affichent au-dessus. Un clic les garde, puis
**Voir ce mois** ouvre la page de ce mois. Au clavier, atteignez la courbe avec **Tab**, puis lisez-la avec les flèches.

Une icône marque l'ajout d'un bien ou la fin d'un crédit. **1 an**, **5 ans** et **Tout** changent la période.
**Valeurs mensuelles**, sous la courbe, donne les mêmes chiffres en tableau.

**Et demain ?** prolonge la courbe avec vos hypothèses de [simulation](simulation.md#a-long-terme), en euros
d'aujourd'hui, avant impôts, avec une zone entre hypothèses basses et hautes. Décochez un événement ponctuel (héritage,
travaux…) pour voir ce qu'il change.

![Historique, période Et demain ?](../captures/patrimoine-demain-ordinateur.png)

> Repères indicatifs, à adapter à votre situation : ce n'est pas un conseil en investissement.
