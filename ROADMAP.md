# Roadmap

Planned versions, from the next one to the furthest. Shipped changes are in the [CHANGELOG](CHANGELOG.en.md); an item
may still move from one version to another. Minor versions add features and keep the installation working (a
migration or a configuration change, when needed, is listed under "Installation" in the CHANGELOG); a major version
may change the data model, the screens' structure or the requirements.

Every screen, email, API or MCP answer that shows benchmarks, challenges, profiles or suggestions carries the notice
"Indicative benchmarks, to adapt to your situation: this is not investment advice." Patrimeter is a tracking tool.

## 2.x — Shipped (up to 2.26.1, 2026-11-18)

Monthly net worth in a pyramid, encrypted per user; budget and tax household; family account; savings goals;
demo mode and guided tour; API, MCP service and recognizable tokens; sessions, passkeys and trusted browsers; CSV
import; encrypted off-server backups; container image; Renovate, Nuclei, OpenSSF Scorecard and markdownlint in the
CI. Details in the [CHANGELOG](CHANGELOG.en.md).

## 3.0.0 — Guided first run and challenges (shipped, 2026-11-23)

- [x] **CI and Renovate**: full Renovate image without any GitHub token, at 3:00; Node image looked up on Docker Hub;
  Buildah held below 1.44, endroid/qr-code below 6.1; Psalm 7.16 URL taints escaped by `InternalPath::sanitize()`.
- [x] **First accounts**: four ways to start on the empty Net worth page; the pyramid built level by level with the
  common account types of each level; express entry of every account on one page; creation all or nothing, opened
  this month with today's balance.
- [x] **Challenges and stars**: eight challenges of habits and safety, up to three stars each, never lost; one joker a
  year for the entry streak; six levels; Challenges page and navigation entry.
- [x] **Saver profile**: stage computed every month (Discovery, Organized, Protected, Serene, Builder) and declared
  style (Ant, Project, Home, Horizon) ordering the challenges; guard rails checked by an architecture test.
- [x] **"First steps" card** on the dashboard, stars announced after the monthly entry, challenges turned off per user
  or for the instance (`GAMIFICATION`).

## 3.1.0 — Challenges everywhere and the entry screen (shipped, 2026-11-24)

- [x] **Compact monthly entry** (proposal P): "=" for an unchanged balance (button or key), levels folded once
  entered, live net worth with the change from the previous month.
- [x] **Approximate amounts** of the first accounts flagged "to refine" in the next monthly entry.
- [x] **Simple questions for beginners** (proposal E): one question per screen, amounts by ranges.
- [x] **Challenges in the API and the MCP service** (profile, stars, challenges, with the notice), in
  `docs/openapi.yaml`.
- [x] **Monthly reminder email**: streak and the next star within reach, still without any amount.
- [x] **Stars and level on the report shared as a picture** (opt-in, without amounts).
- [x] **Savings rate challenge**, with the rate chosen by the user (no default).
- [x] **Demo**: the example account already shows stars earned and challenges to take up (DemoTest).

## 3.2.0 — Installation and a clearer interface (shipped, 2026-11-24)

- [x] **Two supported installations, on Linux: Docker (a maintained `docker compose`) and the release archive.**
    - The pages give the requirements (PHP version and extensions, web server, SQLite…), not how to install or upgrade
      PHP; no mention of git (clone, repository) nor of the CI in the installation and update pages (the CI keeps its
      own page).
    - `patrimeter-update` installs a local archive file, downloaded by the administrator (no token on the server).
    - The `deployment` job builds the archive and installs it by following the documentation.
    - Simple pages: every command commented, every variable set with an example, so that a copy and paste works.
- [x] **One look on every page**: the page's name in bold and the month in grey, head buttons in the same format; the
  budget page laid out as the goals page; the monthly entry last in the navigation and always put forward; no more
  "My assets" menu (accounts and properties open from the wealth page); months and years picked from a calendar.
