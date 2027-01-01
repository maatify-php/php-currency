# Currency schema

This directory holds the package-owned SQL persistence contract for
`maatify/currency`. The root [Package Reference](../CURRENCY_MODULE_REFERENCE.md)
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

## Prerequisite

`maatify/currency` depends on `maatify/php-language-core` at runtime, and
`maa_currency_currency_translations.language_id` references
`maa_language_core_languages.id`. That table is owned by
`maatify/php-language-core`; install its schema first from that package's own
schema file:

```bash
mysql --user=<user> --password --database=<fresh_database> \
  < vendor/maatify/php-language-core/schema/schema.language_core.sql
```

`maatify/currency` never creates or drops LanguageCore tables.

## Install

Apply the file to the same empty database after the LanguageCore schema, using
a credential that may create tables:

```bash
mysql --user=<user> --password --database=<fresh_database> < schema/currency.sql
```

The script creates tables only. It defines no triggers, routines, or seed data,
and it never touches tables it does not own. Apply it once to a fresh database.

## Tables

Creation order follows foreign-key dependency.

| Table | Owns |
|---|---|
| `maa_currency_currencies` | ISO 4217 currency identity (`code`), base name, symbol, minor units, activation, display order |
| `maa_currency_currency_translations` | Localised currency name per `(currency_id, language_id)` |

## Database-enforced rules

- **Identity.** Every table has `PRIMARY KEY (id)` and an `AUTO_INCREMENT`
  identity. `maa_currency_currencies.code` is unique under the
  `utf8mb4_unicode_ci` collation, so codes differing only in case collide; the
  package stores uppercase codes.
- **Minor units.** `decimal_places` is `NULL` until configured and is
  constrained to `0..4` by `chk_maa_currency_currencies_decimal_places`. The
  Package also validates the same range before writing.
- **Translations.** `(currency_id, language_id)` is unique; the translation
  table cannot hold two names for the same pair.
- **Foreign keys.** `currency_id` references `maa_currency_currencies(id)` with
  `ON DELETE CASCADE ON UPDATE CASCADE`. `language_id` references the
  dependency-owned kernel table `maa_language_core_languages(id)` with
  `ON DELETE CASCADE ON UPDATE CASCADE`. There is no foreign key and no JOIN
  to a Host application table.
- **Ordering.** `display_order` is the single global sequence over
  `maa_currency_currencies`; the Package assigns and moves it through the
  shared `maatify/php-persistence` Ordering API inside `create()` and
  `reorder()`.
- **Lifecycle.** Currencies are never soft-deleted; a hidden currency keeps
  its row with `is_active = 0`. Translation rows may be removed only through
  the package command; deleting a currency row outside the Package removes its
  translations through the foreign key.
- **Timestamps.** `created_at` and `updated_at` defaults are database-managed;
  the Package does not reinterpret them.

## What the schema does not prove

The DDL cannot establish invariants that need application logic or the
LanguageCore contract: ISO 4217 code shape, uniqueness checks performed before
insert (the unique key remains the final guard), translation read-back through
`LanguageSearchReaderInterface`, usage-locked changes
(`CurrencyFinancialUsageCheckerInterface`), and lock serialization around
currency updates and orders. Those are application invariants documented in the
Package Reference.

## Verification

The schema file contract is verified without a database by
[`tests/Unit/Schema/SchemaFileContractTest.php`](../tests/Unit/Schema/SchemaFileContractTest.php),
which is part of the maintained Unit suite and runs in CI and local parity
verification.
