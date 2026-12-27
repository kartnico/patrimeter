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
3. **Emails**: in the **Billing** settings, let Stripe tell your customers about a declined payment, the end of a trial
   or a renewal. Patrimeter does not send these messages.

Nothing else to set: Patrimeter itself prepares, at Stripe, the portal where your users change their card, read their
invoices and cancel.

## 3. Trying it, without paying

1. On the **Subscription** page, paste the test key, with a code of your authenticator app: it protects the account that
   receives the payments. Set a price per month, per year or both, tick **Charge for access to this instance**, then
   **Save**.
2. Patrimeter tries Stripe at once: it opens then closes a payment page, without charging anything, and prepares the
   portal of your users. **Check Stripe** runs this test again.
3. Create a trial account and pay with the card `4242 4242 4242 4242`, a future date and any code.

No activation key is asked for with a test key.

## 4. Moving to real payments

1. Activate your Stripe account and make the settings of [§ 2](#2-setting-up-stripe) again in live mode.
2. On the **Subscription** page, replace the Stripe key, paste your activation key and give the address of your terms of
   sale: they must then be accepted before paying.

The trial subscriptions stop there. The accounts that exist when the mode first starts keep a free access.

## 5. What your users see

| Situation | Access |
|---|---|
| New account | your prices, then Stripe's payment page; nothing else before subscribing |
| Free trial, subscription running | everything |
| Declined payment | everything, with a reminder, while Stripe retries the payment |
| Subscription over, or none but data already entered | reading and export only; everything comes back with a subscription |
| Free access | everything, with nothing to pay |

In **My account**, the **Subscription** tab says what each user pays and the date of the next payment, with three buttons:
**Change card**, **See my invoices** and **Cancel the subscription**. After a declined payment, **Pay now** leads to the
late invoice. The API and the AI agents follow the same rule.

## 6. Day to day

- **Keep track**: the **Subscription** page counts the subscribers, the trials, the late payments and the free accesses.
- **Give free access** to someone, or withdraw it: **Users** page, **Actions** menu.
- **Change a price**: it applies to the next subscribers. The others keep theirs; change it in Stripe.
- **Deleting an account** ends its subscription; Stripe keeps its invoices. **Suspending** it does not: do it in Stripe.
- **Stopping the mode** makes access free, but Stripe goes on charging: also end the subscriptions in Stripe. Your
  subscribers keep the **Subscription** tab to cancel by themselves.
- **Refund** someone or find an invoice: in Stripe.

Patrimeter reads each subscription again at least once a day. Stripe does not need to reach your server.

Stripe receives the user's email address, a technical identifier and the plan chosen. Never their net worth. Patrimeter
does not see the cards.

## 7. Your obligations

You sell a service and hold other people's data: terms of sale, online cancellation, invoices, taxes, protection of
personal data. Patrimeter and Stripe help you, but compliance is up to you: get advice.

## 8. If something goes wrong

The **Subscription** page says what is missing; meanwhile, access stays free.

- **Activation key refused**: it must bear the address of `DEFAULT_URI`, without `https://`. A change of address requires
  a new key.
- **"Stripe refused the request"**: its answer follows. It often names the permission that the key lacks.
- **"The payment service does not answer"**, for a user: **Check Stripe** says why; the details are in the application's
  [logs](supervision.en.md).
- **"The subscriptions have not been read again"**: the scheduled tasks are not running, or the Stripe key is no longer
  valid.
- **Mode switched on by the environment file** (`SUBSCRIPTION_ENABLED`): the accounts already created then get no free
  access and become read-only. Give them free access from the **Users** page.
