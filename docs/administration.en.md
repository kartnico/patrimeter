# Administration

Patrimeter can be administered in two ways, either or both:

- **the administration interface**, in the browser, at `/admin`: an administration account separate from the users
  manages the accounts and the settings and follows the status of the instance;
- **the command line**, on the server (`bin/console`) or in the container (`patrimeter-console`): the same operations,
  plus those that need access to the server (keys, backup, update).

The administration account has **no portfolio** and reaches no wealth data: it only sees each user's identifier, their
creation and last sign-in dates and their sign-in methods.

## 1. Creating the administration account

As long as there is no administration account, the `/installation` page creates it with a **setup code** printed on the
server. This 16-character code is valid for 24 hours; a new code replaces the previous one and ends a setup started
with the old one.

```sh
# On Linux: print a setup code
runuser -u www-data -- php /srv/patrimeter/bin/console app:admin:setup-code
# With Docker (the container's log only recalls this command, never the code)
docker compose exec app patrimeter-console app:admin:setup-code
```

Then open `/installation`, enter the code, choose a login and a password, then add the account to an authenticator app
(TOTP) and enter a first code. The page disappears as soon as the account exists; a new instance leads to it from the
sign-in page.

Before the setup code is accepted, only the HTTPS check is visible.

## 2. Signing in

Select **Administration** in the footer of the home or sign-in page, or open `/admin` directly. With
`ADMIN_SHORTCUT=true` ([Settings](reglages.en.md)), the **My account** menu of every user leads there too. The
**Sign in** buttons of the administration are blue, so as not to mistake them for those of the application. Use the
separate administration account: enter its login and password, then its authenticator code within 5 minutes.

- a code works only once;
- after several errors, attempts are delayed (by IP address and by login);
- the session ends after 15 minutes without activity, and 4 hours after signing in at the latest;
- a signed-in user has no access to the administration, and the administration account has no access to the users'
  pages.

Lost password or authenticator app: on the server, `app:admin:reset` deletes the administration account and prints a
new setup code. On the sign-in page, **Forgot the administration account password** opens the instructions for Linux
and Docker. Users and their data are not affected.

```sh
# On Linux
runuser -u www-data -- php /srv/patrimeter/bin/console app:admin:reset
# With Docker
docker compose exec app patrimeter-console app:admin:reset
```

## 3. The administration interface

From the sign-in page onwards, use the top bar to switch between light and dark themes or choose French or English
without leaving the current page. Once signed in, **Go to the application** opens the user sign-in page.
**Documentation** appears beside it if a documentation address is configured. The browser remembers the display
settings.

