# Carbure : le réel face au prévu

[Carbure](https://github.com/carbure-org/Carbure) est une application libre et auto-hébergée de suivi des dépenses : elle
récupère vos opérations bancaires et les range par catégories. Reliée à **votre** instance Carbure, Patrimeter compare
chaque mois vos **dépenses réelles** au [budget](budget.md) **prévu**.

## Relier votre instance

1. Dans Carbure, l'administrateur active le **serveur MCP** (il est désactivé par défaut).
2. Dans Carbure, créez un **jeton d'API** : Réglages, Jetons d'API, Créer. Préférez une durée limitée (90 jours, un
   an). Le jeton commence par `cbt_` et ne s'affiche qu'une fois.
3. Dans Patrimeter, [Mon compte](securite.md), onglet **Carbure** : saisissez l'adresse de votre instance (par exemple
   `https://carbure.maison.lan`) et le jeton, puis **Relier Carbure**.

Tant qu'aucune instance n'est reliée, la page **Budget** propose aussi de le faire. Le jeton est chiffré avec votre clé
et n'est jamais réaffiché.

![Lien avec Carbure](../captures/budget-carbure-ordinateur.png)

## Rapprocher les catégories

Chaque catégorie de dépenses de Carbure compte pour **une catégorie du budget**, ou est **ignorée**. Les catégories de
même nom sont rapprochées d'office ; les autres se choisissent dans **Correspondance des catégories**.

## Le prévu et le réel

La page du budget ajoute la section **Prévu et réel** : pour chaque catégorie, le montant prévu, la dépense réelle du
mois et l'écart. Si Carbure ne répond pas, le budget le signale et s'affiche quand même.

## Sécurité

- Patrimeter ne fait que lire votre instance Carbure, et ne renvoie jamais ce qu'il y lit.
- L'administrateur peut restreindre les instances autorisées avec `CARBURE_ALLOWED_HOSTS`
  ([réglages](../exploitation/reglages.md#3-principaux-reglages)). Si Carbure tourne sur la même machine que
  Patrimeter, il doit y nommer son hôte.
- **Supprimer le lien** efface l'adresse, le jeton et la correspondance. Révoquez aussi le jeton dans Carbure.
