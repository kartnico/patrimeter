# Développer et livrer à la main

Ce que fait un développeur, de la branche à la version publiée, sans outil d'assistance : le flux git, les
pipelines GitLab et leurs variables, la publication d'une version (étiquette, Release, image) et les mises à jour
des dépendances proposées chaque jour par Renovate. La CI elle-même est décrite dans [ci.md](ci.md) ; les règles du
code dans [AGENTS.md](https://gitlab.example.org/kartzone/patrimeter/-/blob/main/AGENTS.md), et leur détail par
domaine au [§ 9](#9-regles-par-domaine).

## 1. Principes

- **`main`** est la seule branche durable, protégée : on n'y pousse jamais directement, tout passe par une
  **merge request** (MR).
- **Une branche par sujet**, partie de `main` à jour, nommée comme son commit principal (`feat/…`, `fix/…`,
  `docs/…`, `chore/…`, `ci/…`, `build/…`, `refactor/…`), **supprimée à la fusion**.
- **Commits** au format [Conventional Commits](https://www.conventionalcommits.org/fr/v1.0.0/), **en anglais**
  (titre et corps), comme les MR, les issues, `ROADMAP.md` et les commentaires du code.
- **Un bogue corrigé** l'est avec un test qui le reproduit (le test échoue sans le correctif).
- **Un seul pipeline à la fois sur les runners** : sous la charge d'un autre, les mesures de charge (k6) échouent, et
  les jobs `deployment` et `playwright`, sensibles à la lenteur du disque, ralentissent.
- **Jamais de secret dans le dépôt** : jetons et clés dans les variables masquées de GitLab ou dans
  `.env.local`. Gitleaks et la détection de secrets de GitLab le vérifient à chaque pipeline.

## 2. Avant chaque commit

```sh
make ci          # syntaxe, style, PHPStan max, Psalm, PHPUnit, W3C, audit des dépendances
make js          # ESLint, Prettier, Stylelint, Vitest (après npm ci)
make docs        # si la documentation change : construction stricte des deux sites
```

`make hooks`, une fois par clone, active les hooks de `.githooks` : syntaxe et style des fichiers PHP et Markdown
indexés avant chaque commit, message au format Conventional Commits.

Écran modifié : documentation d'utilisation dans `documentation/fr/` **et** `documentation/en/`, captures si besoin
(`tests/e2e/captures/captures.spec.mjs`), rendu vérifié à 390 px de large et en thème sombre. Texte de l'interface :
clé française, traduction dans `translations/messages.en.yaml`. Nouvelle route : la classer dans
`tests/Support/RouteCatalog.php`. Nouvelle table : une migration en SQL explicite, avec `down()`.

Pour relire un écran avec Claude Code : `/checklist-design audit`, suivi de la page ou d'une capture. Ce skill de
[Checklist Design](https://www.checklist.design) (version 3.2.6, licence MIT) compare l'écran à l'une de ses listes :
connexion, tableau de bord, formulaire, page d'erreur… Il ne contient que du texte, dans
`.claude/skills/checklist-design/`, et ne part ni dans l'archive ni dans l'image. Pour le mettre à jour, recopier le
dossier `skills/checklist-design` de [son dépôt](https://github.com/Checklist-Design/skills), après l'avoir relu.

## 3. Une branche, une merge request

```sh
git switch main && git pull --ff-only
git switch -c feat/mon-sujet
# … modifications, make ci …
git add -A && git commit -m "feat: what the change does"
git push -u origin feat/mon-sujet
```

Ouvrir la MR : lien affiché par `git push`, ou *Code > Merge requests > New merge request*, vers `main`, avec
« Delete source branch » coché (réglage par défaut du projet). Le **pipeline de MR** lance les contrôles rapides :
lint, analyse statique, tests, couverture, W3C, Gitleaks, documentation.

**Pipeline complet sur la branche**, avant de fusionner un changement de déploiement, de nginx, de sécurité, de
l'image de conteneur ou des parcours de bout en bout : *Build > Pipelines > Run pipeline*, choisir la branche,
ajouter la variable `FULL_PIPELINE` = `1`. Annuler auparavant le pipeline de MR s'il tourne encore (un seul
pipeline à la fois).

**Fusionner** : bouton *Merge* de la MR une fois le pipeline vert. La fusion lance le **pipeline complet de
`main`** (parcours Playwright, déploiement réel, sécurité, charge, archive, image) : attendre qu'il soit vert
avant de fusionner autre chose ou de publier.

```sh
git switch main && git pull --ff-only
git fetch --prune && git branch -d feat/mon-sujet
```

## 4. Variables des pipelines

| Variable | Où | Effet |
|---|---|---|
| `FULL_PIPELINE=1` | *Run pipeline*, sur une branche | pipeline complet (comme `main`) |
| `SECURITY_SCAN=1` | planification quotidienne | analyses de sécurité seules, image de la dernière version reconstruite et republiée |
| `RENOVATE=1` | planification quotidienne, ou *Run pipeline* sur `main` | Renovate seul : merge requests de mise à jour des dépendances ([ci.md](ci.md#renovate)) |
| `REGISTRY_PUSH=1` | *Run pipeline* complet | publie aussi l'image sous le commit (`patrimeter:<sha court>`) |
| `PRODUCTION_SCAN=1` | *Run pipeline*, sur `main` | scan Nuclei de l'instance déployée (`nuclei-production`), hors planification |
| `PRODUCTION_URL` | `.gitlab-ci.yml` (ou *Settings > CI/CD > Variables*) | adresse de l'instance déployée que scanne `nuclei-production` ; vide : aucun scan |
| `DEPENDENCY_BOT_TOKEN` | *Settings > CI/CD > Variables*, masquée et protégée | jeton de Renovate ([ci.md](ci.md#renovate)) |
| `SCORECARD_TOKEN` | *Settings > CI/CD > Variables*, masquée et protégée | jeton en lecture seule d'OpenSSF Scorecard ([ci.md](ci.md#openssf-scorecard)) ; sans lui, badge « non mesuré » |

Les autres variables (images épinglées, versions recommandées de Debian et de PHP, seuils de couverture) sont dans
l'en-tête de `.gitlab-ci.yml` et se changent par une MR.

Un pipeline se lance aussi par l'API, avec un jeton personnel de portée `api` (à créer dans *User settings >
Access tokens*, avec une expiration courte, puis à révoquer) :

```sh
curl --request POST --header "PRIVATE-TOKEN: <jeton>" \
    --form "ref=feat/mon-sujet" --form "variables[][key]=FULL_PIPELINE" --form "variables[][value]=1" \
    "https://gitlab.example.org/api/v4/projects/56/pipeline"
```

## 5. Publier une version

1. **Branche `chore/version-X.Y.Z`** : dans `CHANGELOG.md` et `CHANGELOG.en.md`, la section de la version,
   `## [X.Y.Z]` (sans date tant qu'elle se prépare), prend la date du jour de publication et son lien de comparaison
   en bas de page. Elle se présente comme les Releases de
   [Carbure](https://github.com/carbure-org/Carbure/releases) : les rubriques utiles, dans cet ordre, puis une ligne
   courte par changement, `type(domaine): phrase`, avec le type du commit et sans point final (`ChangelogFormatTest`).

   | Rubrique | En anglais | Contenu |
   |---|---|---|
   | ⚠️ Installation | ⚠️ Installation | ce que la mise à jour demande de faire (nginx, variable, paquet) |
   | 🔒 Sécurité | 🔒 Security | failles corrigées et protections ajoutées |
   | ✨ Nouveautés | ✨ Features | ce qui apparaît ou change pour l'utilisateur ou l'administrateur |
   | 🐛 Corrections | 🐛 Fixes | ce qui ne marchait pas |
   | 📚 Documentation | 📚 Documentation | pages ajoutées ou refaites |
   | 📦 Dépendances | 📦 Dependencies | bibliothèques et images mises à jour |
   | Autres changements | Other changes | le reste : CI, outils, code |

   `VERSION` passe à `X.Y.Z` (`VersionTest` vérifie la concordance). Retirer de `ROADMAP.md` ce qui est livré. La
   documentation d'installation et de mise à jour ne cite aucun numéro de version : rien à y changer.
2. **Contrôle des deux langues**, à chaque version. Les tests de langue ([§ 9.1](#91-tests)) sont verts ; puis, à l'œil,
   ouvrir la démonstration en anglais, la passer en français, et l'inverse : patrimoine, budget, objectifs, défis,
   simulation, et chaque écran que la version change. Un texte de l'autre langue bloque la publication.
3. **MR, fusion, pipeline complet de `main` vert.** Un échec se corrige par une nouvelle MR ; k6 seul en échec de
   peu (seuils dépassés sans erreur) : relancer le job une fois, le runner est souvent chargé.
4. **Étiquette annotée** sur le commit de fusion de `main` :

   ```sh
   git switch main && git pull --ff-only
   git tag -a vX.Y.Z -m "Patrimeter X.Y.Z"
   git push origin vX.Y.Z
   ```

5. **Pipeline de l'étiquette** (réduit par les règles de la CI, lancé par le push : rien à annuler à la main) : il
   construit l'archive (job `release`) et l'image ;
   `container-publish` la publie sous `vX.Y.Z-AAAAMMJJ-p<ID>`, `vX.Y.Z` et `latest` une fois le smoke test et la
   barrière de sécurité passés ([étiquettes de l'image](ci.md#etiquettes-de-limage)) ; `github-publish` publie le code,
   le site et la Release GitHub, avec ses fichiers. Un job en échec pour une cause passagère (réseau) se relance
   (*Retry*) : la publication reprend là où elle s'était arrêtée.
6. **Release GitLab** : *Deploy > Releases > New release*, étiquette `vX.Y.Z`, titre `Patrimeter vX.Y.Z`, les mêmes notes
   que sur GitHub (`python3 ci/github-release.py --notes vX.Y.Z`), et quatre fichiers en liens directs :
   l'archive `patrimeter-vX.Y.Z.tar.gz` et son empreinte `.sha256` (fichiers du job `release`), que cite l'installation
   sur Linux, puis `compose.yaml` et `patrimeter.env.example` (fichiers de `docker/` à l'étiquette).
7. **Garder l'archive** : ouvrir le job `release` du pipeline de l'étiquette, bouton *Keep* (sinon elle expire au
   bout de 90 jours).

Les mêmes étapes 6 et 7 par l'API :

```sh
curl --request POST --header "PRIVATE-TOKEN: <jeton>" --header "Content-Type: application/json" \
    --data '{"tag_name": "vX.Y.Z", "name": "Patrimeter vX.Y.Z", "description": "<notes en Markdown>",
             "assets": {"links": [
               {"name": "patrimeter-vX.Y.Z.tar.gz", "link_type": "package",
                "url": "https://gitlab.example.org/kartzone/patrimeter/-/jobs/artifacts/vX.Y.Z/raw/release/patrimeter-vX.Y.Z.tar.gz?job=release"},
               {"name": "patrimeter-vX.Y.Z.tar.gz.sha256", "link_type": "other",
                "url": "https://gitlab.example.org/kartzone/patrimeter/-/jobs/artifacts/vX.Y.Z/raw/release/patrimeter-vX.Y.Z.tar.gz.sha256?job=release"},
               {"name": "compose.yaml", "link_type": "other",
                "url": "https://gitlab.example.org/kartzone/patrimeter/-/raw/vX.Y.Z/docker/compose.yaml"},
               {"name": "patrimeter.env.example", "link_type": "other",
                "url": "https://gitlab.example.org/kartzone/patrimeter/-/raw/vX.Y.Z/docker/patrimeter.env.example"}]}}' \
    "https://gitlab.example.org/api/v4/projects/56/releases"
curl --request POST --header "PRIVATE-TOKEN: <jeton>" \
    "https://gitlab.example.org/api/v4/projects/56/jobs/<identifiant du job release>/artifacts/keep"
```

Une étiquette publiée ne se déplace ni ne se supprime : une erreur se corrige par une nouvelle version.

## 6. Chaque jour

La planification *Build > Pipeline schedules* (6 h chaque jour, `SECURITY_SCAN=1`) fait quatre choses
([ci.md](ci.md#controle-quotidien)) :

- **Analyses de sécurité** : un échec arrive par e-mail ; une alerte High ou Critical se corrige, ou s'exclut avec
  une justification datée dans `security/exclusions.json`.
- **Image republiée** : la dernière version est reconstruite avec les paquets du jour, publiée sous une nouvelle
  étiquette datée, puis `vX.Y.Z` et `latest` y pointent. Rien à faire si le pipeline est vert ; sinon l'image
  précédente reste publiée.
- **OpenSSF Scorecard** : la note du projet, comme dans chaque pipeline de `main` ; un recul de la note se lit dans
  `scorecard/scorecard.txt` (artefact du job `scorecard`).
- **MR de Renovate** (`renovate/…`, chaque jour si une version est disponible) : la relire (paquets, notes de
  version liées dans la MR), lancer un pipeline complet sur sa branche (`FULL_PIPELINE=1`) si elle touche la CI,
  l'image ou les outils, corriger sur la branche si une vérification échoue, puis fusionner. Une version majeure
  attend votre approbation sur le tableau de bord des dépendances. Elle part dans la version suivante.

Pour GitHub, l'image publique et les versions correctives automatiques de `stable`, voir la
[configuration de publication](ci.md#activer-les-publications-publiques).

## 7. Jetons

| Jeton | Portées | Usage | Durée |
|---|---|---|---|
| Personnel du développeur | `api`, `write_repository` | API ci-dessus, push en HTTPS | courte ; à révoquer après usage |
| Projet « Renovate » | `api`, `write_repository`, rôle Maintainer | `DEPENDENCY_BOT_TOKEN` | un an au plus |
| Projet « OpenSSF Scorecard » | `read_api`, `read_repository`, rôle Maintainer (lecture seule par ses portées) | `SCORECARD_TOKEN` | un an au plus |
| Projet ou personnel, lecture | `read_api`, rôle Reporter | vérification de la dernière version (`UPDATE_CHECK_TOKEN`, [supervision.md](supervision.md)) | à renouveler |
| Registre | `read_registry` | `docker login registry.example.org` | selon l'usage |

Un jeton ne s'écrit jamais dans un fichier du dépôt, ni dans une commande enregistrée dans l'historique du shell
sur une machine partagée (`HISTCONTROL=ignorespace` et une espace en tête de commande). Un jeton exposé se révoque
tout de suite (*Access tokens > Revoke*).

## 8. En cas de blocage

| Situation | Que faire |
|---|---|
| k6 en échec, seuils de peu dépassés | relancer le job (runner chargé) |
| `security-gate` en échec « rapport manquant » sur une étiquette | relancer une fois les analyses terminées |
| Job bloqué en « canceling » | `curl --request POST --header "PRIVATE-TOKEN: <jeton>" ".../api/v4/projects/56/jobs/<id>/cancel?force=true"` |
| Disque d'un runner presque plein (le job s'arrête avant de récupérer le code, son journal nomme le runner) | nettoyer ce runner, puis relancer le job |
| Pipeline de MR inutile pendant un pipeline complet | l'annuler (*Cancel*) : un seul pipeline à la fois |

## 9. Règles par domaine

Le détail des règles que [AGENTS.md](https://gitlab.example.org/kartzone/patrimeter/-/blob/main/AGENTS.md) résume :
à lire avant de toucher à l'un de ces domaines.

### 9.1 Tests

- La base SQLite de test est recréée par les migrations à chaque exécution ; chaque test tourne dans une transaction
  annulée à la fin ; l'horloge est figée au 15/11/2026 12:00 (`config/services.yaml`, `when@test`). Suites et rôle de
  chacune : [architecture](architecture.md#tests).
- Utilisateurs de test : `Support\TestUsers` (TOTP au secret connu) ; `logIn()` fait la connexion complète, mot de
  passe puis code. Un même code TOTP ne sert qu'une fois : avancer l'horloge de 30 s avant une seconde connexion du
  même utilisateur.
- E-mails : assertions Mailer de Symfony, qui ne voient que la dernière requête.
- Robots de sécurité, qui lisent la catégorie de chaque route dans `tests/Support/RouteCatalog.php` :
  `AccessControlTest` (accès selon la catégorie), `IsolationTest` (un intrus essaie chaque route de `OWNED_DATA` sur
  les données d'un autre), `ApiIsolationTest` (même chose avec le jeton d'un intrus) et `AdminAccessTest` (routes
  `ADMIN`). Une route non classée les fait échouer.
- Langues : `PageLanguageTest` parcourt toute la démonstration, ouverte dans une langue puis affichée dans l'autre ;
  `PageSnapshotTest` relit chaque page en français puis en anglais ; `DocumentationTranslationTest`, la documentation.
  Ils cherchent (`Support\PageLanguage`) tout texte de l'autre langue, sa ponctuation et ses montants. Un nom saisi par
  un test s'ajoute aux noms de ce test, un nom propre français à `PageLanguage::PROPER_NOUNS`.
- Le navigateur des tests (`Support\ReadingBrowser`) lit les espaces insécables devant une ponctuation comme des espaces
  ordinaires : un test compare la phrase telle qu'on la lit. Les montants gardent les leurs.
- Captures de la documentation d'utilisation : `tests/e2e/captures/captures.spec.mjs`, prises dans chaque langue sur
  les données de `tests/e2e/seed.php` (comptes aux noms anglais pour l'anglais), refaites à chaque pipeline de `main`.
- Après un changement de gabarit, vider `var/cache/test` avant de relancer les tests hors mode debug. Le cache de
  Symfony dépend aussi de la version de PHP (objets paresseux natifs à partir de 8.4) : le vider en changeant de
  version, sinon des dépréciations parasites apparaissent.

### 9.2 Administration

Le compte d'administration est distinct des utilisateurs et n'a pas de patrimoine
([administration.md](administration.md)).

- Code dans `src/Security/Admin/` ; pare-feu `admin` sur `^/admin`, `ROLE_ADMIN` seul ; connexion en deux étapes,
  identifiant et mot de passe puis code TOTP (`AdminLoginAuthenticator`). Le compte se crée par l'assistant
  `/installation`, avec le code que donne `app:admin:setup-code`.
- Route d'administration : catégorie `ADMIN` de `RouteCatalog` (robot `AdminAccessTest`), jamais dans
  `DemoGuard::ALLOWED_ROUTES`. Chaque action s'inscrit dans `AdminJournal`.
- Réglage modifiable dans l'administration : l'ajouter à `InstanceSettings::DEFINITIONS` et le lire par
  `%env(setting:NOM)%` ; la valeur de l'interface l'emporte sur l'environnement. Jamais un secret, l'adresse du site
  ni une adresse que le serveur interroge.
- **Mode abonnement** (`src/Subscription/`, [documentation](abonnement.md)) : rien ne change tant que
  `SubscriptionMode::isActive()` est faux. Une nouvelle page suit la règle de `SubscriptionGate` sans rien ajouter ; une
  tâche qui écrit à un utilisateur ou travaille pour lui vérifie `Subscriptions::access()`. Les tests parlent à
  `Support\FakeStripe`. Chaque page de paiement dit qui encaisse (`managed_payments`), car un compte Stripe peut confier
  l'encaissement à Stripe par défaut. Un nouvel appel ou un nouveau champ se vérifie dans la
  [description OpenAPI de Stripe](https://github.com/stripe/openapi), à la version de l'API fixée par `StripeClient`.
  Les mots des boutons, les étapes et les e-mails suivent le code de la consommation (articles cités dans le code,
  `ContractTest`) : ne les changer qu'après l'avoir relu.
- **Clé d'activation** : Ed25519, vérifiée sans réseau avec la clé publique de `config/services.yaml`. Le format est partagé
  avec le site, qui vend les clés : `ActivationKeyTest` en garde un exemple, à ne pas changer. La clé qui signe reste hors
  du dépôt ; `php tools/activation-key.php <fichier> <domaine>` crée une clé à la main.

### 9.3 API et MCP

- Ce que propose Symfony d'abord (`access_token`, `access_control`, `Request::toArray()`, `#[MapQueryParameter]`,
  `symfony/mcp-bundle`) ; prévenir avant toute autre bibliothèque.
- Lectures et écritures dans `PortfolioService`, que partagent l'API et le MCP ; routes `stateless: true`.
- Toute route ou tout champ de l'API se décrit dans `docs/openapi.yaml` et sa traduction `docs/openapi.en.yaml`
  (`OpenApiTest`, et vacuum dans le job `openapi-lint` : règles OpenAPI et OWASP, exceptions justifiées dans
  `ci/vacuum/`) ; la page « Référence de l'API » en est générée.
- Jetons au préfixe `patrimeter_` : `ApiTokens::PATTERN` est aussi la règle de `.gitleaks.toml` (`ApiTest`).
- Origine des requêtes MCP vérifiée avant le pare-feu par `ApiSubscriber` : l'adresse du site ou l'une des origines
  de `MCP_ALLOWED_ORIGINS`.
- Fonctionnement : [api.md](api.md) ; parcours OAuth : [auth-flows.md](auth-flows.md#api-et-service-mcp).

### 9.4 CI

La CI est décrite dans [ci.md](ci.md). Avant de la modifier :

- **Versions de PHP** : PHPStan analyse pour 8.3 à 8.5 (`phpVersion` de `phpstan.dist.neon`) ; chaque pipeline de
  `main` contrôle la syntaxe et fait tourner toutes les suites sur 8.3, 8.4 et 8.5 (`PhpVersionsCiTest`).
- **Nouveau job** : il reçoit la règle `.not-renovate`, car le pipeline quotidien de Renovate ne lance que lui
  (`RenovatePipelineTest`), et la règle `.not-tag`, qui réduit le pipeline d'étiquette, sauf s'il sert la livraison
  (liste de `TagPipelineTest`).
- **Images CI** `ci-php` (`ci/php/Dockerfile`, jobs PHP) et `ci-e2e` (`ci/e2e/Dockerfile`, jobs Playwright) : les
  jobs `ci-php-image` et `ci-e2e-image` les construisent si leur étiquette manque au registre. Modifier un de ces
  Dockerfiles, `ci/install-php.sh`, `ci/install-composer.sh`, la clé de Surý ou une image de base change l'étiquette
  attendue (`CI_PHP_IMAGE`, `CI_E2E_IMAGE`) : `sh ci/renovate-post-upgrade.sh` la recalcule, `CiImagesTest` la vérifie.
- **Chaque jour** : à 3 h, Renovate seul (`RENOVATE=1`, `renovate.json`, jeton `DEPENDENCY_BOT_TOKEN`,
  [Renovate](ci.md#renovate)) ; à 6 h (`SECURITY_SCAN=1`), analyses de sécurité, image de la dernière version
  reconstruite et republiée, et Nuclei sur l'instance déployée (`nuclei-production`, `PRODUCTION_URL`)
  ([§ 6](#6-chaque-jour)). Nuclei (`ci/run-nuclei.sh`) passe aussi sur l'application de chaque pipeline complet, pour
  la barrière de sécurité.
- OpenSSF Scorecard tourne dans chaque pipeline de `main` (`SCORECARD_TOKEN` en lecture seule) ; son badge est le
  dernier artefact de `main` ([OpenSSF Scorecard](ci.md#openssf-scorecard)).
- Markdown : markdownlint (`.markdownlint-cli2.jsonc`, `make js`), lignes de 120 caractères au plus, listes
  imbriquées à 4 espaces ; ancres de Zensical vérifiées par `DocumentationLinksTest`.

### 9.5 Commandes de la documentation

Les blocs `sh` précédés d'un commentaire `<!-- ci:… -->` dans [installation.md](installation.md),
[backup.md](backup.md) et [mise-a-jour.md](mise-a-jour.md) sont exécutés par le job `deployment`
(`ci/check-deployment.sh`, [déploiement](ci.md#deploiement)) :

- les garder sans indentation, et identiques dans la traduction anglaise (seuls les commentaires se traduisent) ;
- tout changement de nginx, de php-fpm, des paquets ou de `.env.local` passe par ces pages ;
- le `fastcgi_params` de Debian retire le port de l'en-tête `Host` : les redirections absolues ne fonctionnent que
  sur les ports 80 et 443.

### 9.6 Arborescence

```text
assets/        CSS, JavaScript, Chart.js (assets/vendor/), manifeste et icônes de l'application installée (assets/pwa/)
bin/console    console Symfony
ci/            scripts de la CI : PHP de Surý, Composer et outils (k6, Nuclei, vacuum, SonarScanner), image CI (php/),
               déploiement réel, archive et image de livraison, audits, publications sur GitHub
config/        configuration Symfony (services.yaml et packages/rate_limiter.yaml : paramètres fonctionnels)
docker/        image de conteneur : Dockerfile, compose.yaml, point d'entrée, nginx, HTTPS sans proxy (https.sh,
               nginx-https.conf), console, modèle de patrimeter.env
docs/          documentation d'exploitation et technique : installation, conteneur, mise à jour, sauvegarde, CI…
documentation/ documentation d'utilisation (Zensical, docs.patrimeter.fr) : pages fr/ et en/, pages de docs/ reprises
migrations/    migrations Doctrine (SQL explicite)
public/        racine web unique (index.php, favicon)
security/      exclusions justifiées et datées de la barrière de sécurité
src/           Domain/, Application/, Infrastructure/ (tout le SQL dans Persistence/), Security/, Http/, Controller/,
               Command/, Twig/, Subscription/ (mode abonnement)
templates/     gabarits Twig
tests/         Unit/, Integration/, Functional/, Regression/, Architecture/, Support/, Fixtures/, js/ (Vitest),
               e2e/, perf/, dast/, deployment/
tools/         seuils de couverture, barrière de sécurité, rapport du pipeline, licences tierces, règle PHPStan
               (PHPStan/), routeur de make serve, icônes de assets/pwa/ (app-icons.mjs), clés d'activation du mode
               abonnement (activation-key.php)
var/           base SQLite, sessions, cache, journaux (seul dossier inscriptible par www-data)
```

Couches de `src/` et rôle de chacune : [architecture](architecture.md#couches).
