# Company-tier validation rules must be model-based

**Symptom if broken:** `SQLSTATE[42S02] Base table or view not found: 1146 Table 'ibiz_<tenant>.currencies' doesn't exist (Connection: tenant)` — validation fails before the controller runs.

## Rule

Any validation rule that references a **company-tier table** (per-company database
`ibiz_<tenant>_c<company>`) MUST use the model-based rule objects, which resolve on
the model's `company` connection:

```php
use Illuminate\Validation\Rule;

'code'         => ['required', 'string', 'max:10', Rule::unique(Currency::class, 'code')->ignore($this->route('currency'))],
'currency_id'  => ['required', 'integer', Rule::exists(Currency::class, 'id')],
'account_id'   => ['required', 'integer', Rule::exists(CompanyAccount::class, 'id')],
```

The string forms (`'unique:currencies,code'`, `'exists:currencies,id'`) run on the
**default** connection, which during a request is the **tenant** DB — so they hit a
table that doesn't exist there.

## Company-tier tables (model-based rules required)

`currencies`, `currency_settings` (company variant), `cash_denominations`,
`document_templates`, `items`, `item_units`, `item_variants`, `item_prices`,
`company_accounts`, `tax_categories`, `payment_methods`, `purchase_*`, `sales_*`.

## Tenant-tier tables (string rules are fine)

`users`, `accounts`, `account_groups`, `currency_settings` (tenant),
`branches`, `fiscal_years`, `roles`, `permissions` — these live in the tenant DB.

## Guarded by

`tests/Feature/MastersCurrencyRulesTest.php` asserts the model-based rule objects
are used for currencies / currency settings / cash denominations.