- [x] **Clearer challenges**: score in clear, ladder of the stars from the bottom (earned) to the top (to reach), "x
  stars of 28" and ladder of the levels, larger stars; level on the wealth page; saver style in My profile and offered
  from the first steps; the passkey leaves the first steps.
- [x] **Technologies and licenses** page in the documentation.
- [x] **OpenSSF Scorecard**: property-based tests (fast-check), CI image base pinned by digest, security policy with a
  reporting link and timelines, green pipeline required before a merge, every MR approved.

## 3.3.0 — Quality and a dependable CI (shipped, 2026-11-24)

- [x] **SonarQube**: analysis on main and in the full pipelines, blocking on the server's quality gate, with the PHP
  coverage of the pipeline; scanner pinned and kept up to date by Renovate.
- [x] **k6 measures the application, not the runner**: database, sessions and cache in memory, OPcache as in
  production; same thresholds.
- [x] **Documentation**: Linux rather than Debian wherever the reader installs Patrimeter; the changelog shows
  versions only; orphan and outdated page on Debian packages removed.
- [x] **Clean-up**: 3.0.0 proposals removed from the repository (kept in its history), merged branches deleted,
  pending Renovate updates merged.

## 3.4.0 — Installation, settings and data (shipped, 2026-11-24)

- [x] **First-run setup wizard** in the browser: configuration checks (HTTPS, `DEFAULT_URI`, emails, alerts) and the
  first account, alongside `bin/console app:user:create`.
- [x] **Settings**: a documentation page to change any setting later (Linux and Docker); demonstration mode off by
  default.
- [x] **Bank statement read on an account page** (OFX, CAMT.053): its closing balance fills in the statement form, to
  confirm (QIF and CSV exports hold no balance).
- [x] **Custom indicators**: totals of chosen levels and accounts, their share of the net worth and their history.
- [x] **Fully automatic dependency updates**: every Renovate merge request merged once its pipeline is green, major
  versions included.

## 3.4.1 — Public distribution

- [x] Prepare release-only source snapshots, bilingual GitHub Pages and tested Docker Hub images from private GitLab CI.

## 3.5.0 — Reliable updates, reminders and monthly balances

- [x] Keep account dates consistent with statements and load only the last eligible balance for each account.
- [x] Retry failed reminders and backups; preserve existing data when repeating installation.
- [x] Protect rolling container tags from stale rebuilds and improve month navigation and accessibility.
- [x] The [updater](docs/update/patrimeter-update.sh) stops writers before taking the final snapshot, verifies it
  and keeps it with the previous release outside backup rotation. Rollback checks it before stopping the live site.
- [x] **Keep historical net worth correct when backdating a property.**
  [Monthly entry](src/Application/MonthlyEntry.php) moves the opening date and its initial share in one transaction
  without changing later shares.
  Copy a 50%-owned €200,000 property and its €80,000 prorated loan to the previous month:
  the net contribution must be €60,000 in both months, not €120,000 in the earlier one.
- [x] **Make earned stars independent of the order in which pages are opened.** The
  [game service](src/Application/Game/Game.php) records new stars while building a view.
  Separate awarding a star from announcing it: opening Challenges or reading
  the API must neither consume the announcement nor award it twice. Test both visit orders, a repeated save and
  turning the game off and on. Keep existing stars; with the game off, monthly entry still works without game prompts.

## 3.6.0 — Challenges page, first start and family account

- [x] **Redesigned Challenges page**: level and saver profile at the top, stars by family of challenges, distance to
  the next level and stage, entry streak; each card shows its thresholds on a rail, what is done and what is missing
  for the next star.
- [x] **Clearer first start** (mockups, version A): the steps of the first sign-in on each screen, both secrets
  explained, one recommended way to start and the family account offered apart.
- [x] **Clearer family account** (mockups, version A): the members page as the month's meeting point (status in words,
  import on each card), and the perimeter choice explained.
- [x] Run the Docker Hub promotion test in every full pipeline, before any tag; describe the reminder claim columns in
  the data model.

## 3.7.0 — Appearance, sidebar and slimmer controllers

