# My account

The **My account** button (profile icon), at the bottom of the left bar on a computer or at the top right on a phone,
opens the account menu: **My profile**, **AI agents** (if the administrator has enabled them, see
[API and MCP](api.md)), **Documentation** and **Sign out**.

The **My account** page gathers all the settings, in tabs:

| Tab | For |
|---|---|
| Profile | Address, password, [entry reminder](#entry-reminder), [language of the emails](#language-of-the-emails), [your data](donnees.md), [deleting the account](#deleting-your-account) |
| Sign-in and security | Second factor, passkeys, [open sessions](#open-sessions), [trusted browsers](#trusted-browsers), sign-in log |
| Accounts | Your [accounts and loans](comptes.md) |
| Real estate | Your [properties](biens.md) |
| Tax household and categories | The household and the categories of the [budget](budget.md) |
| Carbure | The link with [Carbure](carbure.md) |
| AI agents | The tokens and applications of the [API and the MCP service](api.md) |
| Subscription | Your subscription, if the administrator [charges for access](../exploitation/abonnement.md): next payment, card, invoices, cancellation, withdrawal |

![My account page, Profile tab](../captures/securite-ordinateur.png)

Sensitive actions (changing the authenticator app, creating a token, exporting your data, deleting the account…) ask
you to **confirm your identity** with your password, for 5 minutes.

![My account page, Sign-in and security tab](../captures/securite-connexion-ordinateur.png)

An email warns you of every security change. If you did not make it, the email says what to do.

## Your encrypted data

Your accounts, balances, properties, budget, goals and scenarios are encrypted with a key that belongs only to you,
locked by your password. The shield says so, on the sign-in page then at the top right of every page; a click on it
details what is protected. The technical details are in [Encryption](../exploitation/encryption.md).

## Open sessions

**Open sessions**, in the **Sign-in and security** tab, lists every device where you are signed in. A session closes by
itself after 30 minutes without activity, and at the latest 12 hours after signing in.

**Sign out** closes one session; **Sign out my other sessions** closes all of them except yours. If you do not
recognise a device, sign it out, then change your password.

## Trusted browsers

When signing in, **Trust this browser for 30 days** stops asking for the verification code on that browser for 30 days.
Never tick it on a shared computer.

**Trusted browsers**, in the **Sign-in and security** tab, lists them; **Remove** removes one. Changing your password
removes them all.

## Entry reminder

In the Profile tab, **Entry reminder** sends you an email, with a link to the entry, if the balances of the month are not
entered yet. Answer **When?**:

| Choice | Examples |
|---|---|
| **Never** | no email (initial setting) |
| **Every month, on a set date** | the 25th, the last day |
| **Every month, on a day of the week** | the first Monday, the last Friday |
| **Every week** | every Monday, as long as the month is not entered |

Choose the time too, from 7:00 to 21:00. Once the setting is saved, **Next reminder** gives its date. The reminder contains
no amount; a link at the bottom of the email turns it off.

Add the sender's address, shown in the section, to your contacts so that the reminder does not land in spam.

The reminder and the language of the emails, below, only apply to accounts that have an email address, on an instance
that sends emails.

## Language of the emails

In the Profile tab, **Language of the emails**: **Français**, **English**, or the language of the interface when the
email is sent (by default).

## On a phone

The bottom bar keeps four entries: **Net worth**, **Budget**, **Update** in the middle, and **Goals**. The other pages
are under **More**.

## Deleting your account

In the **Profile** tab, **Delete my account**: confirm your identity, type the email address of your account (or its
login, if it was created without an address), then confirm.

- Everything is deleted, and nothing can be recovered, not even by the administrator: **export your data first** if
  you want to keep it ([your data](donnees.md)).
- An email confirms the deletion.
- Data exported to a family account stays there: that account removes it.

## Forgotten password

**Forgotten your password?**, on the sign-in page, sends a link valid for 30 minutes. Nothing received after a few
minutes? Check the address shown on the screen and your spam folder, then **Ask for another link**. If your instance
sends no emails, or if your account has no address, ask the administrator for this link. Then:

- **with your recovery key**: you choose a new password, and your data is kept;
- **without it**: you get your access back, but **the data is lost**. Nobody, not even the administrator, can
  recover it.

With a passkey that unlocks your data, no link is needed: sign in with it, then, in the **Profile** tab, **Password**
section, choose **Confirm with a passkey (FIDO2)**. Your old password is no longer asked for.

## Lost phone

Sign in with a **backup code**, then change the authenticator app in My account. Without a backup code, the
administrator can reset your second factor, after checking your identity.
