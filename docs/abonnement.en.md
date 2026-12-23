# Charging for access

Do you host Patrimeter for others and want them to pay? The **subscription mode** asks them for a subscription when they
create their account, paid into **your** [Stripe](https://stripe.com/) account. It is off by default, and the
demonstration stays free.

## 1. What you need

- An instance in `https://`, with registration open and the scheduled tasks running
  ([Linux](installation.en.md#7-services), [Docker](docker.en.md#3-starting)).
- A Stripe account.
- For real payments, an **activation key**: bought once on
  [patrimeter.fr](https://patrimeter.fr/en/activation.html), it is valid for the exact address of one instance
  (`DEFAULT_URI`) and never expires.

The key funds the development of Patrimeter, which remains free software under the MIT license, subscription mode
included.

## 2. Trying it, without paying

1. In Stripe, in **test mode**, create a restricted secret key (**Developers > API keys**), with write permission on:
   *Checkout Sessions*, *Customer portal*, *Customers*, *Prices*, *Products* and *Subscriptions*.
2. In the administration, **Settings** page, **Subscription** section: paste this key, set a price per month, per year
   or both, tick **Charge for access to this instance**, then **Save**.
3. **Check the Stripe key** says whether Stripe accepts it.
4. Create a trial account and pay with the card `4242 4242 4242 4242`, a future date and any code.

No activation key is asked for in test mode.

## 3. Moving to real payments

1. In Stripe, activate your account, then save the settings of the **customer portal** once (**Settings > Billing >
   Customer portal**), with cancellation allowed: your users go there to stop.
2. Create a live key, with the same permissions as the test one.
3. In the **Subscription** section, replace the Stripe key, paste your activation key and give the address of your terms
   of sale: they must then be accepted before paying.

The subscriptions of the test mode stop there. The accounts that exist when the mode first starts keep a free access.

## 4. What your users see

| Situation | Access |
|---|---|
| New account | the price, then Stripe's payment page; nothing else before subscribing |
| Free trial, subscription running | everything |
| Payment refused | everything, with a reminder, while Stripe tries the payment again |
| Subscription over | reading and export only; everything comes back if they subscribe again |
| Free access | everything, with nothing to pay |

The API and the AI agents follow the same rule. In **My account**, the **Subscription** tab leads to Stripe's portal:
card, invoices and cancellation.

## 5. Day to day

- **Give free access** to someone, or withdraw it: **Users** page, **Actions** menu.
- **Change a price**: it applies to the next subscribers. The others keep theirs; change it in Stripe.
- **Deleting an account** ends its subscription; Stripe keeps its invoices. **Suspending** it does not: do it in Stripe.
- **Stopping the mode** makes access free, but Stripe goes on charging: also end the subscriptions in Stripe.
- **Refund** someone or find an invoice: in Stripe.
- Patrimeter reads each subscription again at least once a day. Stripe does not need to reach your server.

Stripe receives the user's email address, a technical identifier and the plan chosen. Never their net worth. Patrimeter
does not see the cards.

## 6. Your obligations

You sell a service and hold other people's data: terms of sale, online cancellation, invoices, taxes, protection of
personal data. Patrimeter and Stripe help you, but compliance is up to you: seek advice.

## 7. The mode is not running

The **Subscription** section says what is missing; meanwhile, access stays free.

- **Activation key refused**: it must be for the address in `DEFAULT_URI`, without `https://`. A change of address
  requires a new key.
- **"The payment service does not answer"**: Stripe's answer is in the [logs](supervision.en.md) of the application,
  often a permission the key lacks.