- [x] **Monthly entry asked only for an actionable month**: the banner, the highlighted Entry item and the reminder
  email need an account active in the month; the reminder keeps a months-only span of the active accounts, refreshed
  whenever an account changes.
- [x] **One share action for the report picture on a phone** (native sharing), the download kept; cancelling stays
  silent, a refused share says how to save the picture, in both languages.
- [x] **Interface ideas of the 3.0.0 proposals**: accent colour chosen by the user, sidebar on a computer, display
  density, one consistent icon set, micro-animations respecting `prefers-reduced-motion`.
- [x] **Slimmer controllers**: the account rules move to `AccountBook`, the OAuth server to `AuthorizationServer`.
- [x] No new dependency: native Symfony, PHP and browser features only (rule added to `AGENTS.md`).

## 3.7.1 — Release and update reliability

- [x] Bind Linux updates to their checksum, serialize updates and rollbacks, and recover interrupted directory moves.
- [x] Avoid decrypting accounts to populate the family perimeter selector.

## 3.8.0 — Blue stars and household budgets in tabs

- [x] **Blue stars**: the Challenges page and every star leave the yellow for the blue of the "À noter" findings.
- [x] **Household categories in tabs**: one tab per budget (Shared first, then each adult).
- [x] **Sixteen new types** (company shares, shareholder current account, private equity, Livret jeune, land…) and
  the whole type list at once on a wide screen.

## 3.9.0 — Starting and restarting a portfolio

- [x] Guided setup for a single tax household or separately maintained portfolios in a family account.
- [x] Password-confirmed portfolio reset without deleting the sign-in account; clearer export and indicator guidance.
- [x] Full-width desktop property form, custom documentation domain and bilingual GitHub release notes.

## 3.9.1 — Reset traceability and onboarding documentation

- [x] Record the portfolio reset in the sign-in log and confirm it by email.
- [x] Document the Setup step, the reset and the Family entry point; remove the one-off Docker Hub job.

## 3.9.2 — Release robustness

- [x] Keep the image promotion retryable under Docker Hub immutable tags; `vX.Y.Z` follows the daily rebuild.
- [x] Erase the portfolio and record the reset in one transaction; order the security gate after every scan.

## 3.10.0 — Income loss simulation

- [x] Simulation page: ready-made and saved scenarios, sliders, 36-month projection, covered/tight/critical status.
- [x] Suggested plan and options drawn from the user's wealth, main residence last; joint account; export version 5.
- [x] MCP hardening against the OWASP MCP Top 10 (batch scope check, tool call log, tool metadata test).
- [x] OpenAPI quality rules checked by a test; key rotation covering every encrypted table.

## 3.10.1 — Simulation fidelity and privacy

- [x] Amounts kept exact: income sliders by the euro, ready-made scenarios rounded to the euro; a scenario saved with
  nothing but a name keeps its 36 months (functional and end-to-end tests).
- [x] Amounts out of the addresses: the simulation computed by POST, one form for simulating and saving.
- [x] Plan and summary consistent with the table (first withdrawal from the guaranteed funds, rebuilding only with a
  surplus, a property only when the shares are not enough, nothing to sell for a household without property), in
  the conditional; the other adult's bounds and name; lowest income over the projected months.
- [x] Import refused when scenarios, goals or indicators are already there; PCRE2 warning of the passkey routes gone.

## 3.11.0 — API and MCP hardening, AI agent examples

- [x] One classification of the API and MCP requests, from the resolved route: an encoded address no longer escapes
  the availability switches, the MCP origin check, the rate limit or the token audience (`RouteServiceTest`).
- [x] OAuth: a code keeps the credentials of the consent; a refresh token replayed at the same time revokes the grant;
  the rotation runs in one transaction.
- [x] Configuration examples of Claude, Codex, GitHub Copilot and Hermes Agent in the AI agents tab and the user guide;
  the guide link follows `DOCUMENTATION_URL`.

## 3.12.0 — Scenarios in the monthly entry

