# Maatify Currency Module — Developer Reference Map

> **Namespace:** `Maatify\Currency`
> **Composer:** `maatify/currency`
> **PHP:** 8.4+
> **Dependencies:** `maatify/exceptions`, `psr/container`, and the LanguageCore Management read contract (`Maatify\LanguageCore\Repository\LanguageSearchReaderInterface`) for the translation list and `findTranslation`

---

## Setup

```bash
# 1. Database — install the maatify/php-language-core schema first (fresh database),
#    then the currency schema (see schema/README.md)
mysql -u root -p db_name < vendor/maatify/php-language-core/schema/schema.language_core.sql
mysql -u root -p db_name < schema/currency.sql

# 2. DI Container (Slim 4 / PHP-DI)
$builder->addDefinitions(CurrenciesBindings::definitions());

# Prerequisite: PDO::class must already be registered in the container
# with PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
```

---

## Module Structure

```text
Source Topology: Single Capability
```

```
src/
├── Command/       5 command objects            ← immutable data carriers
├── Contract/      CurrencyFinancialUsageCheckerInterface ← host-owned boundary
├── DTO/           CurrencyDTO, CurrencyTranslationDTO,
│                  CurrencyDropdownItemDTO, CurrencyDropdownCollectionDTO
├── Exception/     6 exceptions + interface     ← all extend maatify/exceptions
├── Repository/    5 repository contracts       ← Maatify\Currency\Repository
│   └── Pdo/       4 PDO classes                ← SQL only, no business logic
└── Service/       CurrencyQueryService, CurrencyCommandService
```

---

## ⚠️ Rule: always use Services, not Repos directly

Controllers must depend on the two **Services**. The repositories are infrastructure details.

---

## CurrencyQueryService — Read Side

### Currency List (Admin)

```php
paginate(
    int     $page          = 1,
    int     $perPage       = 20,   // capped at 200
    ?string $globalSearch  = null, // searches: code, name, symbol
    array   $columnFilters = [],   // keys: 'is_active' (bool), 'code' (string)
    ?int    $languageId    = null, // null = no translation JOIN
): array{
    data:       list<CurrencyDTO>,
    pagination: array{ page: int, per_page: int, total: int, filtered: int }
}
```

### Currency List (Website)

```php
activeList(?int $languageId = null): list<CurrencyDTO>
// Returns active currencies only, ordered by display_order ASC
// Pass $languageId to get COALESCE-translated names
```

### Single-Record Lookups

```php
getById(int $id, ?int $languageId = null): CurrencyDTO   // throws CurrencyNotFoundException
getByCode(string $code, ?int $languageId = null): CurrencyDTO  // throws CurrencyNotFoundException
```

### Translation Management (Admin)

```php
// Admin standard: paginated + filterable — all active languages shown,
// including those without a translation row (translatedName = null)
listTranslationsPaginated(
    int     $currencyId,
    int     $page          = 1,
    int     $perPage       = 20,
    ?string $globalSearch  = null,   // searches: language name, code, translated name
    array   $columnFilters = [],     // keys below
): array{
    data:       list<CurrencyTranslationDTO>,
    pagination: array{ page: int, per_page: int, total: int, filtered: int }
}

// columnFilters keys:
//   'language_id'      (int)     — exact match
//   'language_code'    (string)  — LIKE
//   'language_name'    (string)  — LIKE
//   'name'             (string)  — LIKE on translated name
//   'has_translation'  ('1'|'0') — filter translated / untranslated

// Check a specific (currency, language) pair
// Returns null if no translation exists yet (use to detect vs COALESCE fallback)
findTranslation(int $currencyId, int $languageId): ?CurrencyTranslationDTO
```

---

## CurrencyCommandService — Write Side

### Create

