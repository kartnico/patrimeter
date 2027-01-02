# First sign-in

## Trying without an account

If your instance offers the demonstration, the sign-in page shows **Try the demo**. A temporary account opens at
once, filled with fictitious data (three years of net worth, a household budget). It is deleted after 2 hours, or as
soon as you sign out. Do not enter any real data in it.

You see the same menus and the same pages as a real user. Only the security actions, the import, the family account,
Carbure and the AI agents have no effect: a message tells you so.

A **guided tour** presents the application step by step. **Stop the tour** closes it; the **My account** menu starts it
again, and reminds you when everything will be erased.

## Creating your account

1. On the sign-in page, click **Create an account**.
2. Enter your email address and a password of at least 12 characters: a phrase of several words works well. The eye
   shows what you type, a bar tells how strong it is; a password that is too weak, or found in a known data breach, is
   refused.
3. Open the confirmation email and follow its link within 24 hours. Without confirmation, the registration is
   erased: just start again.

![Sign-in page](../captures/connexion-mobile.png)

Special cases:

- **Account created by the administrator**: you receive an **activation link**, valid for 7 days, to choose your
  password. If it has expired, ask the administrator for a new one.
- **Instance without emails**: you choose a **login** (3 to 40 characters: lowercase letters, digits, `.`, `-` or
  `_`) instead of an email address, and the account is ready at once. If you forget your password, only the
  administrator can set a new one, and your data is then lost.
- **Registration closed**: ask the administrator to create your account.

## Authenticator app

The first sign-in guides you through five steps, shown at the top of the screen.

First, set up an **authenticator app** (Google Authenticator, Proton Authenticator, 1Password…): scan the QR code,
enter the 6-digit code shown, then **Enable and see my backup codes**. If the app is on this same phone, **Open the
app** hands it the key; you can also **Copy the key**, then paste it into the app.

Patrimeter then shows **ten backup codes**. Each one works only once and replaces your phone if you lose it. Keep them
somewhere safe: **Copy the codes** or **Print**.

From then on, every sign-in asks for your password, then the code from the app (or a backup code).

## Recovery key

Patrimeter then shows your **recovery key**, only once. To check that you wrote it down, it asks you to type its last
eight characters.

Your data is encrypted with a key that only your password opens. **If you forget your password, only the recovery key
gets your data back.** Keep it with your backup codes, for instance in a password manager.

## Setup

Patrimeter then asks how you track your net worth:

![How do you track your net worth?](../captures/bienvenue-organisation-mobile.png)

- **One account for the whole tax household**: you enter your properties, accounts and loans together.
  **Set up my tax household** describes the household (adults, children, joint account) and prepares the
  [household budget](budget.md).
- **A Family account to combine separate accounts**: for two people who each have their own Patrimeter account. A
  [family account](famille.md) brings their data together.

## Menus

- **On a computer**, the menus are in the left-hand bar: **Net worth**, **Budget**, **Goals**, **Simulation**,
  **Challenges** and **Monthly update**. **My account**, at the bottom, gathers the profile, security and AI agents.
- **On a phone**, the bottom bar keeps **Update** in the middle and puts the rest under **More**.
- Your **Accounts** and **Real estate** open from the buttons at the top of the **Net worth** page; the **Tax household
  and categories**, from the **Budget** page.
- The current month is shown under the logo (at the top of the screen on a phone): a click brings you back to it.

## First accounts

As long as you have no account, the **Net worth** page offers to draw your pyramid (**Let's draw your pyramid**), in two
steps: **Your tax household**, if you have not set it up yet, then **Your accounts**. Patrimeter can then ask you whose
each account is. To do without it, open **Start without setting up the household**.

Then choose how to create your accounts:

- **Answer a few questions** (recommended): one question at a time, in plain words ("Do you have money set aside,
  available right away?"), answered with a range or an exact amount. In a household of several people, each one has a
  line, and a couple has one **Jointly**. **Create my accounts** then creates the matching accounts.
- **Build my pyramid**: level by level, you enter the balance of each account you have, and its owner. **Another** adds
  an account of the same type, such as your partner's Livret A.
- **Other ways to start**: **Express entry** on a single page, [importing a CSV file](import-csv.md), or creating
  account by account ([accounts and loans](comptes.md)).

The accounts of a single person bear their first name: "Livret A · Camille". You can change these names and the owners
later, in [Accounts](comptes.md).

Do you own a home or a rental property? **Create a property** adds it, with your share and its loans
([real estate](biens.md)).

Approximate amounts are enough to start: they are marked **to refine** in the
[monthly update](saisie.md#reading-the-screen) until you correct them.

![Build my pyramid](../captures/bienvenue-pyramide-mobile.png)
![Answer a few questions](../captures/bienvenue-questions-mobile.png)
![Express entry of the first accounts](../captures/saisie-express-mobile.png)

Then, the **Challenges** page offers your **first steps**, one star each ([challenges](defis.md)).

## Theme and language

- The theme button switches between light and dark. Unless you choose, the system's theme applies.
- The language button (**FR** or **EN**) chooses **Français** or **English**. By default, Patrimeter follows your
  browser's language. Amounts follow the language: `1 234,56 €` in French, `€1,234.56` in English.

![Net worth page in the dark theme](../captures/tableau-de-bord-sombre.png)

## Installing the app

The phone icon, at the top of the screen beside the shield, opens **Install the app**. Patrimeter is then added to your
phone or your computer: an icon opens it in its own window, without an address bar.

- **On an iPhone or an iPad**, whether you use Safari, Edge or Chrome, a site cannot start the installation. Tap
  **Share**, then **Add to Home Screen** (after **View More** if needed), and finally **Add**.
- **With Edge or Chrome, on a computer or on Android**, click **Install**, then confirm. It takes an `https://` address
  and a window that is not private.
- **With Firefox, on Windows**, click the **Add tab to taskbar** icon, on the right of the address bar.
- **With Safari, on a Mac**, choose **Add to Dock** in the **File** menu.

![Installing the app on an iPhone](../captures/installation-iphone.png)

The panel recalls the steps of the browser you are using. The icon is on the sign-in page too, and it disappears in the
installed app.

The app shows the same pages as the site: it needs the server, and your amounts are not kept on the device. On an
iPhone, sign in once more in the installed app, which does not share the browser's session. To remove it, uninstall it
like any other.