- [x] The Simulation page only shows the scenario cards and the results of the one chosen, on the whole width;
  "Manage the scenarios" leads to a new Scenarios tab of the monthly entry, beside the goals, where the user's
  scenarios are created and set. The menu, renamed Scenarios, sits between Goals and Challenges.
- [x] Reserves of the simulation in one blue, three intensities, told apart by lightness (`ColorAccessibilityTest`).
- [x] Copy icon in the corner of each block of code of the AI agent examples.

## 3.13.0 — Financial independence and long-term projection

- [x] Goal of financial independence (spending × 12 ÷ withdrawal rate, net worth without the main residence, optional
  assumed real return).
- [x] Pure long-term projection by level (`Domain/Projection`), in today's euros, from the user's own assumptions
  (0 % return by default), with pensions, one-off events, Coast FI and living standards.
- [x] Scenarios › Long term (live sliders, saved encrypted assumptions, low/high comparison), wealth page tile and
  "And tomorrow?" history period, API and MCP `get_projection`.
- [x] A couple without a joint account: each adult pays their share of the shared expenses directly.
- [x] Long-term scenarios set in the monthly entry like the hard knocks; guided tour with the scenarios and the
  challenges; an instance without SMTP creates accounts with a login.
- [x] vacuum lints the OpenAPI description in the CI (OpenAPI and OWASP rules); rate-limit headers in the API.

## 3.14.0 — Administration interface (shipped, 2026-12-04)

Asked on 2026-12-03 by the maintainer. Decisions taken: a setup code and a wizard; a separate admin account without any
portfolio, never a role added to a user; the interface always overrides the environment; deleting a user takes effect
immediately. No mockups: simple screens, security first. This section is the design, kept up to date so another agent
can take over (one commit per step, branch `feat/administration`).

