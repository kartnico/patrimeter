# Architecture

Patrimeter est une application Symfony 7.4 LTS rendue côté serveur (gabarits Twig), avec une base
SQLite et un JavaScript d'amélioration progressive : chaque écran fonctionne sans JavaScript, qui
n'ajoute que du confort (sélecteur de mois, graphique, confirmations).

## Choix techniques

Toutes les briques, avec les alternatives envisagées et la raison de chaque choix :
[choix-techniques.md](choix-techniques.md).

## Couches

```mermaid
flowchart LR
    Browser[Navigateur] -->|HTTPS, par un proxy inverse ou par Patrimeter| Nginx[nginx]
    Nginx -->|fichiers de public/| Browser
    Nginx -->|FastCGI| Kernel[Symfony : public/index.php]
    Kernel --> Security[Security : pare-feu, second facteur, CSRF, expiration, en-têtes]
    Security --> Controller[Controller]
    Controller --> CurrentUser[CurrentUser : propriétaire connecté]
    Controller --> Application[Application : Calendar, Registration]
    Controller --> Persistence[Infrastructure/Persistence : dépôts DBAL, filtrés par propriétaire]
    Controller --> Domain[Domain : calculs purs]
    Persistence --> SQLite[(var/patrimeter.sqlite)]
    Controller --> Twig[Twig : gabarits, pyramide SVG]
```

- **`src/Domain/`** : calculs purs, sans dépendance à Symfony ni à la base. `Money` (saisie et
  affichage français des montants), `Month`, `Valuation` (report du dernier solde connu, recherche
  dichotomique), `NetWorthCalculator` (patrimoine net par niveau). `Budget/` : budget du foyer (`BudgetOverview`
  calcule les totaux, la règle 50/30/20 et ce qui reste à chacun ; `JointAccount` partage le compte commun ;
  `PrecautionCoverage` et `SavingsTrack` le rapprochent du patrimoine du mois ; `BudgetBook` garde un budget complet
  en mémoire et réunit ceux des membres d'un compte famille ; `Reorder` change l'ordre des catégories et des postes).
  `Goal/` : objectifs d'épargne (`SavingsGoal`, `GoalProgress` : effort nécessaire, rythme des six derniers mois,
  statut, mois projeté ; `GoalOutlook` : de quoi la cible sera faite à la date visée ; `GoalBook` les calcule tous à
  partir des relevés et du budget lus une seule fois). `Game/` : défis (`Challenge` : seuils des étoiles,
  `HabitPyramid`, `Streak` : mois saisis de suite, `StarAction` : ce qui rapproche d'une étoile). `Trend` : tendances
  sur 3, 6 et 12 mois. `PyramidAdvice` tire les recommandations du tableau de bord de la pyramide du mois.
- **`src/Application/`** : services applicatifs. `Calendar` fournit la date du jour, le mois courant et les horodatages
  UTC, à partir de l'horloge injectée (figée dans les tests). `Registration` gère l'inscription et la confirmation de
  l'adresse e-mail, `PasswordReset` le mot de passe oublié, `PropertyPortfolio` les biens et leur valeur nette,
  `PortfolioService` les lectures et écritures communes à l'API et au MCP (`Mcp/` : outils MCP), `Budget/` le budget du
  foyer lu avec le patrimoine du même mois (`HouseholdBudget`), `Transfer/` l'export et l'import des données
  (`ExportReader` lit un fichier en mémoire, sans base), `Carbure/` les dépenses réelles lues dans Carbure
  (`CarbureBudget`, client MCP `Infrastructure\Carbure\CarbureClient`), `Family/` le compte famille (`FamilyPortfolio` :
  membres importés, périmètres famille, membre ou ce compte, portefeuille et budget réunis), `Goals/` les objectifs
  d'épargne (`SavingsGoals` : création, modification, suivi), `Game/` les défis (`Game` mesure le mois et garde les
  meilleures étoiles, `GameView` prépare la page, `NextStar` choisit la prochaine étoile à viser), `Demo/` le mode
  démonstration (`DemoAccounts`, `DemoPortfolio` : données d'exemple), `Reminder/` le rappel de saisie par e-mail
  (`EntryReminders`), `Supervision/` l'état servi à la supervision, `Simulation/` la page Simulation et la saisie des
  scénarios (`IncomeSimulation` : situation du foyer tirée du budget et du patrimoine du mois, scénarios prêts et
  enregistrés ; `ScenarioForm` : réglages lus dans le corps d'un formulaire POST, jamais dans l'adresse). Le calcul,
  pur, est dans `Domain/Simulation/` : `IncomeLossSimulator` projette 36 mois, puise dans les réserves par ordre de
  disponibilité et en tire le statut, les pistes et le plan.
- **`src/Infrastructure/Persistence/`** : seul endroit où l'on écrit du SQL (règle PHPStan
  `NoSqlOutsidePersistenceRule`), toujours en requêtes préparées. `Row` convertit les valeurs
  SQLite en types PHP stricts. Les dépôts de données patrimoniales exigent le propriétaire à
  chaque appel. Ce qu'une page lit et déchiffre plusieurs fois (comptes, soldes, budget) l'est une seule fois par
  requête (`ReadMemory`) ; toute écriture vide cette mémoire (`ForgetOnWrite`).
