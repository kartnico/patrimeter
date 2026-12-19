# Simulation

Menu **Simulation** de la barre principale, entre Objectifs et Défis, en trois onglets : **Coup dur**,
[**Long terme**](#a-long-terme) et [**Crédit**](#credit). Rien n'est modifié dans vos données. Dans chaque graphique,
survoler une partie ou sa légende la met en avant ; un clic sur la légende la garde, un second clic, un clic ailleurs ou
**Échap** la relâche.

**Coup dur** : et si un revenu du foyer baissait ? À partir de votre budget et de votre patrimoine du mois, Patrimeter
projette les 36 mois suivants : combien de temps le foyer tiendrait, dans quel ordre puiser dans vos réserves, et ce que
vous pourriez décider.

> **Pas un conseil en investissement.** Repères indicatifs, à adapter à votre situation : ce n'est pas un conseil en
> investissement. Avant une vente ou un rachat, rapprochez-vous de votre notaire, de votre banque ou d'un conseiller
> agréé. Les montants sont les vôtres : Patrimeter ne calcule ni vos droits (chômage, arrêt maladie, invalidité) ni
> les impôts.

![Simulation](../captures/simulation-ordinateur.png)

## Ce dont la simulation a besoin

- Le [budget du foyer](budget.md) en vigueur ce mois-ci : le revenu net de chaque adulte et les trois groupes de la
  règle 50/30/20 (besoins, envies, épargne). Sans foyer fiscal ni budget, la page invite à les renseigner.
- Le patrimoine du mois : l'épargne de précaution, le fonds euros, les actions, les placements exotiques et les
  [biens immobiliers](biens.md), comptés pour votre part et nets de leurs crédits. La résidence principale est
  toujours mise à part.

## Les scénarios

En haut de la page **Simulation**, une carte par scénario :

- trois **scénarios prêts**, sur l'adulte qui gagne le plus : revenu réduit de 40 % pendant un an (arrêt maladie,
  temps partiel) ; perte d'emploi, 60 % du revenu pendant 18 mois puis rien pendant 6 mois ; plus aucun revenu.
  L'épargne mensuelle y est suspendue et les envies restent entières ;
- vos **scénarios enregistrés**, dix au plus, chiffrés comme le reste de vos données et repris dans
  l'[export](donnees.md).

Chaque carte donne le statut (**Couverte**, **Tendue** ou **Critique**, avec une icône et le mot), les revenus du foyer
au plus bas, le manque mensuel, une bande des 36 mois et le mois où les réserves s'épuisent. La bande reste grise tant
que vos réserves couvrent le manque ; les mois que plus rien ne couvre y sont en rouge. Un repère marque la fin de
chaque année, « 1 an », « 2 ans » et « 3 ans » écrits dessous. Un clic sur une carte affiche
ses résultats, sur toute la largeur, sous les cartes. **Gérer les scénarios** mène à la saisie de vos scénarios.

## Créer et régler un scénario