| Page | Content |
|---|---|
| **Status** | Patrimeter version and, checked by the browser, the latest published version ([§ 3.1](#31-up-to-date-version)); type of installation (archive or container), PHP, database size, free space, number of users; current configuration: variable, configured value, source (System or Overridden) and a link when the setting can be edited, the row under the mouse highlighted; the SMTP password is hidden |
| **Users** | table of the accounts, one row each, read-only; actions unlocked for 10 minutes by a code from the authenticator app, then an Actions menu in the last column |
| **Settings** | functional settings of the instance, which replace those of the environment file ([Settings](reglages.en.md#5-in-the-administration)): beside each field, the environment's value and, when replaced, "Restore"; switches to turn features on or off; test email to the address of your choice |
| **Log** | the last 200 actions of the administration account, with their date, subject and the IP address they were made from |

In **Settings**, save each section separately: while a section has a change not saved yet, its **Save** button turns
orange and says so beside it. Use the restore button on a row to revert just that setting.
The restore button at the top resets **all sections** after confirmation, including the saved SMTP password.
To pause email without deleting settings, turn off SMTP in **Sending emails** and save. Password reset emails
are unavailable until sending resumes. **Status** still shows the saved configuration, never the password.

In **Log**, click a column heading to sort, then click again to reverse the order. A magnifying glass marks each of
the four filters.
They combine and apply to the latest 200 actions. Clear a field to remove its filter.

### 3.1 Up-to-date version

The **Patrimeter instance status** page compares the installed version with the latest published one. The
administrator's **browser** asks
for it, not the server: the server needs no Internet access. The browser must be able to reach this address (to allow
on the computer's firewall or proxy, if needed):

```text
https://api.github.com/repos/kartnico/patrimeter/releases/latest
```

Without access, the page says "latest version unknown"; nothing is sent but this request.

Click the stable version number to read its release notes on GitHub.
A version ahead of the stable release is shown separately. When available, the build revision follows the version.

### Unlocking the actions

The **Users** page opens **read-only**. To create, suspend, reactivate, reset or delete accounts, enter a code from
your authenticator app: the actions are unlocked for 10 minutes, or until "Lock now". Click **Actions** in the last
column of the relevant account.
While actions are locked, **Unlock the actions** takes you to the code field.
The list opens over the table without moving its rows. Press Escape or click outside to close it.
After **Delete**, **Cancel** closes both the confirmation and the action list without deleting the account.
After five failed codes, new attempts are limited for up to 15 minutes, by IP and by admin account.

“OTP” shows whether the authenticator app is enabled; “Passkeys” shows the number of passkeys.
The login stays on one line. If it is shortened, select it to read it in full.

The arrow sorts a column in either direction. The magnifying glass opens its search field. Filters can be combined;
closing a search clears only that filter.

On small screens, details and actions are grouped under each account name, without horizontal scrolling.

Account statuses are labelled: green for active, red for suspended, grey for pending activation and for demo
accounts.

### Creating a user

Without SMTP, the form asks for a login and explains how to share the activation link.

Enter an email address, or a login (3 to 40 characters) for an account without email. The account is created **without
a password**: an **activation link**, valid for 7 days and single-use, lets the user choose theirs. The link is shown
only once in the administration and is emailed when sending is set up; otherwise, pass it on yourself. At the first
sign-in, the user sets up their authenticator app, as any new account.

### Suspending, resetting, deleting

- **Suspend**: the user can no longer sign in nor use an API token until reactivated; their open sessions end and
  their data is kept.
- **Reset the TOTP**: the authenticator app and the backup codes are removed; a new app is asked at the next
  sign-in.
- **Delete**: the account and all its data are deleted **at once**, with no way back. A window asks for the account's
  identifier again.

For several accounts at once, tick the box before their identifier (**Tick all** ticks the rows the filters show),
choose the action above the table, then **Apply**: the button gives the number of accounts ticked. To delete them,
type that number again. Demonstration accounts cannot be ticked.

Each action is written to the administration log, account by account, and, when the account has an email address and
sending is set up, told to the user by email.

## 4. The command line

| Operation | Interface | Command |
|---|---|---|
| Create the administration account | `/installation` | `app:admin:setup-code` (setup code) |
| Recreate the administration account | — | `app:admin:reset` |
| List the users | Users | `app:user:list` |
| Create a user | Users (activation link) | `app:user:create` (password typed on the server) |
| Change a user's password | — | `app:user:set-password` |
| Reset the TOTP (authenticator app) | Users | `app:user:reset-2fa` |
| Suspend, reactivate, delete a user | Users | — |
| Change a functional setting | Settings | environment file ([Settings](reglages.en.md)) |
| Change a secret, the site address, the proxy | — | environment file ([Settings](reglages.en.md)) |
| Change the `AUTH_SECRET_KEY` key | — | `app:auth-secrets:rotate` ([installation](installation.en.md#rotating-auth_secret_key)) |
| Back up, restore, update | — | [Backup](backup.en.md), [Update](mise-a-jour.en.md) |

On Linux, the commands run with `runuser -u www-data -- php /srv/patrimeter/bin/console <command>`; with Docker, with
`docker compose exec app patrimeter-console <command>`. `list app` gives all the commands.

## 5. Security

- The administration account is separate from the users: it cannot open a user's portfolio or edit its balances. It
  can, however,
  delete an entire account and its data. A user cannot grant themselves administration rights.
- Its authentication secret, the saved settings and the subject of the log lines are encrypted with a subkey of
  `AUTH_SECRET_KEY`, and follow its [rotation](installation.en.md#rotating-auth_secret_key).
- The secrets (`APP_SECRET`, `AUTH_SECRET_KEY`), the site address, the proxy and the addresses the server queries
  (`UPDATE_CHECK_URL`, `CARBURE_ALLOWED_HOSTS`) can only be changed in the environment file.
- The `/admin/connexion` sign-in page is rate-limited by nginx like the other sign-in forms.
- The setup code is written to no log, and the single-use tokens of the addresses (activation link, password
  reset…) are masked in nginx's access log (`patrimeter` format). A reverse proxy must do the same
  ([installation, § 6.1](installation.en.md#61-behind-a-reverse-proxy)).