- **`src/Infrastructure/Mail/`** : envoi des e-mails (`AccountMailer`) et construction du
  transport SMTP. **`src/Infrastructure/Supervision/`** : témoins des tâches de fond (`var/supervision/`).
- **`src/Security/`** : utilisateurs (`User`, `UserProvider`), connexion par e-mail et mot de
  passe (`PasswordLoginAuthenticator`), second facteur (`TwoFactor/` : enrôlement TOTP, codes de
  secours, redirections), propriétaire de la requête (`CurrentUser`) et `OwnedResourceVoter`,
  secrets protégés par la clé serveur (`AuthSecrets`), jetons à usage unique, journal
  (`AuthJournal`), confirmation d'identité (`Reauthentication`), limitation des tentatives
  (`Throttle/`), expiration de session, vérification centralisée du jeton CSRF de tous les POST ;
  `Api/` : jetons porteurs, serveur d'autorisation OAuth, débit par jeton ; `WebAuthn/`, `Vault/` ; sessions ouvertes
  (`UserSessions`) ; restrictions des comptes de démonstration (`DemoGuard`).
- **`src/Security/Admin/`** : compte d'administration distinct des utilisateurs (`AdminUser`, `AdminProvider`, pare-feu
  `admin`), code d'installation et TOTP (`AdminAccounts`), connexion en une étape (`AdminLoginAuthenticator`), sessions
  courtes (`AdminSessionSubscriber`), journal (`AdminJournal`) ; tables `admin_account`, `admin_setup_code`,
  `admin_journal`. Utilisateurs gérés par `Application/Admin/UserAdministration`.
- **`src/Application/Settings/`** : réglages modifiables dans l'administration (`InstanceSettings`, table chiffrée
  `instance_settings`), lus par `%env(setting:NOM)%` (`SettingEnvVarProcessor`) ; le transport des e-mails
  (`SettingsMailerTransport`) et les alertes critiques (`AlertMailHandler`) les lisent au moment de l'envoi.
- **`src/Http/`** : en-têtes de sécurité de toutes les réponses (`SecurityHeadersSubscriber`), lecture des
  rapports de violation de la CSP (`CspReports`), adresses absolues des e-mails (`PublicUrl`, construites
  depuis `DEFAULT_URI`), visite guidée de la démonstration (`DemoTour`).
- **`src/Application/Form/`** et **`src/Application/Payload/`** : formulaires des pages et corps des requêtes
  de l'API, validés par Symfony Validator ; règles métier qui dépendent de la base dans les services.
- **`src/Application/Maintenance/`** : tâches planifiées (Symfony Scheduler), consommées par le service
  `patrimeter-scheduler`.
