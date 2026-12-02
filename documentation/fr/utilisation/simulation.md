# Simulation

Menu **Scénarios** de la barre principale, entre Objectifs et Défis : et si un revenu du foyer baissait ? À partir de
votre budget et de votre patrimoine du mois, Patrimeter projette les 36 mois suivants : combien de temps le foyer
tiendrait, dans quel ordre puiser dans vos réserves, et ce que vous pourriez décider. Rien n'est modifié dans vos
données.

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
au plus bas, le manque mensuel, une bande des 36 mois et le mois où les réserves s'épuisent. Sur la bande, chaque mois
prend la teinte de la réserve entamée, d'un même bleu, de plus en plus foncé (plus clair en thème sombre) de l'épargne
de précaution aux placements : on les distingue à leur intensité, quelle que soit la vision des couleurs. Un mois que
rien ne couvre est rouge, un mois sans rien à puiser reste gris. Un clic sur une carte affiche ses résultats, sur toute
la largeur, sous les cartes. **Gérer les scénarios** mène à la saisie de vos scénarios.

## Créer et régler un scénario

Vos scénarios se créent et se modifient dans **Saisie du mois**, onglet **Scénarios**, comme les
[objectifs](objectifs.md) : la liste de vos scénarios, avec le statut de chacun ; le nom d'un scénario ouvre ses
réglages. **+ Nouveau scénario** en crée un à partir du premier scénario prêt ; **Partir d'un scénario prêt à
l'emploi** propose les trois comme point de départ.

![Saisie des scénarios](../captures/saisie-scenarios-ordinateur.png)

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
  exotiques, empilés, dans les trois intensités de bleu de la bande des cartes ; un repère rouge sous l'axe marque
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