- [x] **Admin account and setup code** (lot 1, commit 58f1260).
    - Tables `admin_account` (a single row, `id = 1`: login, Argon2id hash, TOTP secret encrypted by `AuthSecrets`
      under the context of the admin's own UUID, last TOTP time step used, session stamp, dates) and
      `admin_setup_code` (SHA-256 hash of the code, expiry). New migration, explicit SQL, `down()`.
    - `app:admin:setup-code` prints a new random code (`XXXX-XXXX-XXXX-XXXX`, 80 bits, 24 h). It works only while
      no admin exists; a new code replaces the previous one. The Docker entrypoint runs it at start while no admin
      exists, so the code shows in `docker logs`.
    - `app:admin:reset` deletes the admin account (lost password or TOTP), then prints a new code.
    - `/installation` becomes the admin wizard. It asks the code, a login and a password, then the TOTP (QR code)
      before the account is active. It returns 404 once an admin exists. It replaces the first-user wizard
      (`FirstAccount`): users now come from the admin, registration or `app:user:create`.
    - Firewall `admin` (`^/admin`), its own provider (`AdminProvider`) and a single sign-in form `/admin/connexion`:
      login, password and TOTP code in one step (`AdminLoginAuthenticator`).
        - A TOTP code is never accepted twice.
        - Rate limit per IP and per login.
        - Sessions expire after 15 minutes idle.
        - `ROLE_ADMIN` only; the admin has no `ROLE_USER` and no portfolio route.
    - Every action is written to `admin_journal` (date, action, target identifier encrypted with `AuthSecrets`).
- [x] **Users** (lot 2, commit fde0612), `/admin/utilisateurs`, reusing the services of the console commands.
    - List: identifier, creation, last sign-in, TOTP and passkey state, address confirmed, demonstration, suspended.
    - Create (email or login): the account has no password. A one-time activation link (`OneTimeTokens`, 7 days)
      is shown once to the admin and emailed when SMTP is set. The link leads to choosing a password, then to setting
      up the TOTP, as for any new account. Suspension is checked by `SuspendedAccountSubscriber` after the credentials
      (scheb's second factor skips `UserChecker::checkPostAuth`).
    - Reset the TOTP; suspend and reactivate (`users.suspended_at`, checked by `UserChecker`; the sessions end).
    - Delete immediately (the identifier typed again), as when users delete their own account.
- [x] **Settings** (lot 3, see the commit "feat: instance settings"), `/admin/reglages`.
    - Table `instance_settings` (name, value encrypted by `AuthSecrets` under the context `setting:<NAME>`).
    - `InstanceSettings` reads the database once per request: the database value if set, else the environment.
      It is lazy, so neither the logger nor the mailer opens the database while being built.
    - Settings in the interface:
        - mail: `SMTP_*`, `MAIL_FROM`, `ADMIN_EMAIL`;
        - registration: `REGISTRATION_ENABLED`, `REGISTRATION_ALLOWED_DOMAINS`;
        - API: `API_ENABLED`, `MCP_ENABLED`, `MCP_ALLOWED_ORIGINS`;
        - display: `GAMIFICATION`, `DOCUMENTATION_URL`, `DOCUMENTATION_ON_LOGIN`, `SHOW_VERSION`, `DEMO_MODE`.
    - Settings that stay in the environment only:
        - secrets and base settings (`APP_SECRET`, `AUTH_SECRET_KEY*`, `DEFAULT_URI`, `TRUSTED_PROXIES`,
          `SESSION_COOKIE_NAME`, `APP_TIMEZONE`, backups);
        - addresses the server would fetch (`UPDATE_CHECK_*`, `CARBURE_ALLOWED_HOSTS`, no SSRF from the interface).
    - The mailer transport is resolved when sending (decorator of the transport), and the critical-error email uses a
      handler that reads the settings when sending.
    - The SMTP password is never shown again. Each setting can return to its environment value. "Send a test email"
      checks the mail settings.
- [x] **Status and journal** (lot 4, delivered with lot 1): version, PHP, database size, free space in `var/`, users,
  configuration checks; the admin journal.
- [x] **Documentation** (lot 5), French and English (`docs/administration.md`, `docs/reglages.md` § 5): the two ways
  to configure (environment file and interface) and to administer (console and interface); installation with the setup
  code (Debian and Docker); CHANGELOG.

## 4.0.0 — Supply chain, designs on trial and the pyramid of habits (shipped, 2026-12-14)

- [x] **Supply chain checks in every merge request**: Composer and npm audits (registry signatures and provenance),
  OSV.dev audit of every locked dependency (vulnerabilities and malware), review of added dependencies; daily reading
  of the public GitHub mirror's CodeQL, secret scanning and Dependabot alerts; secrets searched in the image layers.
- [x] **Review fixes**: ambiguous import references refused, Carbure token never sent elsewhere nor to a local
  address, registration closed without email while domains are restricted. Second review: SPDX grouping and every
  locked version in the dependency review, Carbure mapping kept for the same instance only, tour steps by number,
  import refusals translated.
- [x] **Five designs on trial** (Classic, Passbook, Thumb, Desk, Legible), switched from the foot of every page and on
  the Appearance page; a "More" menu on a phone; pages kept within the screen from 390 to 1500 px.
- [x] **Pyramid of habits** on the Challenges page: five floors recomputed every month, a floor to rebuild when it no
  longer holds, the year of entries, one card after the monthly entry; plain labels and gold stars.
- [x] **One design kept** after the trial on the recette: Thumb, the monthly update in the middle of the phone bar and
  menus opened from the bottom; the others removed. Links shaded under the pointer; notes and warnings in the colours of
  the Material for MkDocs admonitions; the Challenges pyramid shows a floor's details under the pointer. One look for
  everybody (forest colour, comfortable density): the Appearance page is removed. Block titles opened by a short bar in
  the accent colour.

## 4.0.1 — Fixes after the 4.0.0 release (shipped, 2026-12-14)

- [x] Notice under the 50/30/20 rule of the budget page (benchmark, not investment advice); documentation checked
  against the code (class names, Twig layer, services in use, administration labels).
- [x] AGENTS.md halved, details by domain in `docs/developpement.md` § 9.
- [x] The six screenshots taken by the pipeline but shown by no page are in the user guide.
- [x] Artifacts of the 4.0.0 release job kept; `stable` realigned.

## 5.0.0 — Framework, PHP and screens

- [ ] **Symfony 8.4 LTS** (November 2027) with PHP 8.4 minimum; Rector (new development dependency, to be approved)
  to automate part of the migration.
- [ ] **Renovate holds tied to PHP 8.3 lifted** (`renovate.json`: doctrine-bundle held below 3 and endroid/qr-code
  below 6.1, which need PHP 8.4).
- [ ] **New look** of the entry, accounts, properties and budget screens (after the wizard has set the patterns).
- [ ] **Symfony Form component**, screen by screen (W3C-valid HTML and strict CSP kept).
- [ ] **OpenAPI generated from the code** (attributes on the API controllers), then a locally served Swagger UI.
- [ ] **Simulation on a phone, step by step**: who loses an income, then the income periods, then how the household
  reacts, one step per screen (mockup A of 3.10.0), the steps already filled kept when going back; skipped for a
  single adult; mockups first. The comparison cards and the monthly table stay as they are on a computer.
- [ ] **Letting hypothesis in the simulation**: an estimated net rent and a start date for a property let out, counted
  as an income, apart from its sale (the plan only counts the net value of a sale today).

## Not tied to a version

- **Next**: an API reference served by the instance itself and matching its version (read-only page by resource,
  method and path, and the French and English OpenAPI files to download), readable on a network without Internet
  access; built when the release is built, present in the archive and the container image; no Swagger UI, CDN or
  "try it out" console. The guide link of the AI agents tab already follows `DOCUMENTATION_URL` (3.11.0).
- **Next**: stylelint 18 together with stylelint-config-standard 41, as one change reviewed by hand (new rules, CSS
  fixes): each one alone fails `npm ci` (Renovate MRs !155 and !165, closed).

- **Later**: single-file backup and restore of the instance from the interface (database and `.env.local` encrypted with
  a passphrase): it needs an administrator role first (who may download the whole database from a browser); meanwhile
  each user exports their own data (Data page), and the instance is backed up by the scripts of `docs/backup.md` and,
  with Docker, at each new version. Debt ratio challenge (needs the loan repayments in the budget, which it does not
  hold yet); "budget exceeded" alert and spending challenges (need the actual spending, so Carbure); entering the budget
  through the API.
- **Benchmark sources to refresh**: wealth distribution of French households (`Domain/WealthDistribution`) at each
  Insee "Histoire de vie et Patrimoine" survey (next one: 2026-2027); world pyramid
  (`Domain/WorldWealthDistribution`) at each UBS Global Wealth Report (June or July), with the ECB rate of
  December 31; allocation benchmark (`Domain/RecommendedAllocation`) if Avenue des Investisseurs revises it.
- **Symfony Routing PCRE2 warning** on Debian 13 ("branch too long in variable-length lookbehind assertion" when
  warming up the cache, no effect on routing): avoided since 3.10.1 (no route requirement bounded above 255,
  `RouteRequirementsTest`); `StaticPrefixCollection::handleError` still to report upstream.
- **Renovate's held updates**: Buildah 1.46 (adapt the `container-image` job to its fuse-overlayfs mount), Python
  3.15 (wait for the wheels Semgrep needs), OpenSSF Scorecard 5.7 (404 on the self-hosted GitLab): lift each hold
  once its blocker is gone.
- **Infrastructure side**: external probe (Uptime Kuma, Prometheus) wired to `/sante`; automated deployment from the
  CI archive.
- **Tooling**: PHPStan on the tests with its own configuration; development launcher and versioned git hooks; a
  dedicated public demo instance; YunoHost and Synology packages; a public mirror of the repository, for the public
  OpenSSF Scorecard service.

Several ideas come from [Carbure](https://github.com/ltoinel/Carbure) (self-hosted spending tracker, PHP, MIT
license), noted on 2026-11-13.