- **`src/Command/`** : administration des comptes (`app:user:create`, `app:user:list`, `app:user:set-password`,
  `app:user:reset-2fa`, `app:user:rotate-key`), rotation de `AUTH_SECRET_KEY` (`app:auth-secrets:rotate`),
  alerte d'un service en échec (`app:alert`).
- **`src/Controller/`** : contrôleurs minces, un par écran ; ils lisent la requête, appellent le
  domaine et les dépôts, et rendent un gabarit.
- **`src/Subscription/`** : mode abonnement ([documentation](abonnement.md)), éteint par défaut : réglages et clé d'activation
  (`SubscriptionMode`, `ActivationKey`), appels à Stripe (`StripeClient`) et ses deux pages (`PaymentPage`,
  `CustomerPortal`), état de chacun (`Subscriptions`) et accès qui en découle (`SubscriptionGate`, après
  `AccountGateSubscriber`). Pas de webhook : l'état est relu chez Stripe sur la page de l'abonnement, par une tâche
  planifiée et, si elle ne tourne pas, au premier retour de l'utilisateur après la fin de la période payée. Résilier et
  renoncer au contrat se font ici (`ContractController`), pas sur le portail de Stripe : la demande compte tout de suite
  (`EndingRequest`), puis est répétée à Stripe jusqu'à sa réponse. `ContractMails` envoie les e-mails que le code de la
  consommation demande, `Domain\WithdrawalPeriod` compte le délai de rétractation.
- **`src/Twig/`** : dessins SVG faits sur le serveur, sans bibliothèque ni style en ligne : pyramide (`PyramidSvg`),
  courbe du patrimoine (`WealthCurveSvg`, points préparés par `Http\HistoryChart` ; `curve.js` lit les chiffres du mois
  pointé), flux du budget et d'un objectif (`BudgetSankeySvg`, `GoalFlowSvg`, sur le dessin commun `Flow\FlowDiagram`),
  jauge de l'épargne de précaution (`PrecautionGaugeSvg`), projection à long terme (`ProjectionSvg`), réserves et bandes
  des scénarios de la simulation (`SimulationSvg`), QR code du TOTP (`QrCodeSvg`) et icônes (`Icons`). La courbe, les
  graphiques de la simulation et les flux sont dessinés deux fois, pour un ordinateur et pour un téléphone
  (`ChartFrame`, `Flow\FlowFrame`). Objectifs (`GoalVisuals` : flux, `GoalAdvice` : ce qu'il y a à faire,
  `GoalFigures` : détail du calcul, données de la courbe tracée par Chart.js, chargé à l'ouverture du détail), données
  du sélecteur de mois (`MonthPicker`), formats de la langue (`AppExtension`), navigation (`NavigationExtension` ;
  `EntryDueExtension` met en évidence la saisie du mois non faite), défis (`GameExtension`, médailles `MedalSvg`),
  démonstration et visite guidée (`DemoExtension`), version en pied de page (`VersionExtension`) et lien vers la
  documentation (`DocumentationExtension`). Le périmètre d'un compte famille est retenu en session
  (`Http\PerimeterSelection`).

## Cycle d'une requête

1. nginx sert directement les fichiers de `public/` (assets compilés, favicon) ; tout le reste va
   au contrôleur frontal.
2. Le routeur associe l'adresse à un contrôleur (attributs `#[Route]`).
3. `SessionIdleTimeoutSubscriber` (avant le pare-feu) vide une session inactive depuis plus de
   30 minutes ou ouverte depuis plus de 12 heures.
4. Le pare-feu recharge l'utilisateur depuis la base (la session prend fin si son mot de passe ou
   son tampon de session a changé), puis exige d'être connecté, sauf pour la connexion,
   l'inscription et le thème. La supervision (`/sante`) et les rapports de la CSP (`/csp/rapport`) sont hors
   pare-feu, sans session ; l'API et le MCP ont leur propre pare-feu, à jeton porteur (authentificateur
   `access_token` de Symfony). Entre le mot de passe et le code, seul le formulaire du code est accessible
   (scheb/2fa-bundle).