Vos scénarios se créent et se modifient dans **Saisie du mois**, onglet **Scénarios**, comme les
[objectifs](objectifs.md) : la liste de vos scénarios, avec le statut de chacun ; le nom d'un scénario ouvre ses
réglages. **+ Nouveau scénario** demande d'abord le genre : **Coup dur** en crée un à partir du premier scénario
prêt, **Long terme** ouvre les [hypothèses à long terme](#a-long-terme), **Crédit** ouvre l'onglet [Crédit](#credit) ;
**Partir d'un scénario prêt à l'emploi** propose les trois coups durs prêts comme point de départ. Vos scénarios de
crédit sont listés en bas de la page.

![Saisie des scénarios](../captures/saisie-scenarios-ordinateur.png)
![Nouveau scénario](../captures/saisie-scenario-nouveau-ordinateur.png)

| Réglage | Rôle |
|---|---|
| **Qui perd des revenus ?** | L'adulte concerné, pour un couple. |
| **Période 1** | Son revenu net par mois pendant la période, et le nombre de mois. |
| **Période 2** (facultative) | Une seconde période (fin des indemnités, temps partiel…) : 0 mois pour aucune. |
| **Ensuite** | Son revenu une fois les périodes passées : 0 s'il ne revient pas. |
| **Réactions du foyer** | Suspendre l'épargne mensuelle, et réduire les envies de 0 à 100 %. |

Les réglages se font avec des curseurs, à l'euro près : les résultats suivent à mesure. Sans JavaScript, **Simuler** les
recalcule. Choisir l'autre adulte recharge la page, avec ses bornes et son prénom. Vos montants ne passent jamais par
l'adresse de la page (ni journaux du serveur, ni historique du navigateur) : un favori rouvre un scénario prêt ou
enregistré, pas des réglages en cours. Sur un ordinateur, les réglages restent à gauche des résultats ; sur un
téléphone, les résultats suivent les réglages.

Pour garder un scénario, donnez-lui un nom (**Nom du scénario**), puis **Enregistrer ce scénario**. Un scénario
enregistré se modifie (**Enregistrer les modifications**), se copie (**Enregistrer comme nouveau scénario**) ou se
supprime (**Supprimer ce scénario**, après confirmation). Après l'enregistrement, la liste de vos scénarios s'affiche ;
la page Simulation le montre parmi les autres.

## Lire les résultats

- **Statut** : **Situation couverte** quand l'épargne de précaution suffit, **Situation tendue** quand il faut aussi
  entamer le fonds euros, **Situation critique** quand il faudrait vendre des placements ou un bien.
- **Revenus du foyer au plus bas** (sur les 36 mois), **Manque au pire mois** et **Tenir sans rien vendre** : le nombre
  de mois que l'épargne de précaution et le fonds euros couvrent.
- **Épargne disponible, mois par mois** : l'épargne de précaution, le fonds euros, puis les actions et placements
  exotiques, empilés, en vert, bleu et orange, les couleurs des flux du budget ; un repère rouge sous l'axe marque
  chaque mois que plus aucune réserve financière ne couvre. **Voir les chiffres mois par mois** ouvre le tableau des 36
  mois.

Le calcul, chaque mois : les revenus du budget, celui de l'adulte concerné remplacé par celui du scénario, face aux
dépenses (besoins, envies après réduction, épargne sauf si elle est suspendue). Le manque est pris dans l'ordre :
épargne de précaution, fonds euros, actions, puis placements exotiques ; un mois où les revenus dépassent les dépenses
reconstitue l'épargne de précaution. Ni intérêts, ni inflation, ni impôts : des ordres de grandeur.

## Plan proposé et pistes

**Plan proposé** : ce que montre la projection, mois par mois, avec le mois du calendrier, au conditionnel : l'épargne
suspendue et les envies réduites, l'épargne de précaution, les rachats partiels sur le fonds euros (au premier mois où
il est entamé), la vente d'une partie des placements. Quand les réserves financières ne suffisent plus, l'immobilier
vient dans cet ordre, chaque étape seulement si les précédentes ne suffisent pas : la revente de parts d'immobilier
papier, la location ou la vente d'un bien hors résidence principale (six mois avant d'en avoir besoin, car la démarche
prend plusieurs mois), puis la résidence principale, en dernier recours. Un bien n'est nommé que s'il est le seul de son
espèce : le plan ne choisit pas entre plusieurs. Quand le revenu revient au-dessus des dépenses, le plan indique que
l'excédent reconstituerait d'abord l'épargne de précaution.

**Pistes tirées de votre patrimoine** : vos propres réserves et biens, de la plus disponible à la plus engageante, avec
le nombre de mois que chacun couvrirait au manque du pire mois : le budget (épargne suspendue, envies réduites, et ce
qui reste possible), l'épargne de précaution, le fonds euros, les actions, les placements exotiques, l'immobilier papier
(SCPI, OPCI, SIIC, SCI : des parts revendues en quelques semaines à quelques mois), les biens hors résidence
principale, puis la résidence principale, **Non retenue** tant que les autres pistes suffisent.

**Dans le couple** : la part de chacun au compte joint (répartition selon les revenus ou fixe, page
[saisie du budget](budget.md)) et, si vous avez des crédits, les points à vérifier avec votre banque (pause ou baisse
des échéances, assurance emprunteur).

![Scénario critique sur un téléphone](../captures/simulation-critique-mobile.png)

## À long terme

L'onglet **Long terme**, à côté de **Coup dur**, projette votre patrimoine hors résidence principale sur 10 à 40 ans,
selon **vos** hypothèses, en euros d'aujourd'hui, et dit quand il couvrirait vos dépenses. Comme pour les coups durs,
l'onglet ne fait que montrer : en haut, des **cartes** résument les jeux d'hypothèses, **Hypothèses basses** (les
rendements du jeu montré moins 1,5 point), le jeu montré (les **Valeurs de départ**, sans rendement, ou un scénario
enregistré), **Hypothèses hautes** (plus 1,5 point), puis vos autres scénarios à long terme ; dessous, sur la même
largeur, les résultats de la carte choisie. Les basses et les hautes décalent vos propres rendements : ce ne sont pas
des prévisions.

