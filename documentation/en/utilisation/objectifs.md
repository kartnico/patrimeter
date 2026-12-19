# Savings goals

**Goals** menu of the main bar, between Budget and Simulation: an amount to reach by a date, and every month, Patrimeter
tells you whether you are on track. Nothing more to enter: the follow-up is computed from your monthly balances.

![Savings goals](../captures/objectifs-ordinateur.png)

## Setting a goal

Goals are created and changed in **Monthly update**, **Goals** tab: **New goal**, or a goal's name to change or delete
it.

![Goals entry](../captures/saisie-objectifs-ordinateur.png)

**New goal**:

- **Name**: "Down payment for the house", "Emergency fund"…;
- **Target** (list): **an amount**, **months of budget spending** (for instance 6 months for an emergency fund) or
  **financial independence** ([see below](#financial-independence)): in the last two cases, the amount follows each
  month the spending (needs and wants) of the [budget](budget.md). The next fields depend on this choice: **Amount
  to reach**, **Number of months of spending**, or **Yearly withdrawal rate** and **Assumed real return**;
- **Start month**: this month by default, or a past month for a goal already under way (for instance savings begun
  in January);
- **To reach by**: a month after the start month, and to come;
- **What the goal measures** (list):
    - the whole **net worth**;
    - the **net worth without the main residence**: the main residence houses you, it produces no income to draw
      from;
    - **one level of the pyramid** (for instance emergency savings): the **Pyramid level** list appears;
    - **chosen accounts** (for instance the Livret A and the LDDS): the list of **Accounts** to tick appears. A loan
      ticked counts negatively.

Only the fields useful to the choice made are shown; without JavaScript, all of them are shown, each with the case it
is for.

The **starting point** is the value measured in the start month: it fixes the trajectory. It does not change if you
then change the target or the date; it is computed again if you change the start month or what the goal measures.
Twenty goals at most.

## Financial independence

The **Financial independence** target is the capital whose withdrawals would cover your spending:

> target = spending of the month (needs and wants of the budget) × 12 ÷ withdrawal rate

With a **withdrawal rate** of 4%, it is 25 times a year of spending; the rate is chosen from 3% (33 times) to 5%
(20 times). The target is worked out again each month with the budget in force, like a target in months of spending.
It is measured by default on the **net worth without the main residence**; a rental property counts net of its loans
and according to your share.

The **assumed real return** (optional, in % a year, after inflation) is your assumption, empty by default. It adds a
second projection to the chart, in dashes and dots: each month, the measured net worth grows at the equivalent monthly
rate, (1 + return)^(1/12) − 1, then your current pace is added. The effort needed is then also given with this return:

> effort = (target − value × (1 + monthly rate)^n) × monthly rate ÷ ((1 + monthly rate)^n − 1), over the n months
> left

Indicative benchmarks, to adapt to your situation: this is not investment advice. The 4% rule is a convention of
calculation, not a guarantee; past returns are no guide to future returns. Amounts before tax and social
contributions.

## On track or off track?

Every month, for each goal:

- the **effort needed**: what is missing, divided by the months left ("you need to set aside €450 a month until
  November 2027");
- the **pace observed**: the average progress of the last six months (fewer if the goal is more recent). An average
  smooths the ups and downs of the stock market;
- the **status**, always written in words:

| Status | When |
|---|---|
| **Reached** | the amount is reached |
| **Ahead** | the pace exceeds the effort needed by at least 20 % |
| **On track** | the pace covers the effort needed |
| **To watch** | the pace covers between 80 % and 100 % of the effort |
| **Behind** | the pace covers less than 80 % of the effort, or the date has passed |
| **Too early to tell** | the goal dates from this month: the pace is measured from the next month |

If more is needed, Patrimeter tells **what is missing each month** and the **month the goal would be reached** at this
pace. If savings items of the budget go to the goal's accounts, it also compares the **planned savings** with the
effort needed.

On the **Goals** page, each goal reads as follows:

- a **ring** gives the share of the target reached ("72% reached"); a **mark** on the ring shows where the planned
  trajectory should put you this month: a ring going past the mark is ahead, one falling short of it is behind;
- the **status** as a pill, next to the name;
- **tiles** for the key figures: current amount, target and its month, effort needed and pace observed per month;
- a **chart** from the start to the target month: what is reached (solid line over a coloured area), the planned
  trajectory (dashes), the projection at the current pace (dots) and the target (thin line). On hover or touch, a
  bubble gives the amounts of the month. Under the chart, a sentence repeats the figures (screen readers, pages
  without JavaScript);
- the status of the last months.

## Where to see it

- **Goals page** (main bar): each goal, its status, its chart and its last months.
- **After the monthly entry**: a message for each goal whose status changes ("Goal "Down payment": Behind → On
  track").

Goals are encrypted like the rest of your data, and are part of the [export](donnees.md). As the server cannot read
your data outside your session, no report is sent by email: the follow-up is looked at in the application.