5. `CsrfProtectionSubscriber` refuse tout POST sans jeton valide, avant le contrôleur : retour à la page du formulaire
   avec un message (même adresse en GET, ou page nommée par `_csrf_return` sur la route), sinon une erreur 400.
6. `AccountGateSubscriber` impose les étapes manquantes : configurer le TOTP, déverrouiller les
   données, noter la clé de récupération. Pour un compte de démonstration (`DEMO_MODE`), `DemoGuard` le remplace :
   seules les actions du patrimoine, de la saisie, des comptes, des biens, du budget et de l'export passent, les autres
   pages se voient sans rien pouvoir y faire, les écritures sont limitées, et le compte expiré est supprimé. Sa visite
   guidée (`Http\DemoTour`) garde l'étape en cours dans la session et s'affiche dans `base.html.twig` sur la page de
   cette étape.
7. Le contrôleur obtient le propriétaire auprès de `CurrentUser` (qui refuse toute
   authentification incomplète) et le passe aux dépôts ; `SecurityHeadersSubscriber` ajoute la
   CSP et les autres en-têtes à la réponse.

**API et MCP** : un service désactivé (`API_ENABLED`, `MCP_ENABLED`) répond 404 avant le routage et le pare-feu
(`Http\ApiAvailabilitySubscriber`). Tous les contrôles propres à ces services (disponibilité, origine des requêtes
MCP, débit par jeton, destinataire du jeton, format des erreurs) demandent à `Http\ApiService` à quel service une
requête s'adresse : après le routage, la route résolue décide ; avant lui, le chemin décodé comme le décodent le
routeur et les pare-feu (`/%6Dcp` est `/mcp`). Une requête n'est donc jamais routée vers un service et contrôlée
comme un autre (`RouteServiceTest`, pour toutes les routes et leurs adresses encodées). Un jeton présenté à une route
qui n'est ni l'API ni le MCP n'ouvre rien. Les corps de requête de l'API sont lus et validés par
`#[MapRequestPayload]` et les contraintes de Symfony.

Parcours d'authentification détaillés (diagrammes) : [auth-flows.md](auth-flows.md).

## Utilisateurs et cloisonnement

Barrières successives, chacune vérifiée par des tests :

1. **Dépôts** : chaque méthode d'`AccountRepository` et de `StatementRepository` exige le
   propriétaire et chaque requête filtre sur `user_id` (test d'architecture
   `OwnedDataQueriesTest`) ; le compte d'un autre utilisateur est introuvable (404).
2. **Voter** : `OwnedResourceVoter` revérifie le propriétaire de chaque compte lu.
3. **SQL confiné** aux dépôts : la règle PHPStan `NoSqlOutsidePersistenceRule` refuse toute
   requête ailleurs dans `src/`.
4. **Base** : `statements (account_id, user_id)` référence `accounts (id, user_id)` : un relevé
   ne peut pas pointer vers le compte d'un autre utilisateur.
5. **Robots de test** : `AccessControlTest` parcourt toutes les routes (anonyme, code en
   attente, TOTP non configuré) ; `IsolationTest` les parcourt avec les identifiants d'un autre
   utilisateur, en lecture et en écriture. `RouteCatalog` classe chaque route : une route non
   classée fait échouer les tests.

**Chiffrement** : chaque donnée est aussi chiffrée avec la clé de son propriétaire et liée à sa ligne : une ligne
déplacée vers un autre compte ne se déchiffre pas ([encryption.md](encryption.md)).

## Thème clair / sombre

- Les couleurs sont des variables CSS. Le jeu sombre s'applique si le système est en sombre et
  que l'utilisateur n'a pas choisi le clair, ou s'il a choisi le sombre (`data-theme="dark"`).
- Le choix est stocké dans le cookie `patrimeter_theme` (`light` ou `dark`, un an). Le serveur
  le relit (`ThemePreference`) et écrit `data-theme` dans la balise `<html>` : la page s'affiche
  dès le départ dans le bon thème, sans script inline.
