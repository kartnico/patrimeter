# Charging for access

Do you host Patrimeter for others and want them to pay? The **subscription mode** asks them for a subscription when they
create their account, paid into **your** [Stripe](https://stripe.com/) account. It is off by default, and the
demonstration stays free.

To switch it on: in the administration, **Settings** page, **Subscription** section, **Set up the subscription** button.
The page that opens follows five steps, ticks those that are done and says what is missing.

![Administration: setting up the subscription](https://docs.patrimeter.fr/en/captures/administration-abonnement-ordinateur.png)

## 1. What you need

- An instance in `https://`, with registration open and the scheduled tasks running
  ([Linux](installation.en.md#7-services), [Docker](docker.en.md#4-starting)).
- A Stripe account.
- The [sending of emails](reglages.en.md#5-in-the-administration) set up: your subscribers receive their contract and their
  confirmations by email.
- For real payments, an **activation key**: bought once on
  [patrimeter.fr](https://patrimeter.fr/en/activation.html), it is valid for the exact address of one instance
  (`DEFAULT_URI`) and never expires.

The key funds the development of Patrimeter, which remains free software under the MIT license, subscription mode
included.

## 2. Setting up Stripe

Stripe keeps the trial run and the real payments apart: make these settings first in a **test environment**, then, later
on, in **live mode**.

1. **The key**: in **Developers > API keys**, click **Create a secret key** and choose its permissions: write on
   *Checkout Sessions*, *Customer portal*, *Customers*, *Prices*, *Products* and *Subscriptions*, nothing else.
2. **Declined payments**: by default, Stripe tries them again for two weeks, then cancels the subscription. Keep this
   setting (**Billing > Revenue recovery > Retries**): otherwise, a user who no longer pays keeps their access.
3. **Emails**: in the **Billing** settings, let Stripe tell your customers about a declined payment and the end of a
   trial. Patrimeter does not send these two messages; it sends [the others](#7-the-emails-sent).

Nothing else to set: Patrimeter itself prepares, at Stripe, the portal where your users change their card and read their
invoices.

### Who collects the payments?

In step 2 of the **Subscription** page, choose who collects: you, or Stripe in its own name (*Managed Payments*).

| | You | Stripe, in its own name |
|---|---|---|
| Payment page | your public name | Link, a brand of Stripe, and your public name |
| Bank statement | your own wording | `LINK.COM*`, then your own wording |
| VAT | up to you | taken out of your prices, then paid by Stripe |
| Disputes | up to you | handled by Stripe |
| Refunds | you only | you; or Stripe, without your agreement, for 60 days |
| Fees | those of Stripe | the same, plus 3.5% of each payment (in January 2027) |

**In both cases, you remain the seller**: [Stripe's contract](https://stripe.com/legal/managed-payments) says so. Your
terms of sale, your identity and your consumer mediator are therefore still required.

Stripe does not accept every account nor every country
([conditions](https://docs.stripe.com/payments/managed-payments/eligibility)): **Check Stripe** tells you. A change
applies to the next subscribers; the others keep the plan they started with.

## 3. Trying it, without paying

1. On the **Subscription** page, paste the test key, enter a code of your authenticator app, then **Save the key**.
2. Set a price per month, per year or both, tick **Charge for access to this instance**, then **Save**. Patrimeter tries
   Stripe at once: it opens then closes a payment page, without charging anything, and prepares the portal of your
   users. **Check Stripe** runs this test again.
3. Create a trial account and pay with the card `4242 4242 4242 4242`, a future date and any code.

No activation key is asked for with a test key.

## 4. Your terms of sale

Paste their text in step 3 of the **Subscription** page, without formatting, in French and if possible in English. Your
users read and accept them before paying, then receive them in full by email: in France, a mere link is not enough.
They stay one click away from every page, at the bottom of the screen.

They say at least:

- who sells: name, address, phone number and email address;
- what is sold, the price, the free trial, the duration and the renewal;
- how to cancel, and how to withdraw from the contract within fourteen days;
- what becomes of personal data;
- the legal warranties, and your consumer mediator.

End with the withdrawal form, whose model is set by the
[French consumer code](https://www.legifrance.gouv.fr/codes/article_lc/LEGIARTI000045418600):

```text
(Veuillez compléter et renvoyer le présent formulaire uniquement si vous
souhaitez vous rétracter du contrat.)

À l'attention de [votre nom, votre adresse et votre adresse e-mail] :

Je/nous (*) vous notifie/notifions (*) par la présente ma/notre (*)
rétractation du contrat portant sur la vente du bien (*)/pour la prestation de
services (*) ci-dessous :

Commandé le (*)/reçu le (*) :
Nom du (des) consommateur(s) :
Adresse du (des) consommateur(s) :
Signature du (des) consommateur(s) (uniquement en cas de notification du présent
formulaire sur papier) :
Date :

(*) Rayez la mention inutile.
```

These texts are entered in the administration only. Without them, **address of a page** shows your terms before the
payment, but the email only gives their link.

## 5. Moving to real payments

1. Activate your Stripe account and make the settings of [§ 2](#2-setting-up-stripe) again in live mode.
2. On the **Subscription** page, paste the live key and a code, then **Replace the key**. Then paste your activation key
   and check your terms of sale.

The trial subscriptions stop there. The accounts that exist when the mode first starts keep a free access.

## 6. What your users see

| Situation | Access |
|---|---|
| New account | your prices, then Stripe's payment page; nothing else before subscribing |
| Free trial, subscription running | everything |
| Declined payment | everything, with a reminder, while Stripe retries the payment |
| Subscription over, or none but data already entered | reading and export only; everything comes back with a subscription |
| Free access | everything, with nothing to pay |

In **My account**, the **Subscription** tab says what each user pays and the date of the next payment, with three buttons:
**Change card**, **See my invoices** and **Cancel my contract**. After a declined payment, **Pay now** leads to the late
invoice. The API and the AI agents follow the same rule.

- **Cancel my contract**: the user gives their name, checks a summary, then confirms. They keep their access until the end
  of the period paid or of the trial, and can resume their subscription until then.
- **Withdraw from the contract here**: the link shows during the fourteen days that follow the subscription, until the next
  working day if the last one is a Saturday, a Sunday or a public holiday. The subscription stops at once.

These requests count right away. If Stripe does not answer, Patrimeter repeats them every hour.

## 7. The emails sent

| When | What Patrimeter sends |
|---|---|
| On subscribing | the contract: price, dates, right to withdraw and the whole terms of sale |
| 45 days before a yearly renewal | the last day to refuse the renewal, in a frame |
| On cancelling | the confirmation, with the day of the end |
| On withdrawing | the receipt, with the date and time; and for you, at the `ADMIN_EMAIL` address, whom to refund |

A contract or a renewal notice that could not leave is tried again every day.

## 8. Day to day

- **Keep track**: the **Subscription** page counts the subscribers, the trials, the late payments and the free accesses.
- **Give free access** to someone, or withdraw it: **Users** page, **Actions** menu.
- **Replace or remove the Stripe key**: step 1 of the **Subscription** page, with a code of your authenticator app. Then
  delete the former key at Stripe.
- **Change a price**: it applies to the next subscribers. The others keep theirs; change it in Stripe.
- **Deleting an account** ends its subscription; Stripe keeps its invoices. **Suspending** it does not: do it in Stripe.
- **Stopping the mode** makes access free, but Stripe goes on charging: also end the subscriptions in Stripe. Your
  subscribers keep the **Subscription** tab to cancel by themselves.
- **Refund a withdrawal**: the **Subscription** page lists those of the last 30 days, with the deadline and the link to
  Stripe. During the free trial, there is nothing to refund.
- **Refund** anyone else or find an invoice: in Stripe.

Patrimeter reads each subscription again at least once a day. Stripe does not need to reach your server.

Stripe receives the user's email address, a technical identifier and the plan chosen. Never their net worth. Patrimeter
does not see the cards.

## 9. Your obligations

Patrimeter follows the steps that the French consumer code asks for to sell a subscription online to private individuals:
order, confirmation, withdrawal, cancellation and renewal. The rest is up to you: the content of your terms, a consumer
mediator, refunds, invoices, taxes and the protection of personal data. Get advice, above all if you sell outside France.

## 10. If something goes wrong

The **Subscription** page says what is missing; meanwhile, access stays free.

- **Activation key refused**: it must bear the address of `DEFAULT_URI`, without `https://`. A change of address requires
  a new key.
- **"Stripe refused the request"**: its answer follows. It often names the permission that the key lacks.
- **"The payment service does not answer"**, for a user: **Check Stripe** says why; the details are in the application's
  [logs](supervision.en.md).
- **"Emails do not leave"**: set up their sending in the administration; the contracts that are waiting then leave.
- **"The subscriptions have not been read again"**: the scheduled tasks are not running, or the Stripe key is no longer
  valid.
- **Mode switched on by the environment file** (`SUBSCRIPTION_ENABLED`): the accounts already created then get no free
  access and become read-only. Give them free access from the **Users** page.
