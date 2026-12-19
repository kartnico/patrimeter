# Settings

Patrimeter's settings are variables, one per line (`NAME=value`), in a single file:

- **on Linux**: `/srv/patrimeter/.env.local` ([installation](installation.en.md#3-configuring));
- **with Docker**: `patrimeter.env`, next to `compose.yaml` ([Docker](docker.en.md)).

They can be changed at any time, without touching the data. The full commented list is in
[`.env.example`](../.env.example). The functional settings can also be changed in the **administration interface**,
which then wins over this file ([§ 5](#5-in-the-administration)).

## 1. Changing a setting

### On Linux

```sh
# Installed PHP version
PHP=8.5
# Open the settings file and change the line you want
nano /srv/patrimeter/.env.local
# Taken into account: the site and the scheduled tasks start again with the new settings
systemctl restart "php$PHP-fpm" patrimeter-scheduler.service
```

### With Docker

```sh
cd /srv/patrimeter-docker
# Open the settings file and change the line you want
nano patrimeter.env
# Taken into account: the container is recreated with the new settings, the database is kept
docker compose up -d
```

In `patrimeter.env`, values are written without quotes (`MAIL_FROM=Patrimeter <patrimeter@example.com>`); in
`.env.local`, a value that contains spaces goes between quotes.

## 2. Examples

### Turning the demonstration mode on

The "Try the demo" button of the sign-in page opens a temporary account, filled with example data, without
registration; it is deleted after 2 hours or at sign-out. Off by default: only turn it on for an instance shown to
visitors.

```text
DEMO_MODE=true
```

### Changing the email server

```text
SMTP_HOST=smtp.example.com
SMTP_PORT=587
SMTP_USER=patrimeter@example.com
SMTP_PASSWORD=password-of-the-smtp-account
SMTP_ENCRYPTION=starttls
MAIL_FROM="Patrimeter <patrimeter@example.com>"
```

`SMTP_ENCRYPTION`: `starttls` (port 587), `tls` (port 465) or `none` (local relay). After the restart, a test email
is sent to `ADMIN_EMAIL`:

```sh
# On Linux
runuser -u www-data -- php /srv/patrimeter/bin/console app:alert 'Test'
# With Docker
docker compose exec app patrimeter-console app:alert 'Test'
```

## 3. Main settings

| Setting | Default | Effect |
|---|---|---|
| `DEFAULT_URI` | — | public address of the site: links of the emails, passkeys |
| `TRUSTED_PROXIES` | empty | address of the reverse proxy that carries HTTPS |
| `APP_TIMEZONE` | `Europe/Paris` | time zone of the dates and of the current month |
| `SMTP_ENABLED` | `true` | Enable outgoing email without changing the saved settings. |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASSWORD`, `SMTP_ENCRYPTION`, `MAIL_FROM` | empty | sending emails; empty `SMTP_HOST`: no email |
| `ADMIN_EMAIL` | `root@localhost` | recipient of the server's alerts |
| `REGISTRATION_ENABLED` | `true` | "Create an account" on the sign-in page |
| `REGISTRATION_ALLOWED_DOMAINS` | empty | registrations limited to these domains (`example.com,example.org`) |
| `DEMO_MODE` | `false` | "Try the demo" button |
| `GAMIFICATION` | `true` | challenges and stars (each user can also hide them) |
| `API_ENABLED`, `MCP_ENABLED` | `false` | REST API and MCP service for AI agents ([API](api.en.md)) |
| `CARBURE_ALLOWED_HOSTS` | empty | Carbure instances allowed (empty: all but this machine) |
| `DOCUMENTATION_URL`, `DOCUMENTATION_ON_LOGIN` | documentation site, `true` | link to this documentation |
| `SHOW_VERSION` | `true` | version at the bottom of the pages |
| `ADMIN_SHORTCUT` | `false` | shortcut to the administration in the **My account** menu of every user |
| `UPDATE_CHECK_URL`, `UPDATE_CHECK_TOKEN` | empty | daily check for new versions ([monitoring](supervision.en.md)) |

## 4. Not to change

- `APP_SECRET`: changing it signs everyone out.
- `AUTH_SECRET_KEY`: only changed with the planned procedure ([rotating the key](installation.en.md#rotating-auth_secret_key)),
  otherwise every user would have to set up their authenticator app again.
- `SESSION_COOKIE_NAME` and `DATABASE_URL`: set by the installation.

## 5. In the administration

Two ways to set Patrimeter, which combine:

| | Environment file | Administration interface |
|---|---|---|
| Where | `.env.local` (Linux) or `patrimeter.env` (Docker) | `/admin`, **Settings** page ([Administration](administration.en.md)) |
| Which settings | all | sending emails (`SMTP_*`, `MAIL_FROM`, `ADMIN_EMAIL`), registration and demonstration (`REGISTRATION_ENABLED`, `REGISTRATION_ALLOWED_DOMAINS`, `DEMO_MODE`), API and MCP (`API_ENABLED`, `MCP_ENABLED`, `MCP_ALLOWED_ORIGINS`), display (`GAMIFICATION`, `DOCUMENTATION_URL`, `DOCUMENTATION_ON_LOGIN`, `SHOW_VERSION`, `ADMIN_SHORTCUT`) |
| Taken into account | when the service or the container restarts | from the next page |
| Priority | default value | **wins** over the file |

A value saved in the administration is encrypted in the database and replaces the file's; the "Restore" button
removes it, and the file applies again. Beside each field, the page shows the file's value (except a secret's). The SMTP
password is never shown again: left empty, it is kept. "Send a test email" sends, with the saved settings, a message
to the address typed (`ADMIN_EMAIL` by default) and shows the sending server's answer if it fails; a `@localhost`
sender is often refused.

In **Sending emails**, at the bottom of the **Settings** page, each row shows the variable, its configuration,
description and system default. **Restore system value** removes the override for that row only. The SMTP password
remains hidden.

The password is valid only for the configured SMTP host, port, encryption mode and username. If any changes, enter
the password for the new configuration or clear the username to send without authentication. A password saved in an
earlier version of the administration must be entered again once. Restoring just the password cannot transfer the
system password to another relay.

Switch off **Enable outgoing email (SMTP)** (`SMTP_ENABLED`) to hide the fields and test email.
Saving disables all outgoing email, including password resets. The settings and SMTP password are kept.
Switch SMTP back on and save to resume sending.

If no SMTP server is configured or SMTP is disabled, open registration uses a username, with no address to verify. A
domain restriction (`REGISTRATION_ALLOWED_DOMAINS`) cannot apply then: while the list is not empty, registration stays
**closed**, rather than open to everyone. It resumes by email when sending does; clear the list to open it to everyone
by username.

The **Registration and demonstration**, **API and MCP** and **Display** tables show the environment variable,
configuration, description and system default (.env), in that order.
For an overridden value, **Restore system value** in the last column restores only that setting. If a field is invalid,
no settings in that group are saved.

The introduction names only the file for this installation: `patrimeter.env` in a container, `.env.local` otherwise.
Next to the introductory text, **Restore system defaults** asks for confirmation before removing overrides in **all**
sections, including the saved SMTP password. To restore just one setting, use its own restore button instead.

When a documentation URL is configured, the **Documentation** link appears in the top bar next to **Go to the
application**.

Only in the file: the secrets (`APP_SECRET`, `AUTH_SECRET_KEY`), the site address (`DEFAULT_URI`), the proxy
(`TRUSTED_PROXIES`), the time zone, the session cookie, the database, the backup and the addresses the server queries
(`UPDATE_CHECK_URL`, `UPDATE_CHECK_TOKEN`, `CARBURE_ALLOWED_HOSTS`).