- Le bouton de l'en-tête est un formulaire (`POST /theme`, `ThemeController`, accessible sans
  connexion, adresse de retour limitée aux chemins internes par `InternalPath`). `app.js`
  l'intercepte pour basculer sans rechargement et prévient le graphique de se redessiner.
- Encadrés (messages `.flash`, repères `.advice`, avertissements) : couleurs des admonitions
  de Material for MkDocs (`--adm-note`, `--adm-success`, `--adm-warning`, `--adm-danger`) pour le filet et l'icône,
  leur teinte à 10 % rendue opaque (`-soft`) sous le titre ; le texte garde `--text`. Les textes et graphiques
  d'avertissement hors encadré prennent `--warning` (l'orange assombri pour un contraste de 4,5:1) ; les soldes reportés,
  `--carried`, restent neutres.

## Apparence

- **Une seule apparence**, sans réglage : la couleur forêt et la densité confortable pour tous ; la balise
  `theme-color` prend la teinte claire de la couleur forêt.
- **Un seul design** (« Pouce ») : cibles de 44 à
  52 pixels, sans ombres, texte secondaire renforcé (`--muted` = `--muted-strong`), et sur un téléphone une barre de
  quatre entrées avec la saisie au centre, le menu « Plus » et des menus ouverts depuis le bas de l'écran. Le titre `h2`
  d'une carte (`.card`) ou d'une feuille (`.sheet`) commence par un trait de `--primary` (« Title of a block » dans
  `app.css`), sauf un titre masqué, précédé d'une pastille de niveau ou replié dans un `<summary>`. Les règles du
  téléphone sont à la fin d'`app.css` (« Phone ergonomics »). `tests/e2e/layout.spec.mjs` vérifie qu'aucune page
  n'est plus large que l'écran, de 390 à 1 500 pixels, et la barre du téléphone.
- La couleur forêt a trois variables par thème (`--accent-forest`, `--accent-forest-text`, `--accent-forest-soft`) et
  une teinte de survol des liens (`--accent-forest-hover`) ; `--primary`, `--primary-text`, `--primary-soft` et
  `--primary-hover` y renvoient. Le thème sombre ne redéfinit que les `--accent-*`. `ColorAccessibilityTest` vérifie les
  contrastes dans les deux thèmes.
- La densité tient dans quelques variables (`--block-gap`, `--card-padding`, `--control-height`, `--row-padding`,
  `--cell-padding`, `--line-height`).
- **Barre latérale** sur ordinateur, à partir de 1 024 pixels : la barre du haut d'une page connectée devient une
  colonne, en CSS seul (`grid-template`, sélecteur `:has(> .topbar)` : le rapport, sans barre, garde toute la
  largeur). Le contenu prend la largeur de sa colonne (`width: 100%`) : avec ses marges automatiques, il prendrait
  celle de son bloc le plus large, et un bloc qui défile dans son cadre (un grand tableau) élargirait la page.
- **Micro-animations** : toutes dans un bloc `@media (prefers-reduced-motion: no-preference)` d'`app.css`, ce que
  vérifie `MotionTest` ; les tests de bout en bout et les captures demandent la réduction des animations.
- **Icônes** : un seul jeu (`Twig\Icons`, fonction Twig `icon()`), des tracés SVG sur une grille de 24 unités avec le
  même trait arrondi (règle `.icon`) ; un nom inconnu lève une exception, que les tests des pages révèlent.

## Langues

- Interface en français (langue source) et en anglais, avec le composant Translation de Symfony. Les clés sont les
  textes français : la page reste lisible si une traduction manque, et `TranslationCompletenessTest` refuse qu'il en
  manque une. Fichiers : `translations/messages.en.yaml`, `validators.en.yaml` (messages des contraintes),
  `levels.en.yaml` et `account_types.en.yaml` (libellés venus de la base et du domaine).
