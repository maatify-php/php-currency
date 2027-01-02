# Currency schema

This directory holds the package-owned SQL persistence contract for
`maatify/php-currency`. The root [Package Reference](../CURRENCY_PACKAGE_REFERENCE.md)
owns the stable public package contract; this file indexes and explains the SQL
asset.

## Files

| File | Purpose |
|---|---|
| [`currency.sql`](currency.sql) | Creates exactly the two Currency tables. Use this for new installations. |

## Requirements

- MySQL `8.0.16` or later. The minimum is part of the storage contract because
  the schema relies on enforced `CHECK` constraints.
- InnoDB, `utf8mb4`, `utf8mb4_unicode_ci`.
- Direct PDO access with `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` is the
  intended runtime. Driver availability alone does not establish database
  support.

## Install

Apply the file to an empty database using a credential that may create tables:

```bash
mysql --user=<user> --password --database=<fresh_database> < schema/currency.sql
```

The script creates tables only. It defines no triggers, routines, or seed data,
and it never touches tables it does not own. Apply it once to a fresh database.

## Tables

Creation order follows foreign-key dependency.

| Table | Owns |
|---|---|
| `maa_currency_currencies` | ISO 4217 currency identity (`code`), symbol, minor units, activation, display order |
| `maa_currency_currency_contents` | Unlocalized and exact-language currency names keyed by `(currency_id, language_code)` |

## Content and language identity

- `language_code` is nullable. `NULL` is the single unlocalized content
  identity, not a fallback request; a non-NULL value is an exact-language
  content identity.
- `language_code_identity` is a generated collation-equivalent identity digest
  (with a separate `N` token for `NULL`), and the unique key
  `uq_maa_currency_currency_contents_identity` is
  `(currency_id, language_code_identity)`. At most one unlocalized row and at
  most one row per exact language code can exist per currency.
- The schema performs syntactic/storage validation of `language_code`
  (non-blank when non-NULL, at most 16 characters) and `name` (non-empty, at
  most 50 characters). The Host owns semantic language support, fallback, and
  locale policy.
- There is no implicit language fallback in the Package: reads match the exact
  requested identity (`NULL` or non-NULL) and return no name when absent.
- There is no foreign key and no JOIN to a Host table or to any language package
  table; the Package schema creates only its own two tables.

## Database-enforced rules

- **Identity.** Every table has `PRIMARY KEY (id)` and an `AUTO_INCREMENT`
  identity. `maa_currency_currencies.code` is unique under the
  `utf8mb4_unicode_ci` collation, so codes differing only in case collide; the
  package stores uppercase codes.
- **Minor units.** `decimal_places` is `NULL` until configured and is
  constrained to `0..4` by `chk_maa_currency_currencies_decimal_places`. The
  Package also validates the same range before writing.
- **Content.** `name` is non-blank and at most 50 characters; `language_code`
  is either `NULL` or a non-blank value of at most 16 characters.
- **Foreign keys.** `currency_id` references `maa_currency_currencies(id)` with
  `ON DELETE CASCADE ON UPDATE CASCADE`.
- **Ordering.** `display_order` is the single global sequence over
  `maa_currency_currencies`; the Package assigns and moves it through the
  shared `maatify/php-persistence` Ordering API inside `create()` and
  `reorder()`.
- **Lifecycle.** Currencies are never soft-deleted; a hidden currency keeps
  its row with `is_active = 0`. Content rows are created, updated, and deleted
  only through the package content commands; deleting a currency row outside
  the Package removes its content through the foreign key.
- **Timestamps.** `created_at` and `updated_at` defaults are database-managed;
  the Package does not reinterpret them.

## What the schema does not prove

The DDL cannot establish invariants that need application logic or the Host's
language policy: semantic ISO 4217 code validity and non-blank fields (Commands
enforce the three-letter code shape and required text), uniqueness checks
performed before insert (the unique keys remain the final guard), semantic
language availability and locale fallback (owned by the Host), usage-locked
changes (`CurrencyFinancialUsageCheckerInterface`), and lock serialization
around currency updates and orders. Those are application invariants documented
in the Package Reference.

## Verification

The schema file contract is verified without a database by
[`tests/Unit/Schema/SchemaFileContractTest.php`](../tests/Unit/Schema/SchemaFileContractTest.php),
which is part of the maintained Unit suite and runs in CI and local parity
verification. Database-enforced constraints, unique identities, cascades, and
boundaries are additionally verified against real MySQL `8.0.16` and `8.4` by
[`tests/Integration/SchemaConstraintsIntegrationTest.php`](../tests/Integration/SchemaConstraintsIntegrationTest.php).
