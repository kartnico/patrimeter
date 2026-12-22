# Accounts and loans

An **account** is something you own (current account, savings account, life insurance, PEA…), a **loan** something you
owe (mortgage, consumer loan…). You manage them from the **Accounts** button, at the top of the **Net worth** page.
Properties have their own page: [real estate](biens.md). To create many accounts at once from a spreadsheet:
[CSV import](import-csv.md).

The list sorts your accounts by pyramid level, with their balance for the month and their status: **entered** this
month, or **carried over** (last known balance). A loan is marked **owed**. An account's name opens its page.

![List of accounts](../captures/comptes-ordinateur.png)

## Creating an account

Click **+ New account**, then fill in:

| Field | Purpose |
|---|---|
| Name | What you call it ("Marie's Livret A") |
| Type | Savings account, PEA, life insurance, loan, gold, car… The type suggests the level and the nature; type a few letters to filter the list |
| Pyramid level | Main residence, emergency savings, guaranteed funds, equities, real estate or alternative |
| Nature | **Asset** (what you own) or **liability** (what you owe) |
| Holder | Who it belongs to: the couple (with each partner's share), one adult or a child. Offered as soon as the household has two people |
| Opening date | The account joins your net worth from this month |
| Current balance | Optional: the balance of the current month |

![New account](../captures/nouveau-compte-ordinateur.png)

Good to know:

- For a loan, enter the **outstanding principal**, as a positive amount: Patrimeter subtracts it from the level.
- For a valuable item (gold, jewellery, watch, car…), enter its estimated resale value; it counts in the Alternative
  level.
- Manager or partner of a company: types **Shares of an unlisted company** and **Shareholder current account**.

## Monthly balances

An account's page lists its balances month by month. **Add or correct the balance** corrects a past month. For the
current month, the [monthly update](saisie.md) is quicker: every account on a single screen.

### Reading a bank statement

Instead of copying a balance, **Or read the balance of a bank statement** reads the file your bank exports in the
**OFX** (or QFX) or **CAMT.053** format. Patrimeter fills in the month and the amount: check them, then save. For a
loan, the negative balance of the statement becomes the outstanding principal.

The **QIF** and **CSV** files of banks only contain the transactions, not the balance: export an OFX or CAMT.053
statement instead.

## Closing, reactivating, deleting

- **Archive**, with a closing date: the account no longer counts from the month it was closed, but its history
  stays.
- **Reactivate the account**: puts an archived account back into use.
- **Delete permanently**: the account and all its balances disappear, history included.
