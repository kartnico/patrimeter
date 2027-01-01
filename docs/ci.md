# Intégration continue

Le pipeline GitLab ([`.gitlab-ci.yml`](../.gitlab-ci.yml)) s'exécute à chaque push, sur toutes les
branches, et sur chaque merge request, sans pipeline en double. Un nouveau push annule le pipeline
en cours de la même branche. **Tous les jobs sont bloquants**, sauf `phpunit-next`, sur la prochaine
version de PHP (8.6), qui prévient sans bloquer, une fois par jour.

| Pipeline | Quand | Jobs | Durée |
|---|---|---|---|
| Rapide | branches et merge requests | `ci-php-image`, `composer`, `php-lint`, `coding-style`, `symfony-lint`, `phpstan`, `psalm`, `phpunit`, `coverage`, `w3c`, `documentation`, `gitleaks`, et les audits de dépendances obligatoires : `composer-audit`, `npm-audit`, `dependency-audit` ([chaîne d'approvisionnement](#chaine-dapprovisionnement)) | 10 min environ |
| Complet | `main`, `stable` ou `FULL_PIPELINE=1` | tous, plus `captures`, `release` et `container-image` | 40 min environ |
| Étiquette | étiquette `vX.Y.Z` | `ci-php-image`, `composer`, l'image et son smoke test, les analyses de sécurité, la barrière, le rapport, `release` et `container-publish` | 30 min environ |
| Sécurité | planification quotidienne (`SECURITY_SCAN=1`) | analyses de sécurité, alertes du dépôt GitHub public (`github-security`), barrière et rapport, `coverage` et `scorecard` (badges), `phpunit-next` | voir plus bas |

Le pipeline complet ajoute les parcours de bout en bout, le déploiement réel, les analyses de sécurité, la
charge et l'archive de livraison. Pour l'obtenir sur une branche avant de fusionner (changement de
déploiement, de nginx, des parcours) : *Build > Pipelines > Run pipeline*, branche, variable
`FULL_PIPELINE` = `1`. Configurer séparément les planifications de sécurité et de Renovate (*Build > Pipeline
schedules*) ; une planification sans `SECURITY_SCAN` lancerait le pipeline complet.

## Environnement des jobs

- **Versions des jobs** : Debian 13 (la version recommandée, comme l'image de conteneur et le job `deployment`),
  Node 26 (LTS) pour les outils JavaScript, Python 3.15 pour la documentation et Semgrep. Toutes les versions
  épinglées (images, outils, scripts) se mettent à jour avec un recul d'au moins deux semaines sur leur publication.
- **PHP vient du dépôt d'Ondřej Surý**, installé sur l'image Debian officielle par
  [`ci/install-php.sh`](../ci/install-php.sh), exactement comme en production. Les jobs PHP partent d'une
  **image CI prête à l'emploi** ([`ci/php/Dockerfile`](../ci/php/Dockerfile)) : PHP 8.3, 8.4 et 8.5, pcov, Composer,
  déjà installés par ces mêmes scripts. Le job `ci-php-image` la construit avec Buildah et la pousse dans le registre
  du projet (`ci-php:<empreinte>`) seulement si elle n'y est pas encore : son étiquette est l'empreinte du Dockerfile,
  des deux scripts, de la clé et de l'image Debian (`CI_PHP_IMAGE`, vérifiée par `CiImagesTest`), donc toute
  modification de l'un d'eux produit une nouvelle image. Le jour (`SECURITY_SCAN=1`), elle est reconstruite pour
  prendre les correctifs de Debian et de Surý. Dans un job, `install-php.sh` ne fait alors que choisir la version
  demandée (`update-alternatives`). Les jobs Playwright (`playwright`, `captures`) partent de même de l'image
  `ci-e2e` ([`ci/e2e/Dockerfile`](../ci/e2e/Dockerfile)) : l'image Node, avec PHP et les paquets Debian dont Chromium
  a besoin (ceux de `npx playwright install-deps chromium`). Le job `ci-e2e-image` la construit dans leurs pipelines,
  seulement si son étiquette manque (`CI_E2E_IMAGE` : empreinte du Dockerfile, de `install-php.sh`, de la clé, de
  l'image Node et de la version de PHP). Le navigateur reste dans le cache des jobs (clé `playwright`) : une nouvelle
  version de Playwright télécharge le sien et efface l'ancien ; si elle demande d'autres paquets, le job les installe
  et les nomme dans son journal. La clé du dépôt
  est versionnée dans `ci/` (empreinte `1505 8500 A023 5D97 F5D1 0063 B188 E2B6 95BD 4743`,
  valable jusqu'au 04/02/2028 : la remplacer par la nouvelle clé publiée par Surý avant cette date).
  Les jobs qui installent encore PHP eux-mêmes gardent les paquets téléchargés en cache GitLab (`.cache/apt`, une
  clé par version de PHP et de Debian).
- **Composer** : phar officiel en version figée, empreinte SHA-256 vérifiée
  ([`ci/install-composer.sh`](../ci/install-composer.sh)). Le job `composer` installe les
  dépendances une seule fois et les transmet aux autres jobs (artefact `vendor/`, conservé 3 h). Ses téléchargements
  restent en cache (clé `composer`, lue aussi par `container-image` et `deployment`) : une mise à jour de
  `composer.lock` ne télécharge que les paquets nouveaux. Deux jobs ne mettent jamais des dossiers différents sous
  une même clé (`CiCachesTest`).
- **Images** épinglées par empreinte (`@sha256:…`) et prises hors de Docker Hub pour éviter ses
  limites de téléchargement : miroir AWS des images officielles (`public.ecr.aws/docker/library`)
  et `ghcr.io`. Mettre à jour une image = changer son empreinte dans les variables du pipeline. Les Dockerfiles de
  `ci/` en reprennent l'image de base comme valeur par défaut de leur `ARG`, pour OpenSSF Scorecard : Renovate met
  à jour les deux, `CiImagesTest` les compare.
- **Base de données** : fichier SQLite temporaire créé par les migrations au début de chaque job de
  tests ; aucun service de base n'est nécessaire.

## Jobs

| Stage | Job | Rôle |
|---|---|---|
| prepare | `ci-php-image` | image CI des jobs PHP ([ci/php/Dockerfile](../ci/php/Dockerfile)), construite et poussée seulement si son étiquette manque au registre, ou le jour ; quelques secondes sinon |
| prepare | `ci-e2e-image` | image CI des jobs Playwright ([ci/e2e/Dockerfile](../ci/e2e/Dockerfile)), dans leurs pipelines, construite et poussée seulement si son étiquette manque au registre |
| prepare | `composer` | `composer validate --strict`, installation des dépendances |
| prepare | `npm` | outils Node : ESLint, Prettier, Stylelint, Vitest, Playwright et axe-core (jamais en production) |
| lint | `php-lint` | syntaxe de tous les fichiers PHP sur chaque version prise en charge, PHP 8.3, 8.4 et 8.5, l'une après l'autre |
| lint | `coding-style` | PHP-CS-Fixer : PER Coding Style 3.0 et règles de migration jusqu'à PHP 8.3 ; rapport Code Quality |
| lint | `symfony-lint` | gabarits Twig, fichiers YAML (configuration, traductions, `docs/openapi.yaml`), cohérence du conteneur d'injection, dépréciations signalées à sa compilation (`tools/container-deprecations.sh`) ; migrations sur une base neuve : toutes jouées et connues (`doctrine:migrations:up-to-date`) ; leur retour arrière est testé par `MigrationTest` |
| lint | `openapi-lint` | vacuum ([`ci/install-vacuum.sh`](../ci/install-vacuum.sh), version et empreinte figées, hors ligne) sur `docs/openapi.yaml` et sa traduction : toutes les règles OpenAPI et les règles OWASP API Security ([`ci/vacuum/ruleset.yaml`](../ci/vacuum/ruleset.yaml)), plus deux règles du projet (champs en `snake_case`, exemple complet pour chaque réponse réussie et chaque corps de requête) ; toute remarque, même un simple conseil, fait échouer, sauf les exceptions justifiées une à une ([`ci/vacuum/ignore.yaml`](../ci/vacuum/ignore.yaml)) ; rapports Code Quality et JUnit, rapport HTML dans les artefacts ; en local : `make openapi` |
| lint | `js-css-lint` | ESLint (`eslint.config.mjs`, configuration « flat », règles recommandées), Prettier (`.prettierrc.json`), Stylelint (`.stylelintrc.json`, configuration standard adaptée au style compact du projet), markdownlint (`.markdownlint-cli2.jsonc` : Markdown du dépôt et du site de documentation, voir [Documentation d'utilisation](#documentation-dutilisation)) |
| lint | `hadolint` | `docker/Dockerfile`, `ci/php/Dockerfile` et `ci/e2e/Dockerfile`, au seuil le plus strict (`.hadolint.yaml`) : toute remarque fait échouer ; étiquettes OCI exigées |
| lint | `compose-config` | `docker/compose.yaml` résolu par `docker compose config` (binaire officiel épinglé, empreinte vérifiée), sans démon |
| static-analysis | `phpstan` | PHPStan niveau max + règles strictes, pour PHP 8.3 à 8.5, plus la règle du projet interdisant le SQL hors des dépôts ; rapport Code Quality |
| static-analysis | `psalm` | Psalm niveau 1 avec analyse de taint (injections SQL, XSS…) ; rapport SARIF |
| static-analysis | `container-image` | image de conteneur ([docker.md](docker.md)) construite par Buildah sans démon ni mode privilégié, contrôlée à sa construction (page de connexion servie, puis en HTTPS par `patrimeter-https`, dont `ContainerHttpsTest` vérifie le reste avec des doublures de nginx et d'uacme) ; poussée dans le registre du projet sous `ci-<pipeline>` pour les jobs suivants (ou sous le commit avec `REGISTRY_PUSH=1`) ; paquets de l'image de base mis à jour (`apt-get upgrade`) ; archive `image/patrimeter-<version>.tar.gz` et son empreinte, gardée deux semaines ; cache de Composer du job `composer` monté dans la construction, et relancé une fois en cas d'échec (téléchargements depuis GitHub). Pipeline complet, ou branche qui modifie l'image |
| test | `phpunit` | toutes les suites sur PHP 8.3 et 8.5 ; rapport JUnit |
| test | `coverage` | toutes les suites sur PHP 8.4 avec pcov : rapports JUnit et Cobertura, seuils de couverture, captures HTML pour le W3C |
| test | `sonarqube` | analyse [SonarQube](#sonarqube) (bugs, vulnérabilités, mauvaises pratiques, duplication, couverture PHP du job `coverage`) ; échoue si la barrière de qualité du serveur n'est pas franchie. Sur `main` et dans les pipelines complets |
| test | `w3c` | Nu Html Checker sur les pages rendues (connexion, erreurs, tous les écrans) et sur le CSS |
| test | `vitest` | tests unitaires du JavaScript du navigateur (`tests/js`) dans un DOM simulé (jsdom) ; rapport JUnit |
| test | `infection` | tests de mutation de `src/Domain` et `src/Infrastructure/Crypto` (`infection.json5`) : MSI d'au moins 92 % ; rapport Code Quality |
| test | `container-smoke` | l'image démarre vraiment (service GitLab, point d'entrée `web`) : page de connexion et en-têtes de sécurité, supervision, assets servis, fichiers internes refusés (`ci/container-smoke.sh`) |
| test | `phpunit-next` | toutes les suites sur la prochaine version de PHP, chaque jour (pipeline de sécurité) ; échec autorisé |
| e2e | `playwright` | parcours dans Chromium, application en mode production, Mailpit, authentificateur WebAuthn virtuel avec PRF ; accessibilité de toutes les pages avec axe-core (WCAG 2.2 A et AA, thèmes clair et sombre) |
| e2e | `deployment` | installation réelle sur Debian, dans sa version recommandée, selon la documentation : nginx et php-fpm du dépôt, proxy inverse et TLS, sauvegarde, restauration, mise à jour |
| security | `composer-audit` | vulnérabilités connues des dépendances (`composer audit`) ; dans chaque pipeline, merge requests comprises |
| security | `gitleaks` | secrets dans tout l'historique git ; faux positifs vérifiés dans `.gitleaksignore` |
| security | `npm-audit` | signatures du registre et attestations de provenance de chaque paquet installé (`npm audit signatures`, bloquant), puis vulnérabilités et logiciels malveillants des outils Node (`npm audit`, pour la barrière) ; dans chaque pipeline, merge requests comprises ; installation sans exécuter aucun script de paquet |
| security | `dependency-audit` | chaque dépendance verrouillée (Composer, npm, outils Python épinglés de la CI) confrontée à OSV.dev : vulnérabilités connues et logiciels malveillants ; dans une merge request, revue des dépendances ajoutées (licence, script d'installation) ; obligatoire dans chaque pipeline, bloquant ([chaîne d'approvisionnement](#chaine-dapprovisionnement)) |
| security | `semgrep` | règles PHP, OWASP Top 10 et audit de sécurité |
| security | `trivy` | CVE et licences des dépendances Composer et npm |
| security | `trivy-image` | CVE corrigées de l'image construite (paquets Debian et PHP compris) et secrets laissés dans ses couches, transmis à la barrière |
| security | `semgrep-sast`, `secret_detection` | modèles GitLab SAST et Secret Detection |
| security | `zap` | ZAP baseline sur une session authentifiée (analyse passive, formulaires non soumis) |
| security | `nuclei` | Nuclei ([`ci/install-nuclei.sh`](../ci/install-nuclei.sh), version et empreinte figées) sur l'application lancée dans le job : modèles HTTP du jour (CVE connues, mauvaises configurations, fichiers exposés), gravité « low » et plus, sans les modèles intrusifs (déni de service, fuzzing, OSINT), débit limité ; rapport `reports/nuclei.jsonl` transmis à la barrière |
| security | `github-security` | alertes ouvertes du dépôt GitHub public : détection de secrets, alertes Dependabot de vulnérabilités et de logiciels malveillants ; le jour et à la demande (`GITHUB_SECURITY_SCAN=1`), jamais sur `main` ni sur une étiquette ([chaîne d'approvisionnement](#chaine-dapprovisionnement)) |
| security | `nuclei-production` | le même scan sur l'instance déployée (`PRODUCTION_URL`), sans compte et à 10 requêtes par seconde : le jour et à la demande (`PRODUCTION_SCAN=1`) ; une trouvaille High ou Critical fait échouer le job, donc l'e-mail du pipeline ; jamais dans un pipeline de `main` ni d'étiquette, il ne bloque aucune livraison |
| performance | `k6` | charge, coût d'Argon2id, en dernier et seul sur le runner (attend tous les jobs des étapes test, e2e et security ; Pages publie sur tag uniquement : `PerformancePipelineTest`) ; résultats conservés 90 jours |
| report | `security-gate` | bloque sur toute vulnérabilité High ou Critical non exclue |
| report | `pipeline-report` | synthèse en artefact : `reports/pipeline-report.md` |
| prepare | `renovate` | chaque jour : merge requests de mise à jour des dépendances ([Renovate](#renovate)) |
| release | `container-publish` | publication de l'image une fois le smoke test et la barrière de sécurité passés : sous `vX.Y.Z`, `latest` et `vX.Y.Z-AAAAMMJJ-p<ID>` pour une étiquette de version, et chaque jour pour la dernière version reconstruite ([pipeline du jour](#controle-quotidien)) ; si un contrôle échoue, rien n'est publié ; une coupure du réseau pendant la publication la fait reprendre, deux fois au plus |
| release | `release` | archive de livraison `release/patrimeter-<commit>.tar.gz` et son empreinte, vérifiée au démarrage ([`ci/build-release.sh`](../ci/build-release.sh)), et sa copie pour GitHub dans `release/public/` : mêmes fichiers, avec le domaine d'exemple de la documentation publique au lieu du domaine privé ; conservées 90 jours |

Toute dépréciation, notice ou avertissement PHP fait échouer PHPUnit.

Versions de PHP (vérifié par `PhpVersionsCiTest`) : la syntaxe est contrôlée et toutes les suites tournent sur **8.3**,
la version minimale (`composer.json` : `php >=8.3`,
plateforme 8.3.27), sur **8.4** (job `coverage`, version des outils) et sur **8.5**, la version recommandée (celle de
l'image de conteneur) ; la suivante (`phpunit-next`) est essayée sans bloquer.

## Seuils de couverture (lignes)

| Périmètre | Seuil |
|---|---|
| Tout `src/` | 80 % |
| `src/Domain/` (calculs) | 95 % |
| `src/Security/` (authentification) | 95 % |
| `src/Infrastructure/Crypto/` (chiffrement) | 95 % |

Les seuils sont dans la variable `COVERAGE_THRESHOLDS` et contrôlés par
[`tools/coverage-check.php`](../tools/coverage-check.php). Le taux global s'affiche dans GitLab
(colonne « Coverage ») et les lignes couvertes dans le diff des merge requests. Le badge de couverture lit le dernier
pipeline réussi de `main` : `coverage` tourne donc aussi dans les pipelines du jour (sécurité et Renovate), sans quoi
il afficherait « unknown » après eux.

## Rapports dans GitLab

- **Tests** : onglet « Tests » du pipeline et widget de merge request (JUnit).
- **Couverture** : visualisation dans le diff des merge requests (Cobertura).
- **Code Quality** : PHP-CS-Fixer et PHPStan.
- **Sécurité** : rapports SARIF de Psalm et Gitleaks en artefacts (le widget sécurité des merge
  requests est réservé à GitLab Ultimate).

## Lancer les vérifications en local

Prérequis : PHP 8.3+ du dépôt Surý (`cli`, `sqlite3`, `xml`, `mbstring`, `intl`, `pcov`),
Composer, `make` ; Java 17+ et `vnu.jar` pour la validation W3C.

| Commande | Équivalent CI |
|---|---|
| `make lint` | `php-lint`, `symfony-lint`, `composer validate` |
| `make cs` (`make cs-fix` pour corriger) | `coding-style` |
| `make stan` | `phpstan` |
| `make psalm` | `psalm` |
| `make test` (ou `make test-unit`, `test-integration`, `test-functional`, `test-regression`, `test-architecture`) | `phpunit` |
| `make coverage` | `coverage` |
| `make w3c VNU="java -jar /chemin/vnu.jar"` | `w3c` |
| `make audit` | `composer-audit` |
| `make ci` | tout ce qui précède |
| `make js` (après `npm ci`) | `js-css-lint`, `vitest` |
| `make openapi` | `openapi-lint` |
| `make infection` | `infection` |
| `make docs` | `documentation` |
| `make e2e` (Mailpit à l'écoute ; `SMTP_PORT` et `MAILPIT_API` si les ports diffèrent) | `playwright` |
| `make dast` (`zap-baseline.py` dans le `PATH`) | `zap` |
| `make perf` (`k6` dans le `PATH`) | `k6` |

Variables utiles : `PHP`, `CHROMIUM_PATH` (Chromium du système plutôt que celui de Playwright).

## Prérequis côté runner

- Un grand runner, qui accepte aussi les jobs sans étiquette : 4 processeurs, 4 jobs en parallèle (`concurrent`), 30 Go
  libres pour les images. Il est seul à prendre les jobs lourds (`tags: []` dans `.gitlab-ci.yml`) : navigateur ou
  scanner à côté de l'application, charge, SonarQube (Java et Node.js à la fois), tests de mutation, images de conteneur.
- Autant de petits runners qu'on veut, même à un seul processeur et avec 30 Go de disque : l'étiquette `docker_executor`,
  que porte aussi le grand, leur donne tous les autres jobs. Chaque job part sur le premier libre.
- Exécuteur Docker avec accès Internet sortant (paquets Debian et Surý, Packagist, images), sur `amd64` : l'image
  publiée a l'architecture du runner qui la construit.
- Les caches (`cache`) restent sur le runner qui les a écrits : un job qui change de runner retélécharge ses paquets,
  sans autre conséquence. Les fichiers dont un autre job a besoin passent par des artefacts.
- Un runner ne purge pas ses images : prévoir une purge périodique sur chacun (`docker image prune --all --force`). Avant
  de récupérer le code, chaque job écrit dans son journal la place libre de son runner, et s'arrête s'il reste moins de
  `RUNNER_MIN_FREE_GB` Go (5 par défaut).

## Parcours de bout en bout

`tests/e2e/*.spec.mjs`, à la largeur mobile de référence (390 px). Tout parcours échoue sur une
violation de CSP ou une erreur JavaScript.

- Inscription, confirmation de l'adresse, TOTP, clé de récupération, reconnexion.
- Connexion par mot de passe et TOTP, refus d'un mauvais mot de passe.
- Mot de passe oublié avec la clé de récupération, par e-mail ou avec un lien de l'administrateur.
- Passkey avec PRF, passkey sans PRF, clé FIDO2 en second facteur, passkey à la place d'un mot de passe perdu.
- Client MCP : découverte, connexion et consentement dans le navigateur, échange PKCE, appel d'un outil.
- Thème, avec et sans JavaScript ; saisie mensuelle ; bien immobilier avec ses crédits.

[`ci/start-app.sh`](../ci/start-app.sh) lance l'application en mode production sur `php -S` : base
neuve, clés jetables, assets compilés, utilisateurs `e2e-NN@example.test` créés par `tests/e2e/seed.php`
avec le vrai code de chiffrement. Ces mêmes conditions servent à ZAP et à k6. nginx et php-fpm sont
vérifiés à part, par le job `deployment`.

## Déploiement

Le job `deployment` ([`ci/check-deployment.sh`](../ci/check-deployment.sh)) part d'un Debian neuf (version recommandée),
y installe les prérequis (PHP du dépôt Surý, nginx, sqlite3), construit l'archive de livraison
([`ci/build-release.sh`](../ci/build-release.sh)) et la dépose dans `/tmp`, puis **exécute la documentation** : les
blocs de [installation.md](installation.md), [backup.md](backup.md) et [mise-a-jour.md](mise-a-jour.md) précédés d'un
commentaire `<!-- ci:… -->`. Une commande documentée qui ne fonctionne plus fait donc échouer le pipeline. Seuls sont
remplacés `systemctl` ([`ci/fake-systemctl.sh`](../ci/fake-systemctl.sh) : pas de systemd dans un conteneur) et `certbot`
([`ci/fake-certbot.sh`](../ci/fake-certbot.sh) : Let's Encrypt ne peut pas joindre ce conteneur).

Sont vérifiés, avec les fichiers de `docs/` tels quels :

- **Syntaxe** : `nginx -t`, `php-fpm -t`, réglages du pool effectivement chargés (`php-fpm -tt`), unités
  systemd si `systemd-analyze` est présent.
- **Droits** : `.env.local`, `var/`, socket, archives ; `www-data` ne peut écrire ni le code, ni la
  configuration ; dépendances de développement absentes.
- **Comportement** ([`tests/deployment/smoke.php`](../tests/deployment/smoke.php), vu du client) :
  en-têtes, cookie `__Host-` avec `Secure`, HSTS, cache et type des assets, fichiers et scripts
  interdits (`.env`, `.git`, base, `*.php`, traversée de chemins), limite de 64 Ko, page d'erreur sans détail.
- **Pile complète sous les restrictions du pool** (`open_basedir`, `disable_functions`,
  `allow_url_fopen=off`) : première connexion, TOTP, clé de récupération, saisie, inscription avec e-mail
  (Mailpit), client MCP
  complet (découverte, inscription, consentement, jeton, outils) et API REST avec un jeton personnel.
- **Deux variantes de vhost** : derrière un proxy inverse ([`reverse-proxy.conf`](../tests/deployment/reverse-proxy.conf))
  pour les parcours, TLS sur le serveur pour les contrôles HTTP, avec un certificat déposé puis avec celui de `certbot`.
- **Sauvegarde et restauration** : archive sans donnée en clair, copie chiffrée hors du serveur, copie tirée par un
  compte qui ne peut que lire les archives, refus de restaurer sous php-fpm ou tâches planifiées actifs, montant
  modifié après la sauvegarde qui revient à sa valeur, données déchiffrées après reconnexion.
- **Tâches planifiées et alertes** ([§ 7](installation.md#7-services)) : unités valides, tâche
  horaire déclarée, e-mail d'alerte reçu.
- **Mise à jour et retour arrière** ([mise-a-jour.md](mise-a-jour.md#2-sur-linux)) : `patrimeter-update` vers une
  seconde archive (sauvegarde faite, version précédente gardée, données intactes), puis `patrimeter-update --rollback`
  (version et base d'avant) ; journaux sans mot de passe et sans erreur applicative.

Ne couvre pas : l'accès refusé depuis une adresse publique (`deny all`, un conteneur n'a pas d'autre
source que le réseau privé), le STARTTLS du SMTP, `systemd` lui-même, et votre véritable proxy inverse. Les
passkeys sont testées par `playwright`, sur `php -S`.

Le script ne tourne qu'en CI (`CI=true`) : il modifie le système. Il n'a pas de cible `make`.

## Barrière de sécurité

`npm-audit`, `semgrep`, `trivy`, `zap` et les modèles GitLab produisent un rapport sans bloquer ; `dependency-audit`
bloque déjà par lui-même et transmet aussi le sien. [`tools/security-gate.php`](../tools/security-gate.php) les réunit
et bloque sur tout résultat High ou Critical, tout logiciel malveillant et tout secret trouvé dans l'image. Un rapport
absent ou illisible bloque aussi : un outil en panne ne vaut pas un résultat propre.

`security-gate` s'ordonne par stage, sans `needs` (`needs: null` retire celui hérité de `.php`) : il attend tous les
jobs des stages précédents, `k6` compris, et ne télécharge que les rapports (`dependencies`). Avec des `needs`, un job
`when: always` part dès qu'un seul d'entre eux est sauté, avant la fin de ZAP et de Nuclei. Vérifié par
`SecurityGatePipelineTest`.

Une exclusion se versionne dans [`security/exclusions.json`](../security/exclusions.json), avec
`tool`, `id`, `path` facultatif, `reason` et `expires` (AAAA-MM-JJ). Sans motif ou passée sa date,
elle ne s'applique pas.

## Chaîne d'approvisionnement

Ce que la chaîne vérifie sur les dépendances, les secrets et le code, et où :

| Vérification | Où | Bloque |
|---|---|---|
| Vulnérabilités connues des dépendances | `composer-audit`, `npm-audit`, `dependency-audit` (OSV.dev : avis GitHub, PyPA), `trivy` | chaque merge request ; chaque jour |
| Logiciels malveillants | `dependency-audit` (liste OpenSSF des paquets malveillants, avis GitHub de type *malware*), `npm-audit` ; alertes Dependabot du dépôt public, si elles sont activées | chaque merge request ; chaque jour |
| Paquets npm altérés | `npm audit signatures` : signature du registre et attestation de provenance de chaque paquet | chaque merge request |
| Revue des dépendances ajoutées | `dependency-audit` dans une merge request : licence de chaque dépendance ou version nouvelle, scripts d'installation signalés | chaque merge request |
| Secrets | Gitleaks sur tout l'historique, modèle *Secret Detection* de GitLab, Trivy sur les couches de l'image, détection de secrets de GitHub sur le dépôt public, si elle est activée | chaque pipeline (Gitleaks) ; pipeline complet ; chaque jour |
| Analyse du code | Psalm avec analyse de taint (PHP), PHPStan, Semgrep et SAST de GitLab, SonarQube | chaque pipeline (Psalm, PHPStan) ; pipeline complet ; chaque jour |

**Audits obligatoires.** `composer-audit`, `npm-audit` et `dependency-audit` tournent dans chaque pipeline de branche
et de merge request, sans échec autorisé : le réglage du projet « les pipelines doivent réussir » les rend obligatoires
avant toute fusion. Ils tournent aussi chaque jour (planification de sécurité) : une faille ou un paquet malveillant
publié après la fusion fait échouer le pipeline du jour, et GitLab l'annonce par e-mail. `dependency-audit` ne
dépend ni de l'image PHP ni des autres jobs : il répond même quand ceux-ci ne peuvent pas démarrer. Il bloque sur tout
logiciel malveillant et toute vulnérabilité High ou Critical ; un avis sans gravité compte comme High, pour être lu
avant d'être laissé passer. OSV.dev injoignable : code 75, le job est relancé ; une trouvaille ne l'est jamais. Le
script ([`ci/dependency-audit.py`](../ci/dependency-audit.py)) est testé hors ligne avant chaque passage
([`tests/deployment/dependency-audit.py`](../tests/deployment/dependency-audit.py)).

**Revue des dépendances d'une merge request.** Le job liste les dépendances ajoutées, modifiées et retirées par rapport
à la base de la merge request (`CI_MERGE_REQUEST_DIFF_BASE_SHA`), version par version : un paquet npm peut être
verrouillé en plusieurs versions à la fois, et une version de plus compte comme un ajout. Une dépendance nouvelle, ou
une nouvelle version d'une dépendance, doit avoir une licence de la liste autorisée : licences permissives pour le code
livré (paquets Composer de production : MIT, BSD, Apache-2.0, ISC…), et aussi copyleft faible (MPL-2.0, LGPL, OSL-3.0,
EPL-2.0) pour les outils de développement, qui ne sont jamais livrés. L'expression SPDX est lue avec ses règles
(parenthèses, AND prioritaire sur OR, WITH) ; une expression illisible est refusée, pour être lue à la main. Une licence
hors de la liste bloque, sauf exclusion justifiée (`dependency-review`, id `écosystème:paquet`). Un paquet npm ajouté ou
modifié qui exécute un script d'installation est signalé dans le journal : l'installation de la CI ne l'exécute pas
(`--ignore-scripts`), mais un poste de développement, si. Toute nouvelle dépendance reste soumise à l'accord préalable
de l'utilisateur (`AGENTS.md`, à la racine du dépôt).

**Exclusions.** Comme pour la barrière, dans [`security/exclusions.json`](../security/exclusions.json), avec un motif
et une date d'expiration : `dependency-audit` (id : l'avis tel que le rapport le nomme, path : le paquet),
`dependency-review` (id : `écosystème:paquet`), `github` (id : type de secret ou avis ; path : paquet).

### Alertes du dépôt public

Rien n'est à activer sur le [dépôt public](https://github.com/kartzone-org/patrimeter) : ce pipeline contrôle déjà
lui-même les secrets et les dépendances de chaque version. **GitHub Actions y reste désactivé** (*Settings > Actions >
General*) : GitHub Pages publie la branche `gh-pages` sans lui, et CodeQL, qui l'exige, ne lit pas le PHP.

Si GitHub surveille quand même ce dépôt, le job `github-security` ([`ci/github-security.py`](../ci/github-security.py))
relit chaque jour ses alertes ouvertes (*Secret scanning*, *Dependabot alerts*). Il échoue sur un secret, un logiciel
malveillant ou une alerte High ou Critical : l'e-mail du pipeline du jour prévient. Ce qui est désactivé n'est pas lu, et
le journal le dit. Il lui faut un jeton *fine-grained* limité à ce dépôt (*Resource owner* : `kartzone-org`), en lecture
seule sur ces deux alertes, dans la variable masquée et protégée `GITHUB_SECURITY_TOKEN` (portée `*`), à côté de
`GITHUB_REPOSITORY` ; sans lui, il ne lit rien. Il ne tourne jamais sur `main` ni sur une étiquette : les alertes portent
sur la version déjà publiée, elles ne doivent pas bloquer la version qui les corrige.

## Charge

`tests/perf/load.js` : 20 utilisateurs simultanés, chacun avec 10 ans d'historique, montée en charge
sur 60 s puis 90 s de régime. Seuils : erreurs < 1 %, p95 < 800 ms pour les pages, < 1 s pour la saisie,
< 2 s pour la connexion. Les requêtes N+1 sont détectées par `tests/Functional/QueryCountTest`.

Ce job surveille le code, pas la capacité de la production : il tourne sur `php -S` avec 8 processus (4 pour
`docs/php-fpm/patrimeter.conf`), avec OPcache comme en production, et `var/` (base, sessions, cache) en mémoire
(`/dev/shm`) : le disque du runner, lent par moments, faussait les mesures.

## Pipeline d'une étiquette

Publier une version, pas à pas : [developpement.md](developpement.md#5-publier-une-version).

Une étiquette `vX.Y.Z` déclenche un **pipeline réduit** : le commit vient d'être vérifié par le pipeline complet
de `main`, donc lint, analyses statiques, tests, documentation, parcours de bout en bout et charge (k6) ne sont pas
rejoués (règle `.not-tag` de `.gitlab-ci.yml`, vérifiée par `TagPipelineTest`). Restent les jobs qui produisent ou
protègent la livraison : `composer`, l'image et son smoke test, les analyses de sécurité et leur barrière, le rapport, l'archive
`patrimeter-vX.Y.Z` (`release`) et la publication de l'image (`container-publish`).

## Contrôle quotidien

Une planification GitLab (*Build > Pipeline schedules*) lance chaque jour à 6 h, heure de Paris, un
pipeline sur `main` avec la variable `SECURITY_SCAN=1`. Un échec est envoyé par e-mail au propriétaire de la
planification (notifications de GitLab). Les autres jobs s'en excluent par la règle `.not-security-scan` de
`.gitlab-ci.yml` ; une planification sans cette variable lancerait le pipeline complet. Deux tâches (les dépendances,
elles, sont suivies chaque jour par [Renovate](#renovate)) :

1. **Analyses de sécurité** : `composer audit`, `npm audit` et les signatures npm, l'audit OSV.dev des dépendances
   (vulnérabilités et logiciels malveillants), Trivy, Semgrep, Gitleaks, modèles SAST et Secret Detection de GitLab,
   ZAP, Nuclei, puis la barrière de sécurité et le rapport ; Nuclei analyse aussi l'instance déployée
   (`nuclei-production`, `PRODUCTION_URL`) ; les alertes du dépôt GitHub public (secrets, Dependabot) sont relues
   (`github-security`). Une faille publiée dans une dépendance est ainsi signalée même sans nouveau code. **OpenSSF
   Scorecard** y note aussi le projet, comme dans chaque pipeline de `main` ([ci-dessous](#openssf-scorecard)).
2. **Image republiée** : `container-image` reconstruit la **dernière version publiée** (la plus récente étiquette
   `vX.Y.Z`, pas `main`) avec les paquets Debian et PHP du jour ; `container-smoke` la démarre, `trivy-image`
   l'analyse et la barrière de sécurité tranche. Si tout passe, `container-publish` la publie sous
   `vX.Y.Z-AAAAMMJJ-p<ID>` (identifiant du pipeline), puis y fait pointer `vX.Y.Z` et `latest`
   ([étiquettes de l'image](#etiquettes-de-limage)). Un échec des contrôles conserve l’image publique précédente.
   Le job lit la version dans les métadonnées de l’image testée, sans télécharger l’archive de livraison. Sous le
   verrou de publication, il compare les identifiants des reconstructions déjà publiées pour cette version : une
   relance ancienne ne peut pas écraser une image plus récente.

## Activer les publications publiques

Le GitLab et son registre de travail restent privés. Aucun push de branche ordinaire ni pipeline Renovate ne publie.
Avant activation, auditer **tout le contenu du tag**, y compris les fichiers cachés, exemples, hôtes, licences,
images et documents techniques. Le code public contient les fichiers suivis du tag (hors workflows GitHub), pas les
parents Git privés. Les copies destinées au conteneur, au code public et à Pages remplacent le domaine de
l’infrastructure privée par `example.org`. GitHub Issues reçoit les nouveaux tickets ; aucun ticket privé n’est
synchronisé.

1. Utiliser le [dépôt GitHub public](https://github.com/kartzone-org/patrimeter) de l'organisation `kartzone-org`.
   Activer Issues et les signalements privés (*Private vulnerability reporting*). Ne pas activer Renovate sur cette
   copie. Créer un jeton *fine-grained* limité à ce dépôt (*Resource owner* : `kartzone-org` ; `Contents: Read and
   write`). Dans *Settings > Rulesets*, interdire la suppression et la réécriture (*Restrict deletions*, *Block force
   pushes*) de `main`, de `gh-pages` et des étiquettes `v*`, et la modification (*Restrict updates*) de ces
   étiquettes : la publication ne fait qu'avancer les branches et créer l'étiquette. Garder GitHub Actions
   désactivé (*Settings > Actions > General*) : rien ne s'exécute sur GitHub.
2. Créer un jeton *classic* limité à [`write:packages`](https://github.com/settings/tokens/new?scopes=write:packages) :
   GitHub n'en accepte pas d'autre pour les images, publiées sous `ghcr.io/kartzone-org/patrimeter`. Il les crée
   **privées** : à la première publication, `container-publish` s'arrête et donne la page où rendre l'image publique
   (*Change visibility*), une fois pour toutes ; le relancer ensuite.
3. Dans GitLab, protéger `main`, `stable` et les tags `v*`. Restreindre les créations de tags et les déclenchements de
   pipelines aux responsables autorisés. Conserver le registre GitLab privé pour les images intermédiaires.
4. Dans *Settings > CI/CD > Variables*, déclarer les coordonnées et les options ci-dessous comme variables protégées
   (portée `*`). Les jetons sont **masqués, protégés**, sans expansion, avec la portée d’environnement indiquée.

| Variable | Valeur / portée |
|---|---|
| `GITHUB_REPOSITORY` | `kartzone-org/patrimeter` : code et site Pages sur github.com, image sur ghcr.io |
| `PUBLIC_FIRST_VERSION` | premier tag relu pour publication, par exemple `vX.Y.Z` ; aucune ancienne image ne doit sortir |
| `PUBLIC_RELEASE_ENABLED` | `1` après revue du premier tag ; absent ou `0` désactive les publications publiques |
| `GITHUB_PACKAGES_TOKEN` | jeton *classic* de l'image, environnement `public/ghcr` |
| `GITHUB_PUBLISH_TOKEN` | jeton du seul dépôt public, environnement `public/github` |
| `GITHUB_SECURITY_TOKEN` | facultatif : jeton en lecture seule des alertes du dépôt public (secret scanning, Dependabot), portée `*` ([alertes du dépôt public](#alertes-du-depot-public)) |
| `STABLE_RELEASE_ENABLED` | `1` après initialisation de `stable` pour activer les tags correctifs ; Renovate suit `stable` dès qu’elle existe (`baseBranchPatterns` de `renovate.json`) |
| `STABLE_RELEASE_TOKEN` | jeton **de projet GitLab** `write_repository`, environnement `private/stable` ; robot Maintainer autorisé à fusionner une MR vers `stable` et à créer les tags protégés `v*`, sans push direct sur `stable` |

Créer la première version **contenant cette CI** selon la procédure de publication. Après la première publication,
choisir sur GitHub *Settings > Pages > Deploy from a branch > gh-pages > / (root)*. Vérifier l’accès anonyme à la
page d’accueil, aux deux langues, au code et à l’image. Vérifier `patrimeter.fr` dans *Settings > Pages* de
l'organisation (enregistrement DNS TXT, à garder) : un domaine vérifié ne sert qu'aux dépôts du compte qui l'a vérifié.
Configurer `docs.patrimeter.fr` comme domaine personnalisé du dépôt (CNAME DNS vers `kartzone-org.github.io`) et
activer HTTPS. Le site publié conserve son fichier `CNAME` ; la Release
GitHub du tag reprend les notes publiques en français et en anglais. L'image et le code ne forment pas une
transaction : si `github-publish` échoue après `container-publish`, relancer ce seul job du même tag.
Les archives GitLab restent privées.

### Étiquettes de l'image

| Étiquette | Image |
| --- | --- |
| `vX.Y.Z-AAAAMMJJ-p<ID>` | une construction contrôlée, jamais réécrite |
| `vX.Y.Z` | la dernière construction de cette version : celle de l'étiquette git, puis chaque reconstruction du jour |
| `latest` | la dernière construction de la version la plus récente |

Le registre de GitHub ne fige pas les étiquettes : c'est [`ci/publish-image.sh`](../ci/publish-image.sh) qui n'écrit
jamais deux fois une étiquette datée. Une relance réutilise celle de son pipeline et ne pousse que les étiquettes qui ne
pointent pas encore sur son image. Vérifié par
[`tests/deployment/promote-image.sh`](../tests/deployment/promote-image.sh) dans `container-image`.

### Branche stable

Créer `stable` sur le premier tag publié, **sans commits de développement**. Une fusion de dépendances déclenche le
pipeline complet. Le job `stable-patch` compare les audits Composer de production du dernier tag et du candidat. Il ne
prépare une version que si des avis existaient, qu’il n’en reste aucun et que seules les dépendances verrouillées et
leurs mentions de licence ont changé. Le robot écrit `VERSION` et les deux CHANGELOG sur `release/security-vX.Y.Z` et
ouvre une MR vers `stable` avec fusion automatique après les contrôles. Garder « push direct : personne » sur `stable`
et exiger un pipeline réussi avant fusion. Une approbation obligatoire reste à donner ; si la MR est en conflit ou
bloquée, la traiter sur GitLab. Après fusion, le pipeline complet de `stable` vérifie le résultat puis crée le tag
annoté. Le push par jeton de projet (pas `CI_JOB_TOKEN`) déclenche le pipeline du tag. Une erreur d’audit bloque
l’opération. Un correctif nécessitant de modifier les contraintes Composer doit être livré manuellement. Après un
correctif, reporter les changements dans `main` par MR ; à chaque nouvelle version fonctionnelle, réaligner `stable` sur
le nouveau tag livré par avance rapide ou MR contrôlée, jamais sur une `main` non publiée.

Les planifications de [Renovate](#renovate) et du [contrôle quotidien](#controle-quotidien) sont décrites avec eux.
GitLab ne déploie rien sur les installations : voir [Docker](docker.md#5-mettre-a-jour).

## Renovate

[Renovate](https://docs.renovatebot.com/) (job `renovate`, image épinglée par empreinte, configuration
[`renovate.json`](../renovate.json)) ouvre les merge requests de mise à jour des dépendances. Une planification
GitLab le lance **chaque jour** à 3 h, heure de Paris (fini avant le pipeline de sécurité du jour, à 6 h), sur
`main` avec la variable `RENOVATE=1` : seuls ce job et ceux que lisent les badges de `main` (`coverage`, `scorecard`)
tournent dans ce pipeline, les autres s'en excluent par la règle `.not-renovate` (vérifié par `RenovatePipelineTest`).
Renovate ouvre les MR automatiquement ; par défaut, une personne les relit et les fusionne. Seuls les correctifs de
Prettier, Stylelint et markdownlint-cli2 sont fusionnés sans intervention après un pipeline vert. Il suit :

| Quoi | Où | Comment |
|---|---|---|
| Bibliothèques PHP et leurs dépendances | `composer.json`, `composer.lock` | dans les contraintes de `composer.json` (plateforme PHP 8.3, Symfony 7.4 LTS) : le fichier de verrouillage suit ; tout le fichier de verrouillage est rafraîchi chaque jour (dépendances indirectes) |
| Outils Node (tests, lint) | `package.json`, `package-lock.json` | versions mineures et correctifs groupés |
| Images de la CI | variables `*_IMAGE` de `.gitlab-ci.yml` | étiquette et empreinte (`@sha256:…`) |
| Outils de la CI | Composer, k6, Nuclei, vacuum, SonarScanner (`ci/install-*.sh`), OpenSSF Scorecard, Docker Compose, Semgrep, Zensical, Renovate lui-même | version ; l'empreinte SHA-256 du binaire est recalculée par [`ci/renovate-post-upgrade.sh`](../ci/renovate-post-upgrade.sh), qui recalcule aussi les étiquettes des images CI (`CI_PHP_IMAGE`, `CI_E2E_IMAGE`) |
| Image du conteneur | `ARG DEBIAN_IMAGE` de `docker/Dockerfile`, avec l'image Debian de la CI | étiquette et empreinte, en un seul groupe |

Règles ([`renovate.json`](../renovate.json)) :

- versions publiées depuis **au moins 14 jours** ; les registres qui ne donnent pas la date de publication (ECR, ghcr,
  quay) n'ont pas ce délai : la relecture de la MR le remplace ;
- **une MR par groupe** (dépendances PHP, outils Node, images et outils de la CI, image Debian), au plus 4 ouvertes à
  la fois et 2 par heure ; les correctifs autorisés à la fusion automatique ont leur propre groupe. Les versions
  majeures, les rafraîchissements des fichiers de verrouillage et les changements de production ou de publication
  restent à relire et à fusionner manuellement ;
- versions retenues, chacune avec sa raison dans `renovate.json` : celles qui exigent PHP 8.4 (doctrine-bundle 3,
  endroid/qr-code 6.1, jusqu'à la 5.0.0) ;
- messages de commit `build(deps): …` (Conventional Commits) ; une faille connue (base OSV) déclenche une MR sans
  attendre le groupe ni le délai de 14 jours. Pour Composer, OSV cible les dépendances directes ; les indirectes
  relèvent du rafraîchissement du verrou et de l’audit Composer ;
- l'image de l'application elle-même et les paquets Debian et PHP de l'image (dépôt Surý, non épinglés : reconstruits
  le jour) ne sont pas suivis ; Chart.js, copié dans `assets/vendor/`, reste mis à jour à la main.

Le pipeline de chaque MR refait les contrôles rapides ; le pipeline complet de `main`, après la fusion, refait tout
(image, déploiement, parcours, sécurité, charge). Une MR de Renovate ne met pas à jour le CHANGELOG : la version
suivante la mentionne.

Jeton, à créer une fois :

1. *Settings > Access tokens* du projet : jeton « Renovate », rôle **Maintainer** (seuls les Maintainers fusionnent
   dans `main`, branche protégée), portées **api** et **write_repository**, expiration d'un an au plus (à renouveler).
2. *Settings > CI/CD > Variables* : `DEPENDENCY_BOT_TOKEN` = ce jeton, **masquée** et **protégée** (la planification
   tourne sur `main`, branche protégée).
   Aucun jeton GitHub : l'image `-full` de Renovate contient déjà Node, PHP et Composer, qui mettent à jour
   `package-lock.json` et `composer.lock` sans rien télécharger depuis GitHub ; les notes de version ne sont donc pas
   récupérées (`fetchChangeLogs` à `off`).
3. *Build > Pipeline schedules* : planification « Renovate », `0 3 * * *`, fuseau Europe/Paris, branche `main`,
   variable `RENOVATE=1`. Pour le lancer à la main : *Run pipeline* sur `main` avec `RENOVATE=1`.

## OpenSSF Scorecard

[Badge interne du dernier pipeline de main](https://gitlab.example.org/kartzone/patrimeter/-/jobs/artifacts/main/raw/scorecard/badge.svg?job=scorecard).

Le job `scorecard` ([`ci/scorecard.py`](../ci/scorecard.py)) note les pratiques de sécurité du projet avec
[OpenSSF Scorecard](https://scorecard.dev/) : protection des branches, revue de code, tests en CI, outil de mise à
jour des dépendances, épinglage des dépendances, politique de sécurité, publications signées, vulnérabilités connues…
Il tourne dans **chaque pipeline de `main`**, ceux du jour compris (sécurité et Renovate) : GitLab sert le badge
depuis le dernier pipeline réussi de `main`. Il ne bloque jamais (`allow_failure`).
Scorecard est téléchargé depuis ses publications GitHub, à la version `SCORECARD_VERSION`, et vérifié par son empreinte
`SCORECARD_SHA256` (`.gitlab-ci.yml`).

Le dépôt étant privé, Scorecard lit GitLab avec un jeton en **lecture seule**, à créer une fois :

1. *Settings > Access tokens* du projet : jeton « OpenSSF Scorecard », rôle **Maintainer** (pour lire la protection
   des branches et les règles d'approbation), portées **read_api** et **read_repository** seulement (aucune écriture
   possible), expiration d'un an au plus (à renouveler).
2. *Settings > CI/CD > Variables* : `SCORECARD_TOKEN` = ce jeton, **masquée** et **protégée**.

Résultats dans les artefacts du job (`scorecard/scorecard.txt`, `scorecard.json`) et dans le **badge** du README :
`scorecard/badge.svg` du dernier pipeline réussi de `main`, servi par GitLab aux membres du projet. Sans
`SCORECARD_TOKEN`, le badge affiche « non mesuré ». Sur une instance GitLab auto-hébergée, certaines vérifications ne
s'appliquent pas (SAST, Dangerous-Workflow, Token-Permissions sont propres à GitHub) : elles comptent pour « - 1 » et
n'entrent pas dans la note. Scorecard 5.7 ne sait pas chercher les vulnérabilités d'un dépôt GitLab
([ossf/scorecard#5489](https://github.com/ossf/scorecard/issues/5489)) : le script relit alors ce contrôle sur le code
extrait (`--local`) et recalcule la note avec les poids de Scorecard (testé hors ligne par
[`tests/deployment/scorecard.py`](../tests/deployment/scorecard.py)).

Ce qui retient la note, et ce qui la fait monter :

| Contrôle | Ce que Scorecard regarde |
|---|---|
| Maintained | 0 tant que le projet GitLab a moins de 90 jours (jusqu'au 5 février 2027), puis l'activité des 90 derniers jours |
| Code-Review | les MR approuvées sur GitLab (bouton **Approuver**) par quelqu'un d'autre que leur auteur |
| Branch-Protection | plafonné à 4 : les approbations obligatoires et les propriétaires de code ne sont pas dans GitLab gratuit |
| CII-Best-Practices | une inscription sur [bestpractices.dev](https://www.bestpractices.dev/fr), questionnaire à remplir |
| Fuzzing | un test par propriétés (fast-check) dans un fichier `.js` : `tests/js/amount.property.test.js`, à ne pas renommer en `.mjs` |
| Vulnerabilities | toute dépendance verrouillée qui porte une faille connue, outils de développement compris |

## SonarQube

Le job `sonarqube` envoie le code à [SonarQube](https://www.sonarsource.com/products/sonarqube/) et attend son verdict
(`sonar.qualitygate.wait`) : il échoue si la **barrière de qualité** du serveur n'est pas franchie (« Sonar way » :
aucun nouveau problème, 80 % de couverture et au plus 3 % de duplication du nouveau code, points sensibles de sécurité
tous revus). Le nouveau code part de la version en cours (`sonar.projectVersion`, lue dans `VERSION`).

- **Configuration** : [`sonar-project.properties`](../sonar-project.properties) (code analysé, tests, exclusions).
  La couverture est celle du PHP, mesurée par le job `coverage` (`var/coverage/clover.xml`) ; le JavaScript du
  navigateur est analysé, mais couvert par les parcours Playwright, qui ne donnent pas de couverture par ligne : il
  sort du calcul, comme les gabarits, les migrations et les points d'entrée.
- **Scanner** : SonarScanner CLI ([`ci/install-sonar-scanner.sh`](../ci/install-sonar-scanner.sh)), téléchargé chez
  SonarSource, version et empreinte figées, Java fourni ; Renovate le met à jour.
- **Quand** : dans chaque pipeline de `main` et dans les pipelines complets (`FULL_PIPELINE=1`) ; sur une branche, à
  la demande, avec `SONARQUBE=1`. Jamais dans une merge request : l'édition Community ne garde qu'une branche, celle
  de `main`, qu'une analyse de merge request remplacerait.
- **Serveur et jeton**, à créer une fois : sur SonarQube, un jeton d'analyse du projet `patrimeter` ; dans *Settings >
  CI/CD > Variables* du projet GitLab, `SONAR_HOST_URL` (adresse du serveur) et `SONAR_TOKEN` (ce jeton, **masquée**).
  Le scanner lit le jeton dans l'environnement : il n'apparaît dans aucune commande ni aucun fichier.
- **Échec** : le scanner n'affiche que le verdict et un lien vers le serveur, qui demande un compte ;
  [`ci/sonar-report.sh`](../ci/sonar-report.sh) écrit alors dans le journal du job les conditions non remplies et
  les problèmes du nouveau code (fichier, ligne, règle, message), avec le même jeton, lu dans l'environnement ; puis
  les points sensibles de sécurité à revoir, ou le refus du serveur si le jeton d'analyse ne peut pas les lire.

Vérifié par `SonarQubeJobTest`.

## Documentation d'utilisation

Site Zensical bilingue publié sur GitHub Pages depuis les étiquettes protégées, après validation de l’image.

- Deux sites jumeaux aux mêmes chemins : `fr/` (`zensical.toml`, pages dans `documentation/fr/`) et `en/`
  (`zensical.en.toml`, pages dans `documentation/en/`) ; leur sélecteur de langue reste sur la même page.
- La racine (`documentation/racine/`) ouvre la langue du navigateur, comme l'application, et ses redirections
  (pages de redirection statiques) mènent les adresses d'avant la 2.7.0 au site français.
- Construction en mode strict (`documentation/build.sh`) : un lien ou une ancre cassés, ou une image absente, la
  font échouer. Les captures viennent du job `captures`. Dans le pipeline complet, le job `documentation` les attend
  et construit avec elles : une capture citée mais absente fait échouer avant toute version. Sans elles (merge
  requests, `make docs`), `CAPTURE_PLACEHOLDERS=1` met une image vide à la place de chaque capture citée ; la
  publication exige les vraies.
- **Couleurs et titres de patrimeter.fr** : une seule feuille de style, `documentation/theme.css`, copiée dans les deux
  sites par `prepare.sh`. Elle ne règle que les variables prévues par Zensical (`extra_css`, palette `custom`) : rien
  d'autre n'est redéfini. Contrastes vérifiés dans les deux thèmes par `ColorAccessibilityTest`.
- **Version du raccourci GitHub** : Zensical la demande une fois, puis la garde pendant toute la vie de l'onglet. Un petit
  script, `documentation/github.js`, chargé dans l'en-tête par `documentation/overrides/main.html`, la fait redemander
  au bout d'une heure (`tests/js/documentation.test.mjs`).
- **Markdown vérifié** dans le pipeline rapide (job `js-css-lint`, `make js`) : markdownlint
  ([`.markdownlint-cli2.jsonc`](../.markdownlint-cli2.jsonc)) sur les fichiers suivis du dépôt, `docs/` et
  `documentation/`, réglé pour Zensical (listes imbriquées à 4 espaces, encadrés et onglets, tableaux compacts,
  lignes de 120 caractères hors tableaux et code) ; `DocumentationLinksTest` vérifie les fichiers liés et les ancres
  des pages du site avec la règle de Zensical (sans accents ni ponctuation), y compris entre `documentation/` et
  `docs/`.

| Job | Pipeline | Rôle |
|---|---|---|
| `documentation` | tous (sauf sécurité quotidienne) | construit les deux sites, pour vérifier qu'ils se construisent ; avec les vraies captures dans le pipeline complet |
| `captures` | complet et tag public | captures d'écran de l'application réelle, dans chaque langue, données de démonstration (`playwright.captures.config.mjs`) |
| `github-publish` | tag public | publie atomiquement le code, le tag et les sites avec captures sur GitHub ; joint à la Release l'archive, son empreinte, `compose.yaml` et `patrimeter.env.example`, puis la publie |

Les procédures d'exploitation (`docs/X.md` et leur traduction `docs/X.en.md`), le CHANGELOG, SECURITY.md et la
référence de l'API (générée depuis `docs/openapi.yaml` et `docs/openapi.en.yaml`) sont repris dans chaque site à la
construction (`documentation/prepare.sh`) : une seule source. Les pages techniques en français seulement (liste
`french_only`, dont celle-ci) restent dans le site français, et le site anglais y renvoie. En local : `make docs`
(Zensical installé par `pip install zensical`, images vides à la place des captures absentes), sites dans
`documentation/site/`.
