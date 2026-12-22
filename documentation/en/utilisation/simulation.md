# Simulation

The **Simulation** menu tests assumptions without changing anything in your data. It has three tabs:

- **Hard knock**: what if one of the household's incomes fell? How long would the household hold, and which reserves
  would it draw on?
- [**Long term**](#in-the-long-term): what would your wealth become in 10 to 40 years, and when would it cover your
  spending?
- [**Loan**](#loan): what would a purchase on credit cost, and how much of your budget would it take?

> Indicative benchmarks, to adapt to your situation: this is not investment advice. Patrimeter calculates neither your
> rights (unemployment, sick leave, retirement) nor your taxes. Before a sale, a withdrawal or a loan, talk to your
> bank, your notary or a licensed adviser.

![Simulation](../captures/simulation-ordinateur.png)

## What the simulation needs

- The month's [household budget](budget.md): each adult's income, needs, wants and savings.
- Your wealth for the month. The main residence is always set aside.

## The scenarios

The **Hard knock** tab shows one card per scenario:

- three **ready-made scenarios**, for the adult who earns the most: income cut by 40% for a year; job loss (60% of the
  income for 18 months, then nothing for 6 months); no income at all;
- your **saved scenarios**.

Each card gives the status (**Covered**, **Tight** or **Critical**), the monthly shortfall and a strip of the next 36
months, in red where nothing covers the shortfall any more. A click on a card shows its results.

## Creating and setting a scenario

In **Monthly update**, **Scenarios** tab, **+ New scenario** creates a **Hard knock**, **Long term** or **Loan**
scenario. A scenario's name opens it to change it.

![Scenarios entry](../captures/saisie-scenarios-ordinateur.png)
![New scenario](../captures/saisie-scenario-nouveau-ordinateur.png)

A hard knock is set with sliders, and the results follow as you go:

| Setting | Role |
|---|---|
| **Who loses income?** | The adult concerned, for a couple. |
| **Period 1** | Their net income per month during the period, and the number of months. |
| **Period 2** (optional) | A second period, for example when benefits end. |
| **Afterwards** | Their income once the periods are over: 0 if it does not come back. |
| **How the household reacts** | Suspend the monthly saving, and cut the wants. |

To keep it, give it a **Name of the scenario**, then **Save this scenario**.

## Reading the results

- **Status**: **Covered situation** if emergency savings are enough, **Tight situation** if guaranteed funds must be
  drawn on, **Critical situation** if investments or a property would have to be sold.
- **Holding without selling anything**: the number of months that emergency savings and guaranteed funds cover.
- **Savings available, month by month**: a chart of your reserves over 36 months.

Each month, the shortfall is taken in this order: emergency savings, guaranteed funds, equities, then alternative
investments. No interest, no inflation, no tax: these are orders of magnitude.

## Suggested plan and options

**Suggested plan** describes, month by month, what the projection shows: suspend saving, cut the wants, draw on the
reserves then, if they are not enough, rent out or sell a property, the main residence as a last resort.

**Options drawn from your wealth** lists your reserves, from the most available to the most binding, with the number
of months each one would cover. For a couple, **In the couple** recalls each person's share of the joint account and
the points to check with your bank.

![Critical scenario on a phone](../captures/simulation-critique-mobile.png)

## In the long term

The **Long term** tab projects your wealth without the main residence over 10 to 40 years, in today's euros, and says
when it would cover your spending: this is **financial independence**.

![Long-term simulation](../captures/simulation-long-terme-ordinateur.png)
![Long-term assumptions](../captures/saisie-scenario-long-terme-ordinateur.png)

Your assumptions are set with sliders:

- **Horizon** and **Monthly saving** (to begin with, the budget's);
- **Assumed yearly return** of each level: **0% to begin with**, because Patrimeter suggests no figure;
- **Inflation** and **Withdrawal rate** (4% by default);
- **Retirement**: each adult's retirement age and pension, from your own estimates (their year of birth, entered with
  the household, is needed);
- **One-off events**: an inheritance, a purchase, building work…

The results give the year and age of financial independence, your wealth in 10, 20 and 30 years, and the same curves
with returns 1.5 points lower or higher. **Track as a goal** turns it into a
[financial independence goal](objectifs.md#financial-independence).

### Method of calculation

- Starting point: the net value of each level this month, without the main residence.
- Each year, each level grows by its return, net of inflation, then receives its share of the savings.
- Target: monthly spending (needs and wants) × 12 ÷ withdrawal rate. Once retired, pensions reduce the spending to
  cover by as much.
- Everything is in today's euros, before tax and social charges. Past returns are no guide to future returns.

## Loan

The **Loan** tab works out a purchase on credit: its cost, the room its monthly payment takes in your budget and its
effect on your wealth.

![Loan simulation](../captures/simulation-credit-ordinateur.png)

Three examples sized on your income serve as a starting point: **House**, **Car** and **Household appliances**. For
your own purchase, fill in **Total price**, **Down payment**, **Duration, in months**, **Yearly rate** and, if the item
keeps a value, **Change in its value, per year** (for example -15 for a car), then **Calculate**.

The results:

- **Monthly payment**, **Cost of the interest** and **Share of your income**: above 35%, current loans included, banks
  rarely lend;
- the status: **Covered situation** if the budget absorbs the payment, **tight** if the wants must be cut,
  **critical** if money would be missing every month;
- **Your net worth while the loan runs**: your net worth with and without the purchase. The gap is what the purchase
  costs: the interest and the value lost.

The calculation counts neither borrower insurance nor fees. To keep a purchase, give it a **Name of the scenario**, then
**Save**.

A loan commits you and must be repaid: check that you can afford the repayments before committing yourself.
