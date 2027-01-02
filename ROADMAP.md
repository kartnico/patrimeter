# Roadmap

What is planned, from the next version to the furthest; an item may still move. What has shipped is in the
[CHANGELOG](CHANGELOG.en.md), and leaves this page. Minor versions add features and keep the installation working; a
major version may change the data model, the screens' structure or the requirements.

Every screen, email, API or MCP answer that shows benchmarks, challenges, profiles or suggestions carries the notice
"Indicative benchmarks, to adapt to your situation: this is not investment advice." Patrimeter is a tracking tool.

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

- **Net worth page**: the same lightening as the challenges and the goals in 4.5.0; it is the longest page, more than six
  screens on a phone.
- **Overdrawn account on an iPhone**: its decimal keypad has no minus sign, so a negative balance cannot be typed in the
  monthly entry; a "±" button beside the amount of a current account.
- **Later**: single-file backup and restore of the instance from the administration (database and `.env.local`
  encrypted with a passphrase); meanwhile each user exports their own data and the instance is backed up by the
  scripts of `docs/backup.md`. Debt ratio challenge (needs the loan repayments in the budget); "budget exceeded" alert
  and spending challenges from the actual spending read in Carbure.
- **Benchmark sources to refresh**: wealth distribution of French households (`Domain/WealthDistribution`) at each
  Insee "Histoire de vie et Patrimoine" survey (next one: 2026-2027); world pyramid
  (`Domain/WorldWealthDistribution`) at each UBS Global Wealth Report (June or July), with the ECB rate of
  December 31; allocation benchmark (`Domain/RecommendedAllocation`) if Avenue des Investisseurs revises it.
- **Upstream report**: Symfony Routing's PCRE2 warning on Debian 13 (`StaticPrefixCollection::handleError`), avoided
  since 3.10.1 by `RouteRequirementsTest`.
- **Infrastructure side**: external probe (Uptime Kuma, Prometheus) wired to `/sante`; automated deployment from the
  CI archive.
- **Tooling**: a dedicated public demo instance; YunoHost and Synology packages.

Several ideas come from [Carbure](https://github.com/carbure-org/Carbure) (self-hosted spending tracker, PHP, MIT
license), noted on 2026-11-13.
