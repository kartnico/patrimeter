# Simulation

**Scenarios** menu of the main bar, between Goals and Challenges: what if one of the household's incomes fell? From your
budget and your wealth of the month, Patrimeter projects the next 36 months: how long the household would hold, in which
order to draw on your reserves, and what you could decide. Nothing in your data is changed.

> **Not investment advice.** Indicative landmarks, to adapt to your situation: this is not investment advice. Before
> a sale or a withdrawal, talk to your notary, your bank or a licensed adviser. The amounts are yours: Patrimeter
> calculates neither your rights (unemployment, sick leave, disability) nor taxes.

![Simulation](../captures/simulation-ordinateur.png)

## What the simulation needs

- The [household budget](budget.md) in force this month: each adult's net income and the three groups of the
  50/30/20 rule (needs, wants, savings). Without a tax household or a budget, the page asks you to set them up.
- The wealth of the month: emergency savings, guaranteed funds, equities, alternative assets and
  [properties](biens.md), counted for your share and net of their loans. The main residence is always kept apart.

## The scenarios

At the top of the **Simulation** page, one card per scenario:

- three **ready-made scenarios**, about the adult who earns the most: income cut by 40% for a year (sick leave,
  part-time); job loss, 60% of the income for 18 months then nothing for 6 months; no income at all. The monthly
  savings are paused and the wants stay whole;
- your **saved scenarios**, ten at most, encrypted like the rest of your data and included in the
  [export](donnees.md).

Each card gives the status (**Covered**, **Tight** or **Critical**, with an icon and the word), the lowest household
income, the monthly shortfall, a strip of the 36 months and the month the reserves run out. On the strip, each month
takes the shade of the reserve drawn on, in one blue, darker and darker (lighter in the dark theme) from the emergency
savings to the investments: they are told apart by their intensity, whatever your colour vision. A month nothing covers
is red, a month with nothing to draw on stays grey. A click on a card shows its results, on the whole width, under the
cards. **Manage the scenarios** leads to the entry of your scenarios.

## Creating and setting a scenario

Your scenarios are created and changed in **Monthly update**, **Scenarios** tab, like the [goals](objectifs.md): the
list of your scenarios, with the status of each; the name of a scenario opens its settings. **+ New scenario** creates
one from the first ready-made scenario; **Start from a ready-made scenario** offers the three as a starting point.

![Scenarios entry](../captures/saisie-scenarios-ordinateur.png)

| Setting | Role |
|---|---|
| **Who loses income?** | The adult concerned, for a couple. |
| **Period 1** | Their net income a month during the period, and the number of months. |
| **Period 2** (optional) | A second period (end of benefits, part-time…): 0 months for none. |
| **Afterwards** | Their income once the periods are over: 0 if it does not come back. |
| **How the household reacts** | Pause the monthly savings, and cut the wants by 0 to 100%. |

The settings use sliders, to the euro: the results follow as you move them. Without JavaScript, **Simulate** works them
out again. Choosing the other adult reloads the page, with their bounds and first name. Your amounts never go through
the address of the page (neither the server's logs nor the browser's history): a bookmark opens a ready-made or saved
scenario again, not settings in progress. On a computer, the settings stay on the left of the results; on a phone, the
results follow the settings.

To keep a scenario, give it a name (**Name of the scenario**), then **Save this scenario**. A saved scenario can be
changed (**Save the changes**), copied (**Save as a new scenario**) or deleted (**Delete this scenario**, after
confirmation). Once saved, the list of your scenarios is shown; the Simulation page shows it among the others.

## Reading the results

- **Status**: **Covered situation** when the emergency savings are enough, **Tight situation** when the guaranteed
  funds must be drawn on too, **Critical situation** when investments or a property would have to be sold.
- **Lowest household income** (over the 36 months), **Shortfall in the worst month** and **Holding without selling
  anything**: the number of months the emergency savings and the guaranteed funds cover.
- **Savings available, month by month**: the emergency savings, the guaranteed funds, then the equities and alternative
  assets, stacked, in the three shades of blue of the cards' strip; a red mark below the axis shows each month that no
  financial reserve covers any more. **See the figures month by month** opens the table of the 36 months.

The calculation, every month: the incomes of the budget, the one of the adult concerned replaced by the scenario's,
against the spending (needs, wants after the cut, savings unless paused). The shortfall is drawn in order: emergency
savings, guaranteed funds, equities, then alternative assets; a month in which the incomes exceed the spending rebuilds
the emergency savings. No interest, no inflation, no tax: orders of magnitude.

## Suggested plan and options

**Suggested plan**: what the projection shows, month by month, with the calendar month, in the conditional: the savings
paused and the wants cut, the emergency savings, partial withdrawals from the guaranteed funds (in the first month they
are drawn on), selling part of the investments. When the financial reserves are no longer enough, real estate comes in
this order, each step only when the previous ones are not enough: selling back shares of paper real estate, letting out
or selling a property other than the main residence (six months before the money is needed, because it takes several
months), then the main residence, as a last resort. A property is named only when it is the only one of its kind: the
plan does not choose between several. When the income comes back above the spending, the plan says the surplus would
rebuild the emergency savings first.

**Options drawn from your wealth**: your own reserves and properties, from the most available to the most binding,
with the number of months each one would cover at the shortfall of the worst month: the budget (savings paused, wants
cut, and what is still possible), the emergency savings, the guaranteed funds, the equities, the alternative assets,
paper real estate (SCPI, OPCI, SIIC, SCI: shares sold back within a few weeks to a few months), the properties other
than the main residence, then the main residence, **Not needed** while the other options are enough.

**In the couple**: each one's share of the joint account (split by income or fixed, on the
[budget entry](budget.md) page) and, if you have loans, the points to check with your bank (pause or lower repayments,
borrower's insurance).

![Critical scenario on a phone](../captures/simulation-critique-mobile.png)