![Simulation à long terme](../captures/simulation-long-terme-ordinateur.png)
![Hypothèses du long terme](../captures/saisie-scenario-long-terme-ordinateur.png)

**Gérer les scénarios** mène à **Saisie du mois**, onglet **Scénarios** : **+ Nouveau scénario** demande le genre de
scénario ; la liste **Scénarios à long terme** ouvre les réglages de chacun, et
**Voir les résultats** sa carte. Les hypothèses se règlent à gauche (dessous sur un téléphone), avec des curseurs ;
les résultats suivent sans recharger la page, et rien n'est enregistré tant que vous n'enregistrez pas :

- **Horizon** (10 à 40 ans) et **Épargne mensuelle** : celle du budget du mois au départ ;
- **Rendement annuel supposé** de chaque niveau, avant inflation, de −2 à 10 % : **0 % au départ**. Patrimeter ne
  propose aucun chiffre ; tant que tous valent 0, la page le rappelle (« projection sans rendement ») ;
- **Inflation** et **Taux de retrait** (3 à 5 %, 4 % par défaut) ;
- **Retraite** : pour chaque adulte, l'âge de départ et la pension nette par mois, vos estimations en euros
  d'aujourd'hui (relevé de carrière, simulateur officiel) : Patrimeter ne calcule pas vos droits. Il faut l'année de
  naissance de l'adulte, saisie avec le foyer fiscal ;
- **Événements ponctuels** : un héritage, un achat, des travaux… une année, un montant (négatif pour une dépense) et le
  niveau concerné, à la fin de l'année indiquée. Dix au plus.

**Enregistrer ce scénario** le garde sous un nom ; **Supprimer ce scénario**, dans ses réglages, le retire. Dix
scénarios à long terme au plus.

Les résultats : l'année et l'âge de l'indépendance financière, le patrimoine dans 10, 20 et 30 ans, le graphique empilé
par niveau avec la cible en tirets, les chiffres tous les cinq ans, puis l'épargne qu'il faudrait pour l'atteindre à 55
ans, le cas sans nouvelle épargne et celui d'un point de rendement en moins. **Suivre comme objectif** prépare un
[objectif d'indépendance financière](objectifs.md#lindependance-financiere) avec le même taux de retrait.

Viennent ensuite :

- **Trois jeux d'hypothèses** : le patrimoine selon les hypothèses basses (tirets orange), les vôtres (trait plein
  bleu) et les hautes (tirets et points verts), la cible en pointillés, et un rond là où chacun l'atteint ;
- **Trois niveaux de vie** : la cible et son année pour les besoins seuls (sobre), les besoins et les envies du budget
  (actuel), et 25 % de plus (confortable) ;
- **Repères en chemin**, dans l'ordre des années : quand les revenus du patrimoine couvriraient les besoins seuls ; avec
  une pension, le seuil « plus besoin d'épargner » (la première année à partir de laquelle, sans plus rien épargner, la
  cible serait quand même atteinte au premier départ à la retraite) ; l'indépendance pensions comprises, puis sans
  elles.

### Méthode de calcul

- Point de départ : la valeur nette de chaque niveau ce mois-ci, hors résidence principale ; l'immobilier compte net de
  ses crédits et selon vos parts, comme sur la page Patrimoine.
- Chaque année, chaque niveau croît de son rendement réel, (1 + rendement) ÷ (1 + inflation) − 1, puis reçoit sa part
  de l'épargne de l'année, comptée à partir du milieu de l'année.
- L'épargne va aux niveaux des comptes que les postes d'épargne du budget alimentent ; le reste suit le poids actuel
  des placements financiers (précaution, fonds euros, actions, exotique ; pas l'immobilier), ou va à la précaution
  s'ils sont vides.
- Cible d'indépendance financière : dépenses du mois (besoins et envies) × 12 ÷ taux de retrait ; elle est atteinte la
  première année où le patrimoine projeté l'égale.
- Avec des pensions, la cible d'une année vaut (dépenses − pensions) × 12 ÷ taux de retrait (0 si les pensions
  couvrent tout), plus, pour chaque année jusqu'au dernier départ, ce que les pensions déjà versées cette année-là ne
  couvrent pas encore au-delà de ce reste : 12 × (dépenses − pensions déjà versées − reste). Seules les dépenses
  comptent : une pension plus élevée n'augmente jamais la cible. Une fois tous les départs venus, il ne reste que
  (dépenses − pensions) × 12 ÷ taux.
