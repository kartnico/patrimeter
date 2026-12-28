# Export et import de vos données

La page **Vos données**, dans Mon compte, sert à garder une copie de vos données ou à les déménager sur une autre
instance de Patrimeter.

![Vos données](../captures/donnees-ordinateur.png)

## Exporter

**Télécharger mes données**, après avoir confirmé votre identité, donne un fichier JSON avec toutes vos données :
comptes, soldes, biens, budget, objectifs, indicateurs et scénarios.

**Le fichier n'est pas chiffré** : gardez-le en lieu sûr et supprimez-le après usage.

Votre compte (adresse, mot de passe, second facteur, passkeys, jetons d'API) n'est pas exporté : il se recrée sur
l'autre instance.

## Compte famille

Le même fichier sert au [compte famille](famille.md), qui l'importe chaque mois dans **Membres de la famille**.

## Créer des comptes depuis un fichier CSV

Pour créer d'un coup vos comptes, crédits et biens depuis un tableur : **Télécharger le modèle (CSV)**, remplissez-le
(une ligne par compte), puis **Créer les comptes**. Voir l'[import CSV](import-csv.md).

## Importer

Sur l'autre instance, créez votre compte, puis **Vos données**, **Importer** avec le fichier :

- le compte doit être **encore vide** ;
- c'est **tout ou rien** : au moindre problème, rien n'est importé, et la page dit pourquoi ;
- le fichier fait 2 Mo au plus.

Le format du fichier est décrit dans [Export et import](../exploitation/export.md).

## Réinitialiser le patrimoine

Pour repartir de zéro : **Mon compte > Profil**, **Réinitialiser mes données patrimoniales**. Vos comptes, soldes,
biens, budgets, objectifs, indicateurs, défis, scénarios, rappel de saisie, lien Carbure et membres de la famille sont
effacés définitivement ; votre compte et vos moyens de connexion sont conservés. Exportez d'abord ce que vous voulez
garder.