- Langue d'une requête : celle choisie (cookie `patrimeter_locale`, lu par `LocaleSubscriber` avant le
  `LocaleListener` de Symfony), sinon la préférée du navigateur parmi `enabled_locales` (`fr`, `en`), sinon le
  français. Le bouton à côté du thème affiche la langue en cours et ouvre un menu (`<details>`, utilisable sans
  JavaScript ; `app.js` le ferme au clic à côté ou avec Échap) dont chaque langue est un bouton de formulaire
  (`POST /langue`, `LocaleController`, accessible sans connexion).
- Noms que Patrimeter écrit lui-même dans les données (budget suggéré, premiers comptes, comptes ajoutés sans nom avec
  `NewAccountNames`, exemples de la démonstration) : enregistrés dans la langue du jour, ils suivent celle que l'on
  choisit ensuite (`GivenNames`, appelé par `LocaleController`). Les noms saisis par l'utilisateur ne changent jamais.
- « de » s'élide devant une voyelle (« d’Emma », « d’octobre ») : une phrase prend le complément entier, `%of_name%`
  (`OfName`, filtre `name_of`) ou `%of_month%` (`Month::ofLabel()`, filtre `month_of`), jamais « de %name% ».
- Une ligne ne commence jamais par une ponctuation : les textes gardent des espaces ordinaires, et le traducteur met les
  espaces insécables du français (`Translation\FrenchSpacing`), sans toucher aux mots de l'utilisateur.
- Textes construits en PHP : `t()` (TranslatableMessage), et `Http\Sentences` pour une suite de phrases (« Trop de
  tentatives. » puis le délai) ; ils se traduisent à l'affichage, messages flash compris. Formats des montants, des
  pourcentages, des dates et des mois selon la langue (`Money`, `Month`, filtres de `AppExtension`).
- Les e-mails partent après la réponse : `AccountMailer` fixe leur langue (`TemplatedEmail::locale`) et traduit le
  sujet au moment de l'appel.
- Hors interface : messages de l'API et du service MCP, commandes de la console, journaux et documentation restent en
  français.

## Données

Schéma : [`migrations/`](../migrations/).

| Table | Contenu |
|---|---|
| `levels` | les six niveaux de la pyramide (référentiel) |
| `account_types` | les types de comptes prédéfinis, avec niveau et nature par défaut |
| `users` | utilisateurs : e-mail, empreinte Argon2id, confirmation, secret TOTP chiffré, tampon de session |
| `backup_codes` | empreintes HMAC des codes de secours, date d'utilisation |
| `one_time_tokens` | jetons envoyés par e-mail : sélecteur, empreinte SHA-256 du vérificateur, expiration |
| `auth_events` | journal des connexions et actions de sécurité (180 jours) |
| `user_sessions` | sessions ouvertes : adresse IP, navigateur, début, dernière activité, déconnexion (12 h après la dernière activité) |
| `savings_goals` | objectifs d'épargne chiffrés ; leur suivi (`Domain\Goal\GoalProgress`) se calcule des relevés |
| `custom_indicators` | indicateurs personnalisés chiffrés ; leurs valeurs (`Domain\Indicator\CustomIndicator`) se calculent des relevés |
| `entry_reminders` | rappel de saisie choisi par l'utilisateur (rythme, heure, langue, dernier envoi) ; envoyé par les tâches planifiées |
| `subscriptions` | mode abonnement : état de l'accès de chacun et identifiants Stripe, relus chez Stripe ; date du contrat, e-mails obligatoires partis, résiliation ou rétractation demandée |
| `demo_accounts` | comptes de démonstration (`DEMO_MODE`) et leur fin : supprimés avec leurs données à la déconnexion ou une fois expirés |
| `key_envelopes` | enveloppes de la clé de données (mot de passe, passkey, clé de récupération) |
| `webauthn_credentials` | passkeys et clés de sécurité : clé publique, compteur, usage |
| `accounts` | comptes et crédits d'un utilisateur, chiffrés (nom, type, niveau, nature, ouverture, clôture, bien lié) |
| `statements` | un relevé chiffré par compte et par mois ; suppression en cascade avec le compte |
| `ownership_shares` | quotes-parts chiffrées d'un bien, par mois d'effet |
| `budget_households`, `budget_categories`, `budget_lines`, `budget_months` | budget du foyer, chiffré : foyer, catégories, postes, montants de chaque mois |
| `carbure_links` | lien de chaque utilisateur avec son instance Carbure, chiffré : adresse, jeton, correspondance des catégories |
| `family_members` | compte famille, chiffré : nom de chaque membre et contenu de son dernier fichier d'export importé |
| `oauth_clients`, `oauth_codes`, `api_grants`, `api_tokens` | clients, codes, autorisations et jetons de l'API et de MCP |
| `cache_items` | cache de sécurité (Symfony) : compteurs des limiteurs, codes TOTP déjà utilisés |

