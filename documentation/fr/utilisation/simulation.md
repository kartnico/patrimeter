# Simulation

Le menu **Simulation** teste des hypothèses sans rien changer à vos données. Il a trois onglets :

- **Coup dur** : et si un revenu du foyer baissait ? Combien de temps le foyer tiendrait-il, et dans quelles réserves
  puiser ?
- [**Long terme**](#a-long-terme) : que deviendrait votre patrimoine dans 10 à 40 ans, et quand couvrirait-il vos
  dépenses ?
- [**Crédit**](#credit) : que coûterait un achat à crédit, et quelle place prendrait-il dans votre budget ?

> Repères indicatifs, à adapter à votre situation : ce n'est pas un conseil en investissement. Patrimeter ne calcule
> ni vos droits (chômage, arrêt maladie, retraite) ni vos impôts. Avant une vente, un rachat ou un crédit, parlez-en à
> votre banque, à votre notaire ou à un conseiller agréé.

![Simulation](../captures/simulation-ordinateur.png)

## Ce dont la simulation a besoin

- Le [budget du foyer](budget.md) du mois : le revenu de chaque adulte, les besoins, les envies et l'épargne.
- Votre patrimoine du mois. La résidence principale est toujours mise à part.

## Les scénarios

L'onglet **Coup dur** montre une carte par scénario :

- trois **scénarios prêts**, pour l'adulte qui gagne le plus : revenu réduit de 40 % pendant un an ; perte d'emploi
  (60 % du revenu pendant 18 mois, puis rien pendant 6 mois) ; plus aucun revenu ;
- vos **scénarios enregistrés**.

Chaque carte donne le statut (**Couverte**, **Tendue** ou **Critique**), le manque mensuel et une frise des 36 mois à
venir, en rouge là où plus rien ne couvre le manque. Un clic sur une carte affiche ses résultats.

## Créer et régler un scénario

Dans **Saisie du mois**, onglet **Scénarios**, **+ Nouveau scénario** crée un scénario de **Coup dur**, de **Long
terme** ou de **Crédit**. Le nom d'un scénario l'ouvre pour le modifier.

![Saisie des scénarios](../captures/saisie-scenarios-ordinateur.png)
![Nouveau scénario](../captures/saisie-scenario-nouveau-ordinateur.png)

Un coup dur se règle avec des curseurs, et les résultats suivent à mesure :

| Réglage | Rôle |
|---|---|
| **Qui perd des revenus ?** | L'adulte concerné, pour un couple. |
| **Période 1** | Son revenu net par mois pendant la période, et le nombre de mois. |
| **Période 2** (facultative) | Une seconde période, par exemple la fin des indemnités. |
| **Ensuite** | Son revenu une fois les périodes passées : 0 s'il ne revient pas. |
| **Réactions du foyer** | Suspendre l'épargne mensuelle, et réduire les envies. |

Pour le garder, donnez-lui un **Nom du scénario**, puis **Enregistrer ce scénario**.

## Lire les résultats

- **Statut** : **Situation couverte** si l'épargne de précaution suffit, **Situation tendue** s'il faut entamer le
  fonds euros, **Situation critique** s'il faudrait vendre des placements ou un bien.
- **Tenir sans rien vendre** : le nombre de mois que couvrent l'épargne de précaution et le fonds euros.
- **Épargne disponible, mois par mois** : un graphique de vos réserves sur 36 mois.

Chaque mois, le manque est pris dans cet ordre : épargne de précaution, fonds euros, actions, puis placements
exotiques. Ni intérêts, ni inflation, ni impôts : ce sont des ordres de grandeur.

## Plan proposé et pistes

**Plan proposé** décrit, mois par mois, ce que montre la projection : suspendre l'épargne, réduire les envies, puiser
dans les réserves puis, si elles ne suffisent pas, louer ou vendre un bien, la résidence principale en dernier
recours.

**Pistes tirées de votre patrimoine** liste vos réserves, de la plus disponible à la plus engageante, avec le nombre de
mois que chacune couvrirait. Pour un couple, **Dans le couple** rappelle la part de chacun au compte joint et les
points à vérifier avec votre banque.

![Scénario critique sur un téléphone](../captures/simulation-critique-mobile.png)

## À long terme

L'onglet **Long terme** projette votre patrimoine hors résidence principale sur 10 à 40 ans, en euros d'aujourd'hui,
et dit quand il couvrirait vos dépenses : c'est l'**indépendance financière**.

![Simulation à long terme](../captures/simulation-long-terme-ordinateur.png)
![Hypothèses du long terme](../captures/saisie-scenario-long-terme-ordinateur.png)

Vos hypothèses se règlent avec des curseurs :

- **Horizon** et **Épargne mensuelle** (au départ, celle du budget) ;
- **Rendement annuel supposé** de chaque niveau : **0 % au départ**, car Patrimeter ne propose aucun chiffre ;
- **Inflation** et **Taux de retrait** (4 % par défaut) ;
- **Retraite** : l'âge de départ et la pension de chaque adulte, d'après vos propres estimations (il faut son année de
  naissance, saisie avec le foyer) ;
- **Événements ponctuels** : un héritage, un achat, des travaux…

Les résultats donnent l'année et l'âge de l'indépendance financière, votre patrimoine dans 10, 20 et 30 ans, et les
mêmes courbes avec des rendements plus bas ou plus hauts de 1,5 point. **Suivre comme objectif** en fait un
[objectif d'indépendance financière](objectifs.md#lindependance-financiere).

### Méthode de calcul

- Point de départ : la valeur nette de chaque niveau ce mois-ci, hors résidence principale.
- Chaque année, chaque niveau croît de son rendement, inflation déduite, puis reçoit sa part de l'épargne.
- Cible : dépenses mensuelles (besoins et envies) × 12 ÷ taux de retrait. Une fois à la retraite, les pensions
  réduisent d'autant les dépenses à couvrir.
- Tout est en euros d'aujourd'hui, avant impôts et prélèvements sociaux. Les rendements passés ne préjugent pas des
  rendements futurs.

## Crédit

L'onglet **Crédit** chiffre un achat à crédit : son coût, la place de la mensualité dans votre budget et son effet sur
votre patrimoine.

![Simulation de crédit](../captures/simulation-credit-ordinateur.png)

Trois exemples à la mesure de vos revenus servent de point de départ : **Maison**, **Voiture** et **Électroménager**.
Pour votre propre achat, remplissez **Prix total**, **Apport**, **Durée, en mois**, **Taux annuel** et, si l'objet
garde une valeur, **Évolution de sa valeur, par an** (par exemple -15 pour une voiture), puis **Calculer**.

Les résultats :

- **Mensualité**, **Coût des intérêts** et **Part de vos revenus** : au-delà de 35 %, crédits en cours compris, les
  banques prêtent rarement ;
- le statut : **Situation couverte** si le budget absorbe la mensualité, **tendue** s'il faut réduire les envies,
  **critique** s'il manquerait de l'argent chaque mois ;
- **Votre patrimoine pendant le crédit** : votre patrimoine avec et sans l'achat. L'écart, c'est ce que l'achat
  coûte : les intérêts et la valeur perdue.

Le calcul ne compte ni l'assurance emprunteur ni les frais. Pour garder un achat, donnez-lui un **Nom du scénario**,
puis **Enregistrer**.

Un crédit vous engage et doit être remboursé : vérifiez vos capacités de remboursement avant de vous engager.
