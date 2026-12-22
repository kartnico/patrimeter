# Saisie du mois

Le menu **Saisie du mois** (**Saisie** sur téléphone) sert à enregistrer, une fois par mois, le solde de vos comptes.
Il a quatre onglets : **Patrimoine** (décrit ici), **Budget** ([budget du foyer](budget.md#saisir-les-montants-du-mois)),
**Objectifs** ([objectifs d'épargne](objectifs.md)) et **Scénarios**
([simulation](simulation.md#creer-et-regler-un-scenario)). Tant que le mois en cours n'est pas saisi, le menu passe
en rouge pour vous le rappeler.

1. Saisissez le solde de chaque compte qui a changé (par exemple `12 345,67`).
2. Laissez vide un compte qui n'a pas bougé : il garde son dernier solde.
3. Cliquez sur **Valider la saisie**.

![Saisie du mois](../captures/saisie-ordinateur.png)

## Lire l'écran

Un tableau par niveau de la pyramide. Chaque ligne montre le compte, son statut, son solde du mois précédent et le
champ du mois :

- **saisi** : un solde est déjà enregistré pour ce mois ;
- **reporté** : pas encore de solde ce mois-ci ; le champ reprend le dernier solde connu ;
- **à affiner** : montant approximatif donné à la création du compte ; corrigez-le si besoin ;
- **dû** : un crédit ; son montant est le capital restant dû, déduit du niveau.

Le total de chaque niveau et le patrimoine net du mois se recalculent pendant la saisie. Sous un champ, le bouton
**= oct. 2026** reprend le solde du mois précédent. Un niveau entièrement saisi se replie : touchez son nom pour le
rouvrir.

## Saisir vite au clavier

| Touche | Effet |
|---|---|
| **Entrée** | confirme le montant (le compte passe « saisi ») et passe au champ suivant, sans envoyer le formulaire |
| **Maj + Entrée** | revient au champ précédent |
| **Échap** | rétablit le montant proposé |
| **=** | reprend le solde du mois précédent (le compte passe « saisi ») et passe au champ suivant |

L'aide **?**, à droite de la légende, rappelle ces raccourcis.

![Aide de la saisie, sur téléphone en thème sombre](../captures/saisie-aide-sombre.png)

## Ce qui est enregistré

- **Valider la saisie** enregistre tous les soldes affichés comme soldes du mois.
- Un compte laissé vide n'est pas enregistré : son dernier solde est **reporté** sur les mois suivants.
- Pour un **crédit**, saisissez le capital restant dû, avec ou sans « − ».
- Pour un **bien immobilier**, saisissez la valeur du bien entier : Patrimeter applique votre part.
- Pour **un autre mois** (rattraper un oubli, corriger le passé, saisir le mois prochain à l'avance), choisissez-le
  en haut de la page.
- Si la saisie change le statut d'un [objectif d'épargne](objectifs.md), un message le signale.

## Copier les soldes d'un autre mois

Pour remplir vite un mois passé, **Copier les soldes d'un autre mois** remplit le formulaire avec les soldes du mois
choisi. Corrigez ce qui a changé, puis **Valider la saisie** : rien n'est enregistré avant.

Vous voulez remonter avant votre premier mois ? Allez sur ce mois : la page propose de copier les soldes du mois en
cours. Les comptes ouverts plus tard sont repris eux aussi ; à la validation, leur date d'ouverture recule au mois
saisi.