- Un événement ponctuel s'ajoute au niveau choisi (ou s'en retire) à la fin de son année.
- Tout est en euros d'aujourd'hui, avant impôts et prélèvements sociaux.

Repères indicatifs, à adapter à votre situation : ce n'est pas un conseil en investissement. Les rendements passés ne
préjugent pas des rendements futurs.

## Crédit

L'onglet **Crédit** chiffre un achat à crédit : ce qu'il coûterait, la place que prendrait sa mensualité dans le budget
du mois et son effet sur votre patrimoine. Rien n'est enregistré, sauf si vous gardez l'achat comme scénario.

![Simulation de crédit](../captures/simulation-credit-ordinateur.png)

En haut, trois **exemples à la mesure de vos revenus**, ceux du budget du mois :

- **Maison** : une mensualité de 30 % des revenus, sur 20 ans à 3,5 %, qui garde son prix ;
- **Voiture** : six mois de revenus, sur 5 ans à 6 %, qui perd 15 % de sa valeur chaque année ;
- **Électroménager** : un demi-mois de revenus, sur 2 ans à 8 %, sans valeur comptée.

Les montants sont arrondis (à 5 000 €, 500 € et 100 € près) et les taux ne sont que des exemples. Chaque carte dit si
la mensualité serait **Couverte**, **Tendue** ou **Critique**. Dessous, le formulaire reprend l'exemple choisi :
changez-le, puis **Calculer**, pour votre propre achat.

- **Prix total** et **Apport** (facultatif) : **À emprunter** se calcule pendant la saisie ;
- **Durée, en mois** et **Taux annuel** ;
- **Évolution de sa valeur, par an** (facultatif) : par exemple -15 pour une voiture, 0 si l'objet garde son prix ;
  laissée vide, l'objet ne compte pas dans votre patrimoine.

Pour garder un achat, donnez-lui un **Nom du scénario**, puis **Enregistrer** : il apparaît sous **Vos scénarios**, à
côté des exemples, et dans **Saisie du mois**, onglet **Scénarios**. Ouvert, il se modifie (**Enregistrer**), se copie
(**Enregistrer comme nouveau scénario**) ou se supprime. Dix scénarios de crédit au plus, chiffrés comme vos autres
données.

Les résultats :

- la mensualité est prise d'abord sur le **Disponible** du budget (ce qu'il ne répartit pas encore), puis sur
  l'épargne, puis sur les envies ; les besoins ne changent pas. **Situation couverte** : les envies restent entières ;
  **tendue** : il faudrait les réduire ; **critique** : même sans épargne ni envies, il manquerait de l'argent chaque
  mois ;
- **Mensualité**, **Coût des intérêts** sur toute la durée et **Part de vos revenus** ; au-delà de 35 %, crédits en
  cours compris, les banques prêtent rarement. Un rappel signale aussi un apport plus grand que votre épargne et vos
  placements ;
- **Votre budget du mois, avec ce crédit** : besoins, envies, épargne et disponible, aujourd'hui et avec la mensualité ;
- **Votre patrimoine pendant le crédit** : votre patrimoine net avec l'achat (la valeur de l'objet, moins ce qui reste
  à rembourser) et sans l'achat (en épargnant les mensualités à la place), le reste à rembourser et la valeur de
  l'objet, avant l'achat, à l'achat puis à la fin de chaque année. La zone colorée entre les deux patrimoines est ce
  que l'achat coûte : les intérêts et la valeur perdue. Placez la souris sur le graphique, ou touchez-le, pour lire les
  chiffres d'une année ; **Voir les chiffres année par année** ouvre le tableau.

Calcul : mensualités constantes à taux fixe, arrondies au centime supérieur, la dernière soldant les arrondis ; hors
assurance emprunteur, frais de dossier et de garantie. La valeur de l'objet change chaque année du même pourcentage ;
ni votre autre épargne ni les rendements ne sont comptés.

Repères indicatifs, à adapter à votre situation : ce n'est pas un conseil en investissement. Un crédit vous engage et
doit être remboursé : vérifiez vos capacités de remboursement avant de vous engager.
