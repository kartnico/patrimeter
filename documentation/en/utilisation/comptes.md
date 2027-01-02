# Accounts and loans

An **account** is something you own (current account, savings account, life insurance, PEA…), a **loan** something you
owe (mortgage, consumer loan…). You manage them from the **Accounts** button, at the top of the **Net worth** page.
Properties have their own page: [real estate](biens.md). To create many accounts at once from a spreadsheet:
[CSV import](import-csv.md).

The list sorts your accounts by pyramid level, with their balance for the month and their status: **entered** this
month, or **carried over** (last known balance). A loan is marked **owed**. An account's name opens its page.

![List of accounts](../captures/comptes-ordinateur.png)

## Adding an account or a loan

Click **+ Add**, at the top of the **Net worth** page or of the list of accounts, then choose what you are adding:
current account, savings account, life insurance, PEA, loan, gold… You can also type it in **Search** ("LDDS", "car",
"loan"): Enter opens the first suggestion.

![What you can add](../captures/ajouter-ordinateur.png)

The form only asks for the essentials:

| Field | Purpose |
|---|---|
| Type | The exact type (Livret A, LDDS, LEP…): it gives the pyramid level |
| Name | Optional, what you call it ("Marie's Livret A"); left empty, the name of the type |
| Current balance | Optional: the balance of the current month. For a loan, the **outstanding principal** |
| Financed property | For a loan, the property it paid for, if it is already in Patrimeter |
| Holder | Who it belongs to: the couple (with each partner's share), one adult or a child. Offered as soon as the household has two people |
| More details | Opening date (the account joins your net worth from this month) and pyramid level, already filled in |

![New account](../captures/nouveau-compte-ordinateur.png)

Good to know:

- For a loan, enter the **outstanding principal**, as a positive amount: Patrimeter subtracts it from the level.
- For a valuable item (gold, jewellery, watch, car…), enter its estimated resale value; it counts in the Alternative
  level.
- Manager or partner of a company: choose **Business**, then **Shares of an unlisted company** or **Shareholder current
  account**.
- Nothing matches? **Other** shows every type, with the level and the nature to choose: **asset** (what you own) or
  **liability** (what you owe).

## Monthly balances

An account's page starts with its last known balance, and lists the others month by month. **Add or correct the
balance** corrects a past month. For the current month, the [monthly update](saisie.md) is quicker: every account on a
single screen.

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
