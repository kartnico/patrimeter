# AGENTS.md — Patrimeter

Suivi de patrimoine net mensuel affiché en pyramide (modèle « Finary »), auto-hébergé (Debian ou conteneur, réseau
local), licence MIT. Ce fichier garde l'essentiel. Avant de toucher aux tests, à l'administration, à l'API, à la CI
ou aux pages d'installation, lire leur détail :
[docs/developpement.md § 9](docs/developpement.md#9-regles-par-domaine). Repères : [architecture](docs/architecture.md),
[choix techniques](docs/choix-techniques.md), [CI](docs/ci.md), [ROADMAP.md](ROADMAP.md).

## Contraintes non négociables

- **PHP 8.3 à 8.5** : rien de postérieur à 8.3 (ni property hooks, ni visibilité asymétrique, ni opérateur `|>`),
  aucune dépréciation sur 8.5 ; PHPStan et la CI vérifient les trois versions.
- **Logiciels système : paquets Debian uniquement**, par APT depuis les dépôts de la version utilisée ou son dépôt de
  sécurité (`age` compris), et PHP du dépôt d'Ondřej Surý (packages.sury.org) partout : production, CI, image
  `docker/Dockerfile`. Jamais d'image `php:*` officielle ; rien de compilé, même dans une étape de construction
  séparée ; aucun binaire amont téléchargé. Sans paquet corrigé : signaler la vulnérabilité et attendre, sans masquer
  l'alerte.
- **Symfony 7.4 LTS, et aucune nouvelle dépendance sans accord explicite de l'utilisateur** (paquet Composer ou npm,
  bibliothèque JS ou CSS, outil de la CI). D'abord les fonctions natives de Symfony, de PHP et du navigateur ; sinon,
  proposer la dépendance (maintenue, PHP 8.3 à 8.5, licence compatible MIT) et ses alternatives, puis attendre la
  réponse. `composer.json` : `"php": ">=8.3"`, `config.platform.php` = 8.3.27.
- **SQLite** (`var/`) par Doctrine DBAL : requêtes préparées uniquement, SQL confiné à
  `src/Infrastructure/Persistence/`. **Migrations** : un nouveau fichier `migrations/VersionAAAAMMJJhhmmss.php` en SQL
  explicite (`addSql`, avec `down()`) ; jamais l'API Schema ni la comparaison automatique ; jamais modifier une
  migration publiée. Sous SQLite, `DROP TABLE` d'une table parente déclenche les `ON DELETE CASCADE`.
- **Frontend sans framework**, AssetMapper sans importmap ; seule bibliothèque tierce : Chart.js, copiée dans
  `assets/vendor/`, empreinte vérifiée ; aucun CDN. Node et Python ne servent qu'aux outils, jamais en production.
- **CSP stricte** : ni JS ni CSS en ligne (`onclick=`, `<script>` exécutable, `style=`, `<style>`) ; données pour le JS
  en `data-*` ou `<script type="application/json">`. **HTML et CSS valides W3C** (vnu), sémantiques, `<label>` associés.
- **Pas de conseil financier** : Patrimeter est un outil de suivi ; le conseil en investissement est réservé aux
  professionnels agréés (CIF enregistrés à l'ORIAS, sous le contrôle de l'AMF). Tout écran, e-mail, réponse de l'API
  ou du MCP, page de documentation, README ou texte de version qui présente des repères, recommandations, objectifs,
  scores, défis ou suggestions porte le rappel « Repères indicatifs, à adapter à votre situation : ce n'est pas un
  conseil en investissement. » Jamais de produit, d'établissement ni d'allocation personnalisée présentés comme une
  recommandation à suivre.
- **Mobile d'abord. Interface en français (langue source) et en anglais**, montants au format de la langue
  (`1 234,56 €`, `€1,234.56`). Tout texte affiché passe par le traducteur (`|trans`, `t()`, `Http\Sentences`) ; clé =
  texte français ; traductions complètes dans `translations/*.en.yaml`, domaines `messages`, `validators`, `levels` et
  `account_types` (`TranslationCompletenessTest`).
- **Jamais deux langues sur une page**, même quand on change de langue en cours de route. Un nom que Patrimeter écrit
  lui-même dans les données (catégorie suggérée, premier compte, exemple de la démonstration) s'ajoute à `GivenNames`, qui
  lui fait suivre la langue choisie ; les mots de l'utilisateur ne changent jamais. Ponctuation, guillemets, montants et
  pourcentages passent par le traducteur et les filtres (`money`, `percent`), jamais par le gabarit ; le traducteur met
  lui-même les espaces insécables du français. Passage dans une autre langue : attribut `lang` ; identifiant :
  `translate="no"`. Les robots `PageLanguageTest` et `PageSnapshotTest` relisent chaque page dans les deux langues : on
  corrige la page, jamais le robot.