```php
create(CreateCurrencyCommand $command): CurrencyDTO
// throws CurrencyCodeAlreadyExistsException

// CreateCurrencyCommand:
//   code:         string  — ISO 4217 (normalised to UPPERCASE)
//   name:         string  — base name (English / default locale)
//   symbol:       string  — ISO glyph ($, €, …)
//   decimalPlaces:int     — REQUIRED, 0..4 (ISO 4217 minor units)
//   isActive:     bool    — default: true
//   displayOrder: int     — 0 = auto-append (atomic MAX+1 in SQL, no race)
```

### Update

```php
update(UpdateCurrencyCommand $command): CurrencyDTO
// throws CurrencyNotFoundException, CurrencyCodeAlreadyExistsException,
//        CurrencyInvalidArgumentException (decimalPlaces outside 0..4),
//        CurrencyPrecisionLockedException (see "Protection after financial use")
// If displayOrder changed → surrounding rows re-sorted atomically (FOR UPDATE + transaction)

// UpdateCurrencyCommand:
//   id, code, name, symbol, isActive,
//   decimalPlaces: ?int — null leaves the stored value untouched
```

### Protection after financial use

`maa_currency_currencies.decimal_places` is the single source of truth for a currency's decimal places.
`NULL` means "not configured yet" (no default).

- Changing `code`, or moving `decimal_places` from one value to another, is refused with
  `CurrencyPrecisionLockedException` when the currency is used financially. The row is not changed.
- `NULL` → value is always allowed. Any change is allowed for an unused currency.
- "Used financially" is answered by `CurrencyFinancialUsageCheckerInterface`
  (`isUsedFinancially(int $currencyId, string $currencyCode): bool`), implemented by the **host**,
  which owns the financial tables. `CurrenciesBindings` passes it to `CurrencyCommandService` when
  the container has it. **When it is not bound, every restricted change is refused (fail closed).**
- The check and the following UPDATE are two separate statements without a lock between them: a
  financial row inserted in that window is not seen.

### Read contract by code

```php
CurrencyDecimalPlacesReaderInterface::decimalPlacesForCode(string $code): ?int
// null = unknown or not configured. Independent of is_active.
// The code is compared after strtoupper(trim()).
```

Bound by `CurrenciesBindings` to `PdoCurrencyDecimalPlacesReader`.

### Update Status

```php
updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO
// throws CurrencyNotFoundException
// Safe to call even when is_active is already the same value (no rowCount false-positive)

// UpdateCurrencyStatusCommand:
//   id: int, isActive: bool
```

### Reorder

```php
reorder(int $id, int $newOrder): void
// throws CurrencyNotFoundException, CurrencyInvalidArgumentException (if newOrder < 1)
// Gap-free algorithm: shifts only the rows between oldOrder and newOrder
// Moving DOWN (newOrder > oldOrder): rows in (old, new] slide UP   by 1
// Moving UP   (newOrder < oldOrder): rows in [new, old) slide DOWN by 1
```

### Translation Upsert

```php
upsertTranslation(UpsertCurrencyTranslationCommand $command): CurrencyTranslationDTO
// throws CurrencyNotFoundException
// INSERT … ON DUPLICATE KEY UPDATE — safe to call whether row exists or not

// UpsertCurrencyTranslationCommand:
//   currencyId: int, languageId: int, translatedName: string
```

### Translation Delete

```php
deleteTranslation(DeleteCurrencyTranslationCommand $command): void
// throws CurrencyNotFoundException
// Silent no-op if the translation row does not exist
// After deletion → queries automatically return the COALESCE base-name fallback

// DeleteCurrencyTranslationCommand:
//   currencyId: int, languageId: int
```

---

## DTOs

Both DTOs implement `JsonSerializable` — `json_encode($dto)` and `json_encode($list)` work directly in the controller without a manual conversion call.

### CurrencyDTO

