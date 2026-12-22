# Exporting and importing data

Users can export all their data into a file, then import it on another Patrimeter instance (moving, new
server): **Your data** page, from My account.

## Content of the file

UTF-8 JSON, **unencrypted**: the server decrypts the data with the key of the signed-in user. Keep it somewhere
safe and delete it after use. The export requires a recent confirmation of identity (password, 5 minutes).

```json
{
  "format": "patrimeter",
  "version": 7,
  "exported_on": "2026-11-13",
  "accounts": [
    {
      "ref": 12,
      "name": "Maison",
      "type": "residence_principale",
      "level": "residence",
      "nature": "asset",
      "opened_on": "2020-03-01",
      "closed_on": null,
      "linked_asset_ref": null,
      "loan_mode": null,
      "holder": {"key": "couple", "first_share": 500000},
      "statements": [{"month": "2026-10", "amount_cents": 32000000}],
      "shares": [{"month": "2020-03", "share_millionths": 500000}]
    }
  ],
  "budget": {
    "adults": ["Flo", "Nico"],
    "adult_birth_years": [1985, 1983],
    "children": [{"ref": 1, "name": "Eva", "birth_year": 2009}],
    "precaution_months": 4,
    "joint_account": true,
    "categories": [
      {
        "name": "Épargne du foyer",
        "group": "savings",
        "adult": null,
        "lines": [{"ref": 31, "name": "Épargne de précaution", "child_ref": null, "account_ref": 14}]
      }
    ],
    "months": [
      {
        "month": "2026-11",
        "incomes": [{"adult": 1, "amount_cents": 186000}, {"adult": 2, "amount_cents": 414300}],
        "split_rule": "fixed",
        "first_adult_share_millionths": 275000,
        "amounts": [{"line_ref": 31, "amount_cents": 30000}],
        "child_incomes": [{"child_ref": 1, "amount_cents": 45000}]
      }
    ]
  },
  "goals": [
    {
      "name": "Down payment",
      "target_cents": 2000000,
      "target_month": "2028-06",
      "scope": "accounts",
      "level": null,
      "account_refs": [14],
      "start_month": "2026-05",
      "start_cents": 600000
    }
  ],
  "indicators": [
    {
      "name": "Retraite",
      "levels": ["actions"],
      "account_refs": [14],
      "share_of_net_worth": true
    }
  ],
  "scenarios": [
    {
      "name": "Arrêt de Flo",
      "adult": 1,
      "periods": [{ "monthly_cents": 252000, "months": 12 }],
      "after_cents": 420000,
      "pause_savings": true,
      "wants_cut_percent": 30
    }
  ],
  "projections": [
    {
      "name": "Temps partiel à 50 ans",
      "horizon_years": 30,
      "monthly_saving_cents": 60000,
      "returns_bps": { "precaution": 200, "fonds_euros": 250, "actions": 600, "immobilier": 300, "exotique": 0 },
      "inflation_bps": 200,
      "withdrawal_rate_bps": 400,
      "pensions": [{ "adult": 1, "age": 64, "monthly_cents": 125000 }],
      "events": [{ "name": "Héritage", "year": 2030, "amount_cents": 5000000, "level": "actions" }]
    }
  ],
  "credits": [
    {
      "name": "Voiture de Nico",
      "price_cents": 2400000,
      "down_payment_cents": 400000,
      "months": 48,
      "rate_bps": 550,
      "value_change_bps": -1500
    }
  ]
}
```

- `ref`: identifier of the account in the file; `linked_asset_ref` refers to it for a loan linked to a
  property.
- `holder`: who holds the account in the household, `null` for the whole household. `key` is
  `adulte-1`, `adulte-2`, `enfant-<number>` (the number of the child in the budget) or `couple`, with then
  `first_share`, the part of the first adult in millionths.
- `type`: code of the account type (the same on every instance), not its number.
- Amounts in cents, shares in millionths (500,000 = 50%), as in the [API](api.en.md).
- `budget`: the household budget (user guide, Household budget page), or `null`. Adults numbered in order
  (1, then 2 for a couple); `group` is `needs`, `wants` or `savings` (50/30/20 rule); a category's `adult`: `null`
  for the shared budget, otherwise the adult's number. An item's `child_ref` and `account_ref` refer to the
  children and accounts of the file, an amount's `line_ref` to an item. `split_rule`: `income` (in proportion to
  income) or `fixed` (fixed share of the first adult, `first_adult_share_millionths`).
  `adult_birth_years` (in the order of the adults) and a child's `birth_year`: years of birth (`null` if unknown); a
  month's `child_incomes`: incomes of a child of working age (16 in the year), `child_ref` referring to the child.
  `joint_account`: `false` for a couple without a joint account (each adult pays their share of the shared expenses
  directly).
- `goals`: the [savings goals](https://docs.patrimeter.fr/en/utilisation/objectifs/). `scope` is `net` (net
  worth), `net_excl_residence` (without the main residence), `level` (level `level`) or `accounts` (accounts of the
  file, `account_refs`); the starting point (`start_month`, `start_cents`) is kept as it is. For a financial
  independence goal: `withdrawal_rate_bps`, the withdrawal rate (400 = 4%), and `assumed_return_bps`, the assumed
  real return in basis points, or `null`.
- `indicators`: the [custom indicators](https://docs.patrimeter.fr/en/utilisation/indicateurs/), their levels
  (`levels`) and their accounts of the file (`account_refs`).
- `scenarios`: the [simulation scenarios](https://docs.patrimeter.fr/en/utilisation/simulation/),
  ten at most; `adult` is the number of the adult of the budget, `periods` one or two periods (36 months in all at
  most), `after_cents` the income afterwards, `wants_cut_percent` the cut of the wants (0 to 100).
- `projections`: the long-term assumptions saved
  ([Simulation](https://docs.patrimeter.fr/en/utilisation/simulation/)), ten at most: horizon in years, monthly
  saving, yearly return of each level before inflation, inflation and withdrawal rate in basis points (250 = 2.5%),
  retirement pensions (`adult`: number of the adult, departure `age`, net amount a month) and one-off events (year,
  signed amount, level).
- `credits`: the loan scenarios saved
  ([Simulation](https://docs.patrimeter.fr/en/utilisation/simulation/)), ten at most: price, down payment, duration
  in months, yearly rate and yearly change of the value in basis points (-1500 = -15%), `null` when the item does not
  count in the net worth.
- `<`, `>`, `&`, `'` and `"` are written `\u003C`, `\u003E`…: entered text can never be taken for HTML; the file
  reads back identically.

Not exported: the user account itself (address, password, second factor, passkeys, API tokens), which is
created again on the other instance.

## Import

- Into an account that is **still empty**: the import does not merge with existing accounts, nor with a budget,
  goals, indicators or simulation scenarios already there.
- **All or nothing**: at the slightest rejection (unknown type, month outside the opening period…), nothing is
  imported and the account at fault is named.
- Same checks as the API: the data is encrypted again with the key of the importing user.
- File of 2 MB at most. nginx accepts more than 64 KB only for the imports (data, CSV, member of a family account,
  bank statement), and php-fpm accepts a file only for them (`var/uploads`).

## Family account

The same file can be imported into a [family account](https://docs.patrimeter.fr/en/utilisation/famille/),
for one of its two members at most:

- **Same checks** as the import into an empty account. All or nothing.
- The validated content is **kept as is**, encrypted with the family account's key, apart from the account's own
  accounts: it cannot be changed, and a new import **replaces** it.
- The family account's export only contains its own data.
