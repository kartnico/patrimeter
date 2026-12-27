# Carbure: actual versus planned

[Carbure](https://github.com/carbure-org/Carbure) is a free, self-hosted spending tracker: it fetches your bank
transactions and sorts them into categories. Linked to **your** Carbure instance, Patrimeter compares your **actual
spending** each month with the **planned** [budget](budget.md).

## Linking your instance

1. In Carbure, the administrator turns on the **MCP server** (it is off by default).
2. In Carbure, create an **API token**: Settings, API tokens, Create. Prefer a limited lifetime (90 days, one year).
   The token starts with `cbt_` and is shown only once.
3. In Patrimeter, [My account](securite.md), **Carbure** tab: enter the address of your instance (for example
   `https://carbure.home.lan`) and the token, then **Link Carbure**.

As long as no instance is linked, the **Budget** page offers to do it too. The token is encrypted with your key and never
shown again.

![Link with Carbure](../captures/budget-carbure-ordinateur.png)

## Mapping the categories

Each Carbure spending category counts towards **one budget category**, or is **ignored**. Categories with the same
name are matched automatically; the others are chosen in **Category mapping**.

## Planned and actual

The budget page adds the **Planned and actual** section: for each category, the planned amount, the month's actual
spending and the gap. If Carbure does not answer, the budget says so and is shown anyway.

## Security

- Patrimeter only reads your Carbure instance, and never sends back what it reads there.
- The administrator can restrict the allowed instances with `CARBURE_ALLOWED_HOSTS`
  ([settings](../exploitation/reglages.md#3-main-settings)). If Carbure runs on the same machine as
  Patrimeter, its host must be named there.
- **Delete the link** erases the address, the token and the mapping. Revoke the token in Carbure as well.
