# Net worth and history

## Net worth

The **Net worth** page opens when you sign in. It shows your **net worth** for the month as a **pyramid**, in six
levels:

| Level | Examples |
|---|---|
| Main residence | Your home and its mortgage |
| Emergency savings | Current account, savings accounts, cash |
| Guaranteed funds | Guaranteed funds (fonds euros) of life insurance |
| Equities | PEA, securities account, unit-linked funds, PER, employee savings |
| Real estate | Rental properties, second home, land, parking space, SCPI |
| Alternative | Shares of an unlisted company, private equity, crypto-assets, gold, works of art, car |

- Each level shows its **net value** (its assets minus its loans) and its share of the total.
- The arrows and the selector change the month.
- An account with no balance for the month keeps its **last known balance**. It counts from the month it was opened
  until the month before it was closed.
- The **Accounts**, **Real estate** and **Indicators** buttons, at the top, lead to the details: [accounts](comptes.md),
  [property](biens.md), [indicators](indicateurs.md).
- Clicking a level of the pyramid highlights its lines in the tables of the page; **Escape** removes the highlight.

![Net worth page on a phone](../captures/tableau-de-bord-mobile.png)

With a [budget](budget.md), the page also shows how far you are towards **Financial independence**, with your
assumptions from [Simulation › Long term](simulation.md#in-the-long-term).

If the budget household has two people, choose **Whole household** or one person: the page then keeps only that
person's share of each account, according to the account's **holder**. In a [family account](famille.md), the choice
is between the **Whole family**, one member or the **Family's accounts**.

## Net worth trends

**Net worth trends** compares how your net worth changed over 3, 6 and 12 months with the period before: is it growing
faster or slower?

From the 20th of the month, if the current month has not been entered, the page reminds you, with a link to the
[entry](saisie.md).

## Sharing a report

**Share**, next to the month choice, opens a **report** to show your family and friends: your net worth, how it
changed over 1 month and over 1 year, the pyramid, what you own and what you owe.

![Report to share, on a phone](../captures/rapport-mobile.png)

- The report shows the levels of the pyramid, never the names of your accounts or your banks.
- **Hide amounts** keeps only the **percentages**.
- **Show my stars** adds the floor reached in your habit pyramid and your stars ([challenges](defis.md)).
- **Share the picture** opens the share sheet of your device: WhatsApp, Signal, email… Where there is none, as on some
  computers, the same button saves it.
- Patrimeter posts nothing: only the picture you share leaves your device. With the amounts, it makes them public.

![Report without amounts, in percentages](../captures/rapport-pourcentages-mobile.png)

## How your investments are split

This table compares the share of each level in your **investments** with the "balanced" allocation of
[Avenue des Investisseurs](https://avenuedesinvestisseurs.fr/allocation-patrimoniale-repartition-allocation-ideale-actifs/)
(February 2026), which inspired the pyramid:

| Level | Benchmark |
|---|---|
| Guaranteed funds | 45% |
| Equities | 25% |
| Real estate | 25% |
| Alternative | 5% (10% at most) |

The main residence and emergency savings do not count as investments.

### Since the start of the year

The next table shows how much each level has changed since the end of December. The change includes your deposits and
withdrawals, but also **gains**, **losses** and the principal repaid on loans.

## Recommendations

The **Recommendations** box reads the month's pyramid together with your [budget](budget.md):

- **Emergency savings**: how many months of spending they cover, against the household's target (3 months by default,
  set in **Tax household and categories**);
- **Pyramid**: it is built from the bottom. The box points out, for example, equities held while emergency savings
  have not reached their target, or a gap of 15 points or more with the benchmark split.

Each finding carries a word (**Alert**, **Warning**, **Good**, **Note**) and an icon, on top of its colour. Without a
budget for the month, the box invites you to enter one.

## Your position among households and adults

Two cards place your net worth:

- among **French households**, according to Insee (Histoire de vie et Patrimoine survey 2023-2024, median: €148,100);
- among **adults worldwide**, according to UBS (Global Wealth Report 2026), with thresholds converted into euros at the
  ECB rate of 31 December 2025.

**Benchmarks and source** details the thresholds. The calculation runs on your server. If you track only your own
share, your position among households is underestimated; if you track a couple, your position among adults is
overestimated.

## History

At the bottom of the page, a curve shows for each month:

- **Gross**: everything you own;
- **Debts**: what you owe;
- **Net**: the gross amount minus the debts, the only one shown if you have no loan.

Move the mouse or your finger along the curve: the figures of the month appear above it. A click keeps them, then **See
this month** opens the page of that month. With the keyboard, reach the curve with **Tab**, then read it with the arrows.

An icon marks a property added or a loan ended. **1 year**, **5 years** and **All** change the period. **Monthly
values**, below the curve, gives the same figures in a table.

**And tomorrow?** extends the curve with your [simulation](simulation.md#in-the-long-term) assumptions, in today's
euros, before tax, with a band between the low and high assumptions. Untick a one-off event (inheritance, works…) to see
what it changes.

![History, And tomorrow? period](../captures/patrimoine-demain-ordinateur.png)

> Indicative benchmarks, to adapt to your situation: this is not investment advice.
