# Challenges and stars

**Challenges** menu of the main bar: your **pyramid of habits**, five floors built from the base, and stars for good
habits (entering your balances every month, keeping your budget, holding emergency savings, moving towards your goals,
protecting your account). Nothing more to enter: everything is computed from your data.

> **Not investment advice.** Indicative benchmarks, to adapt to your situation: this is not investment advice. No
> challenge rewards a return, the share of shares or cryptocurrencies, a product or more risk, and Patrimeter never
> compares you with the other users.

![Challenges and stars](../captures/defis-ordinateur.png)

## The pyramid of habits

Each floor stands on the one below. From the base to the top:

1. **Take stock**: enter the balances of a first month;
2. **Find the rhythm**: enter the balance of all your accounts for three months;
3. **Build a safety net**: hold as many months of spending in your emergency savings as your target;
4. **Lighten your loans**: have no consumer loan left to repay;
5. **Build**: reach a savings goal and enter twelve months in a row.

The pyramid is worked out again **every month** from your entries. Each floor states its state in words:

- **Built**: its condition is met, as are those of every floor below;
- **Under construction**: the first floor that does not hold, the one to work on; the part already done is coloured,
  for instance "2 of 4" months of spending set aside;
- **To rebuild**: a floor you had already reached that no longer holds, for instance emergency savings back under your
  target. The floors above wait until it holds again; your stars stay earned;
- **Later**: a higher floor, not reached yet.

At the top of the page, the total of your stars. Each floor carries its number, from 1 at the base to 5 at the top, and
the colour of the level at the same height in the pyramid of the **Net worth** page: pale until it is built. Next to the
pyramid, the details of a floor: its number, its state, its condition, a bar for the floor under construction when it
can be counted (months entered, months of spending set aside…) and its challenges. It first shows the floor under
construction (or to rebuild); move the mouse over another floor, or touch it on a phone, to show that one.

## The challenges

Each challenge belongs to a floor and gives up to three stars, at thresholds (five for **First steps**, two for
**Protected account**):

| Floor | Challenge | One star | Two stars | Three stars |
|---|---|---|---|---|
| Take stock | **First steps** | one star per step done, five in all (see below) | | |
| Find the rhythm | **Months entered in a row** | 3 months in a row | 6 months in a row | 12 months in a row |
| Find the rhythm | **Wealth up to date** | 1 month where every account has its balance entered | 6 months | 12 months |
| Find the rhythm | **Budget entered** | 1 month of budget entered | 3 months | 6 months |
| Build a safety net | **Emergency savings** | 1 month of spending set aside | half of your target | your target |
| Build a safety net | **Protected account** | a passkey | a second one, as a backup | |
| Lighten your loans | **No consumer loan** | 1 month without a consumer loan | 6 months in a row | 12 months in a row |
| Build | **Savings goal** | 25 % of your most advanced goal | 50 % | 75 % |
| Build | **Savings rate kept** | 1 month at the rate you aim at | 3 months in a row | 6 months in a row |

- A month counts in the **months entered in a row** as soon as at least one balance is entered in it (not only carried
  over). As long as the current month is not entered, the streak goes on from the previous month. **One missed month
  per calendar year is forgiven**, if it follows an entered month: the page says whether it is still available this
  year.
- The **emergency savings** are measured in months of spending (needs and wants) of the [budget](budget.md), and the
  target is that of the tax household (6 months by default). Without a household or a budget, the challenge says so.
- The **savings goal** follows your most advanced [goal](objectifs.md). Without a goal, the challenge says so.
- The **savings rate kept** counts the months in a row where the [budget](budget.md) in force plans savings at least
  equal to the rate **you** choose under this challenge (from 5 % to 50 %): Patrimeter suggests none. Without a rate
  chosen, or a budget, the challenge says so. A month without a budget entered takes the previous month's, as in the
  budget.

Each challenge shows its stars ("★★☆ 2 of 3") and two boxes: **Where you stand**, its measure this month ("Months of
spending set aside: 2"), and **What is left to do** for the next star, for instance "For the 3rd star: 2 more months of
spending to set aside."; a challenge that must first be made measurable says what to do. **Rule of the challenge**
unfolds what it rewards. A challenge with all its stars earned shows **Challenge completed**.

**A star earned is never lost**: if a streak stops or a balance falls, the stars already earned stay. What can go
down is the pyramid: a floor that no longer holds is to rebuild.

## Your year

Under the pyramid, the twelve months of the year: **entered** (ticked), **forgiven** (the missed month of the year that
the streak forgives), **missed**, **to enter** (the current month) or later. The card counts the months entered and
gives the current streak. A click on a month, up to the current one, opens its entry. **In review** followed by the
previous year shows past years, back to your first entry.

## After the monthly entry

After **Save … balances** for the month, the **Net worth** page opens on a card, once: your months entered in a row,
the pyramid whose floor under construction fills up, and the **new stars** earned since the last announcement, for
instance "Months entered in a row: 1 of 3". **See my pyramid** leads to the Challenges page. Looking at the Challenges
page or the API first does not make the stars to announce disappear. If you turn the challenges off, the entry stays
available without this card; your stars and the pending announcements are kept for when you turn them back on.

The net worth card also shows the number of floors built and your stars, with a link to the Challenges page. The total
of the stars still gives a level, from 1 to 6, read by the [API](api.md) only.

## Saver style

The **style**, optional, is chosen in **My profile**, **Challenges and stars** section: **Ant** (a little every month),
**Project** (a dated project), **Home** (the home and its loan first) or **Horizon** (the long term). It only changes
the order of the challenges of a same floor; it says nothing about what you should buy nor about the risk to take. The
pyramid is not a risk profile test.

## "First steps" card

On the **Net worth** page, as long as the five first steps have not been done once, a card lists them with a link to
each: describe your household, create your accounts, enter the month's balances, add your home or a property, set a
first savings goal. Each step is worth a star, counted as soon as the card is shown. As long as you have not chosen a
saver style, the card offers it. **Hide this card** removes it; the Challenges page brings it back.

## AI agents

The challenges can also be read through the [API and the MCP service](api.md) (`GET /api/v1/challenges`,
`get_challenges` tool), with the same notice: this is not investment advice.

## Turning the challenges off

At the bottom of the Challenges page, or **My account > My profile**, **Challenges and stars**
section: **Turn off challenges and stars** removes the page from the navigation, the "First steps" card and the card
that follows the monthly entry. Your stars are kept; **Turn on challenges and stars** brings them back.

The administrator can also remove them for the whole instance (`GAMIFICATION=false`,
[installation](../exploitation/installation.md#3-configuring)).