- **Secrets** uniquement dans l'environnement (`.env.local`), jamais dans le dépôt ni dans les journaux. **Jamais de
  secret dans git** : ni dans un fichier suivi (même supprimé ensuite, il reste dans l'historique), ni dans un message
  de commit, d'étiquette ou de merge request, ni dans une URL que git garde (`git clone`, `git remote add` et
  `git pull` écrivent le jeton en clair dans `.git/config` ou les reflogs). Avec un jeton : `git fetch <url>` puis
  `git merge --ff-only`, ou `git push <url>`, qui ne le gardent pas. Un secret passé par git se révoque aussitôt.

## Conventions

- `declare(strict_types=1);`, typage complet, PSR-4 (`Patrimeter\` → `src/`, `Patrimeter\Tests\` → `tests/`),
  PER-CS 3.0. `#[\Override]` sur toute méthode redéfinie, `#[\SensitiveParameter]` sur tout paramètre secret ;
  services configurés par attributs (`#[Autowire]`, `#[AsAlias]`…), en YAML pour les classes tierces seulement.
- **Argent** : entiers en centimes, convertis seulement en entrée (`Money::parse`) et en sortie (filtre `money`),
  jamais de `float`. **Dates** : `Month` (`AAAA-MM`), `AAAA-MM-JJ` ; aujourd'hui vient du service `Calendar`, jamais
  de `date()` ni de `new DateTime()`. Compte `asset` ou `liability` (montant positif = capital restant dû) ; niveaux
  `residence`, `precaution`, `fonds_euros`, `actions`, `immobilier`, `exotique`.
- Contrôleurs minces, logique dans `Domain/` (pur) ou des services, gabarits sans logique métier (données préparées
  en PHP, ex. `Twig\MonthPicker`). Twig : un `set` dans une boucle écrase la variable de même nom de la page (noms
  propres dans `base.html.twig`).
- **Cloisonnement** : le propriétaire vient de `CurrentUser::id()`, jamais de la requête, et se passe à chaque méthode
  des dépôts ; chaque requête SQL de ces dépôts cite `user_id`. Compte lu :
  `denyAccessUnlessGranted(OwnedResourceVoter::OWNER)`.
- **Nouvelle route** : la classer dans `tests/Support/RouteCatalog.php`, sinon les robots d'accès et de cloisonnement
  échouent ; l'ajouter à `DemoGuard::ALLOWED_ROUTES` si la démonstration s'en sert (jamais une action de sécurité, d'API,
  d'import, d'e-mail ni d'administration), ou à `SHOWN_ROUTES` si elle ne fait que montrer la page : mêmes menus et
  mêmes pages que pour un utilisateur.
- **Données patrimoniales** chiffrées dans les dépôts (`Aead`, clé de `Vault`, contexte lié à la ligne et au
  propriétaire) : rien en clair en base. Secrets d'authentification (TOTP, codes de secours) par `AuthSecrets`,
  jamais en clair en base ni en session ; liens des e-mails par `PublicUrl` (`DEFAULT_URI`).
- Formulaires : champ `_csrf` = `csrf_token('patrimeter')`, vérifié de façon centralisée (`CsrfProtectionSubscriber`) ;
  redirection 303 après un POST ; vers une adresse fournie par l'utilisateur, toujours `InternalPath::sanitize()`.
  Flash hors contrôleur : `Http\Flash::add()`.
- **Couleurs** : variables CSS uniquement ; le jeu sombre est écrit deux fois dans `app.css` (thème du système et
  `data-theme="dark"`) : modifier les deux. Contrastes WCAG AA et niveaux distincts pour les daltoniens
  (`ColorAccessibilityTest`) ; jamais d'information par la seule couleur.
- **Administration** (compte distinct, routes `ADMIN`, `AdminJournal`, réglages `InstanceSettings`) :
  [§ 9.2](docs/developpement.md#92-administration). **API et MCP** (`PortfolioService` ; toute route ou tout champ
  décrit dans `docs/openapi.yaml`) : [§ 9.3](docs/developpement.md#93-api-et-mcp).
- Écran ajouté ou modifié : documentation d'utilisation en français et en anglais, captures si besoin
  (`tests/e2e/captures/captures.spec.mjs`), rendu vérifié à 390 px de large et en thème sombre.
- Renvoi à une section : un lien avec l'ancre de Zensical (sans accents ni ponctuation :
  `installation.md#121-depuis-git`), sauf dans un bloc de code.
- Un bogue corrigé l'est avec un test qui le reproduit. Les résultats de référence v1 (`tests/Fixtures/regression/`)
  ne se modifient jamais pour faire passer un test.

## Langues du projet

- **En anglais, quelle que soit la langue de la demande** : commits (Conventional Commits : `feat:`, `fix:`, `test:`,
  `docs:`, `ci:`, `build:`, `refactor:`, `chore:`), noms de branches, issues, merge requests et leurs commentaires,
  `ROADMAP.md`, code et identifiants (variables shell des procédures documentées comprises), commentaires de tous les
  fichiers (un commentaire français touché se traduit au passage).
- **En français seulement** : la documentation technique du développement (liste `french_only` de
  `documentation/prepare.sh` ; une page anglaise qui y renvoie le signale, « in French »).
- **En français et en anglais**, le français faisant référence et l'anglais le traduisant à l'identique (mêmes
  sections, blocs de code et captures) : interface, `README`, `CHANGELOG`, `SECURITY`, `docs/X.md` → `docs/X.en.md`,
  `docs/openapi.yaml` → `docs/openapi.en.yaml`, `documentation/fr/` → `documentation/en/` (mêmes chemins). Une page
  anglaise renvoie aux pages anglaises et cite les libellés de `translations/messages.en.yaml`
  (`DocumentationTranslationTest`).

## Travailler

- Une branche et une merge request par sujet, branche supprimée à la fusion ; `main` est protégée. **Chaque version** :
  les deux langues contrôlées, démonstration comprise ; CHANGELOG daté en français et en anglais ; étiquette annotée
  `vX.Y.Z` sur `main` (seules étiquettes admises) ; Release GitLab
  ([publier une version](docs/developpement.md#5-publier-une-version)).
- **CHANGELOG et Releases présentés comme ceux de [Carbure](https://github.com/carbure-org/Carbure/releases)** : titre
  « Patrimeter vX.Y.Z », rubriques à icône toujours dans le même ordre, puis une ligne courte par changement,
  `type(domaine): phrase`, sans point final. Ni introduction ni détail : ils sont dans la documentation
  (`ChangelogFormatTest`).
- **Pipeline complet** (`FULL_PIPELINE=1`) sur la branche avant de fusionner un changement de déploiement, de nginx, de
  sécurité, de l'image ou des parcours de bout en bout ; un seul pipeline à la fois sur les runners. Nouveau job, image
  CI, Renovate : [§ 9.4](docs/developpement.md#94-ci).
- nginx, php-fpm, paquets et `.env.local` ne changent que par les pages d'installation, de sauvegarde et de mise à
  jour, dont la CI exécute les commandes : [§ 9.5](docs/developpement.md#95-commandes-de-la-documentation).
- Avant de commiter : `make ci` vert (PHPUnit sans dépréciation, PHPStan max, Psalm, style, W3C) ; `make js` si du
  JavaScript, du CSS ou du Markdown change ; `make docs` si la documentation d'utilisation change. `make` seul liste
  les commandes ; `php bin/console app:user:create <e-mail>` crée un compte (mot de passe lu sur l'entrée standard
  hors terminal).
- Tests : horloge figée au 15/11/2026 12:00, transaction annulée après chaque test ; `logIn()` fait la connexion
  complète d'un utilisateur de `Support\TestUsers` ; un code TOTP ne sert qu'une fois (avancer l'horloge de 30 s
  avant une seconde connexion). E-mails et cache : [§ 9.1](docs/developpement.md#91-tests).

## Git

- Une branche `claude/<sujet>` par tâche, jamais de push sur `main`.
- Ouvrir la MR : `glab mr create --fill --yes`
- Relire le diff complet : `glab mr diff`
- Avant de fusionner un changement qui se voit dans l'application, le pousser sur
  la branche `preview/recette`, dès qu'il est testable :
  `git push -o ci.skip origin <branche>:preview/recette`. Me dire quoi regarder et
  attendre mon retour : je corrige le tir avant la fusion, pas après. Cette
  branche ne sert qu'à cela, ne se supprime jamais et avance toujours sans se
  réécrire (`git pull` suffit) : après un rebase, y ajouter un commit de fusion
  qui reprend tout l'état de la version.
- Fusionner une fois le pipeline vert :
  `glab mr merge --auto-merge --squash --remove-source-branch --yes`
- Demander mon accord avant de fusionner si la MR touche à `.gitlab-ci.yml`,
  aux secrets, aux migrations de base ou supprime des données.

## Règles métier clés

- Valeur d'un compte pour un mois M = relevé de M s'il existe, sinon dernier relevé antérieur
  (« reporté »), sinon aucune valeur.
- Un compte compte pour le mois M si `mois(ouverture) <= M` et (`clôture` vide ou `mois(clôture) > M`).
- Net d'un niveau = somme des actifs − somme des passifs rattachés à ce niveau.
- Part d'un bien pour le mois M = dernière part dont le mois d'effet est ≤ M, sinon 100 %, en
  millionièmes (`OwnershipShares`, arrondi au centime le plus proche). Valeur retenue d'un actif =
  relevé × part ; crédit lié `prorata` = relevé × part du bien ; crédit lié `own` ou non lié = relevé.