```php
$dto->id              // int
$dto->code            // string  — ISO 4217 (always UPPERCASE)
$dto->name            // string  — base name, always present
$dto->symbol          // string  — ISO glyph, never translated
$dto->decimalPlaces   // int|null — 0..4, null = not configured
$dto->isActive        // bool
$dto->displayOrder    // int
$dto->createdAt       // string
$dto->updatedAt       // string|null
$dto->translatedName  // string|null — null when no $languageId was passed
$dto->languageId      // int|null    — the language that was queried

$dto->displayName()    // string — translatedName ?? name (best available name)
$dto->jsonSerialize()  // array{id, code, name, symbol, decimal_places, is_active, display_order,
                       //        created_at, updated_at, translated_name, language_id}
```

### CurrencyTranslationDTO

```php
$dto->id              // int|null    — null = no translation row yet
$dto->languageId      // int
$dto->languageCode    // string      — e.g. "ar", "ar-EG"
$dto->languageName    // string      — e.g. "Arabic"
$dto->translatedName  // string|null — null = no translation row yet
$dto->createdAt       // string|null — null = no translation row yet
$dto->updatedAt       // string|null

$dto->hasTranslation()  // bool — ($translatedName !== null)
$dto->jsonSerialize()   // array{id, language_id, language_code, language_name,
                        //        translated_name, has_translation, created_at, updated_at}
```

---

## Exceptions

All exceptions implement `CurrencyExceptionInterface` and extend `maatify/exceptions` families.

| Exception | Family | HTTP | When thrown |
|---|---|---|---|
| `CurrencyNotFoundException` | NotFound | 404 | Currency id / code not found |
| `CurrencyTranslationNotFoundException` | NotFound | 404 | Translation row not found after upsert (infrastructure guard) |
| `CurrencyCodeAlreadyExistsException` | Conflict | 409 | Duplicate ISO 4217 code on create or update |
| `CurrencyInvalidArgumentException` | Validation | 400 | `newOrder < 1` · invalid `languageId` (FK not found) · bad DTO field type |
| `CurrencyPrecisionLockedException` | Validation | 400 | `code` or an already configured `decimal_places` changed on a currency used financially (or no usage checker bound) |
| `CurrencyPersistenceException` | System | 500 | PDO prepare failure · unexpected column type · DI container mismatch |

```php
// Catch any currency exception
catch (CurrencyExceptionInterface $e) { ... }

// Catch a specific one
catch (CurrencyNotFoundException $e) { ... }
```

---

## Translation Listing Behaviour

```
listTranslations($currencyId)
└── active languages from the LanguageCore package (LanguageSearchReaderInterface, ordered by id),
    merged by language_id with this currency's maa_currency_currency_translations rows (a language without one
    shows null translation columns)

Result for a DB with 3 languages [ar, en, fr], currency has only ar translated:

  [
    { language_code: "ar", translatedName: "دولار أمريكي", has_translation: true  }
    { language_code: "en", translatedName: null,           has_translation: false }
    { language_code: "fr", translatedName: null,           has_translation: false }
  ]
```

---

## Schema

The package-owned SQL contract lives in [`schema/currency.sql`](schema/currency.sql)
(indexed by [`schema/README.md`](schema/README.md)). It creates exactly two
`maa_currency_` tables:

```sql
maa_currency_currencies              -- ISO 4217 code, symbol, decimal_places (0..4, NULL = not configured), display_order
maa_currency_currency_translations   -- one row per (currency_id, language_id) pair
```

Prerequisite, owned by `maatify/php-language-core` and applied first from its
own schema (`schema/schema.language_core.sql` in that package):

```sql
maa_language_core_languages          -- kernel-grade identity referenced by language_id
maa_language_core_language_settings  -- UI-only presentation settings (not referenced here)
```

Key constraints:

```sql
maa_currency_currencies.code              UNIQUE
maa_currency_currencies.decimal_places    CHECK (NULL or 0..4)
maa_currency_currency_translations.(currency_id, language_id)  UNIQUE
fk_maa_currency_currency_translations_currency  ON DELETE CASCADE
fk_maa_currency_currency_translations_language  ON DELETE CASCADE
```