Détail des colonnes et des contraintes : [data-model.md](data-model.md).

## Bonnes pratiques de Symfony et de PHP

État au 10/11/2026 au regard des [bonnes pratiques](https://symfony.com/doc/7.4/best_practices.html) et
des [recommandations de performance](https://symfony.com/doc/7.4/performance.html) de Symfony 7.4. Un
écart y est assumé et justifié, ou bien prévu.

| Pratique | État |
|---|---|
| Structure de répertoires par défaut | Suivie. Espace de noms `Patrimeter\` au lieu de `App\` (simple exemple dans la documentation), sous-dossiers `Domain/`, `Application/`, `Infrastructure/` |
| Variables d'environnement pour l'infrastructure | Suivie (`.env`, `.env.local`, [.env.example](../.env.example)) |
| Coffre de secrets de Symfony | **Écart assumé** : chaque installation produit ses propres secrets, qui restent dans `.env.local` hors du dépôt (contrainte du projet) ; un coffre chiffré versionné n'apporte rien à une application auto-hébergée |
| Paramètres courts préfixés `app.`, constantes pour ce qui change rarement | Suivie |
| Pas de bundle pour le code de l'application, injection automatique, services privés, configuration YAML minimale | Suivie : réglages à côté du code par attributs (`#[Autowire]`, `#[AsAlias]`, `#[AsMiddleware]`…), YAML seulement pour les classes tierces ; services publics en test seulement |
| Correspondance Doctrine par attributs | Sans objet : DBAL seul, pas d'ORM (SQL explicite, chiffrement par ligne) |
| Contrôleurs qui étendent `AbstractController`, injection des services | Suivie, API comprise |
| Routes, sécurité par attributs | Routes par attributs ; accès par `access_control` (règles par préfixe d'URL) et voters (`OwnedResourceVoter`) |
| Gabarits en snake_case, fragments préfixés par `_` | Suivie ; seules exceptions, les variables imposées par scheb/2fa-bundle (`authCodeParameterName`…) |
| **Formulaires en classes PHP (composant Form)** | **Écart** : formulaires HTML écrits dans les gabarits, données validées par le Validator de Symfony (`Application/Form/`), jeton CSRF vérifié de façon centralisée. Migration vers le composant Form à décider |
| Traductions XLIFF et clés de traduction | **Écart assumé** : catalogues YAML, et texte français comme clé (lisible dans les gabarits, page lisible si une traduction manque) ; complétude vérifiée par un test |
| Un seul pare-feu | Pare-feu `main` pour le site ; `api` à part, car l'authentification y est distincte (jetons porteurs, sans session), cas prévu par la règle ; points d'accès publics du serveur d'autorisation OAuth hors pare-feu (`oauth_endpoints`) |
| Hacheur `auto` | **Écart assumé** : Argon2id explicite (`auto` choisit aujourd'hui bcrypt), recommandé par l'OWASP et déjà utilisé pour dériver les clés de chiffrement |
| Voters pour les autorisations fines | Suivie |
| AssetMapper | Suivie, sans importmap (CSP) |
| Tests de fumée de toutes les URL, URL écrites en dur dans les tests | Suivie (`tests/Support/RouteCatalog.php`, robots d'accès et de cloisonnement) |
| Aucune dépréciation | Suivie : PHPUnit échoue sur toute dépréciation, notice ou avertissement, celles de Symfony et de Doctrine comprises (configuration de la recette de Symfony, en plus strict) ; `tools/container-deprecations.sh` (CI) refuse celles que signale la compilation du conteneur, dont les signatures à changer pour Symfony 8. Seule exception justifiée : `SqlOnlySchemaDiffProvider` implémente une interface interne de Doctrine Migrations |
| Conteneur en un seul fichier (`.container.dumper.inline_factories`) | Suivie |
| OPcache : mémoire, dates non vérifiées | Suivie ([php-fpm/patrimeter-opcache.ini](php-fpm/patrimeter-opcache.ini)) |
| Préchargement OPcache (`opcache.preload`) | **Écart assumé** : php-fpm applique `disable_functions` du pool après le préchargement, et le code préchargé appelle alors une mauvaise fonction interne (constaté en CI) ; la restriction des fonctions l'emporte |
| Cache des chemins (`realpath_cache`) | **Écart assumé** : PHP le désactive avec `open_basedir`, gardé pour isoler le pool |
| Chargeur Composer en classmap autoritaire, sans dépendances de développement | Suivie (`--no-dev --classmap-authoritative`) |
| `dump-env` (variables d'environnement compilées) | **Écart assumé** : gain négligeable ici, et une modification de `.env.local` serait ignorée jusqu'au prochain `dump-env` |

Côté PHP :

| Pratique | État |
|---|---|
| Normes du PHP-FIG | PSR-4 (chargement), PER Coding Style 3.0 (PHP-CS-Fixer), PSR-3 (journaux), PSR-11 (conteneur), PSR-20 (horloge injectée, jamais `date()` ni `new DateTime()`) |
| Typage strict | `declare(strict_types=1)` partout ; PHPStan au niveau max avec règles strictes et Psalm au niveau 1, sans aucune exception ni base d'erreurs ignorées |
| Classes | Toutes `final` ; propriétés `readonly` et promotion dans le constructeur ; énumération pour les niveaux |
| `#[\Override]` (PHP 8.3) | Sur toute méthode qui en redéfinit une autre, exigé par PHPStan et Psalm (migrations publiées exceptées : jamais modifiées) |
| `#[\SensitiveParameter]` | Sur tout paramètre qui porte un secret (mot de passe, clé, jeton, code) : absent des traces d'erreur |
| Sécurité du code | Requêtes préparées seulement ; aléa de `random_bytes()` ; comparaisons de secrets par `hash_equals()` ; aucune suppression d'erreur par `@`, aucune superglobale, aucun `unserialize()` de données externes |
| Modernisations possibles, non faites | Énumérations pour la nature d'un compte et le mode d'un crédit (aujourd'hui des chaînes contrôlées) ; constantes de classe typées (PHP 8.3) ; classes `readonly` ; commandes invocables de Symfony 7.3 (`__invoke` et `#[Argument]`) |

## Tests

| Suite | Contenu |
|---|---|
| `tests/Unit` | domaine, rendu, outils, sans base ni noyau |
| `tests/Integration` | dépôts, limitation, mot de passe, commande, migrations  |
| `tests/Functional` | requêtes HTTP réelles : connexion et second facteur, inscription, page Mon compte, CSRF, en-têtes, écrans, robots de contrôle d'accès et de cloisonnement, pages d'erreur |
| `tests/Regression` | résultats de calcul identiques à la v1, en calcul pur et à travers la base |
| `tests/Architecture` | règles vérifiées sur le code (requêtes filtrées par propriétaire) |
| `tests/e2e`, `tests/dast`, `tests/perf` | parcours Playwright, ZAP et k6, sur `php -S` en mode production |
| `tests/deployment` | serveur réel installé selon la documentation : nginx, php-fpm, HTTPS, sauvegarde, restauration |

Chaque test s'exécute dans une transaction annulée à la fin (`dama/doctrine-test-bundle`) ; l'horloge
est figée au 15 novembre 2026 à midi. Détail de la CI : [ci.md](ci.md).
