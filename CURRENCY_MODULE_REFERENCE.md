# Maatify Currency Module — Developer Reference Map

> **Namespace:** `Maatify\Currency`
> **Composer:** `maatify/currency`
> **PHP:** 8.4+
> **Dependencies:** `maatify/exceptions` and `maatify/php-persistence`. Language identity is Host-owned `language_code` content identity where `NULL` is the single unlocalized scope; the Package has no dependency on a language package or Host language table and performs no implicit fallback.

---

## Setup

```bash
# 1. Database — apply the package-owned currency schema (see schema/README.md)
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
├── Command/       6 command objects            ← immutable data carriers
├── Contract/      1 host-owned boundary        ← CurrencyFinancialUsageCheckerInterface
├── Criteria/      2 criteria DTOs              ← CurrencyListCriteriaDTO, CurrencyContentListCriteriaDTO
├── DTO/           CurrencyDTO, CurrencyContentDTO,
│                  CurrencyDropdownItemDTO, CurrencyDropdownCollectionDTO
├── Exception/     7 exceptions + interface     ← all extend maatify/exceptions
├── Repository/    5 repository contracts       ← Maatify\Currency\Repository
│   └── Pdo/       4 PDO classes                ← SQL only, no business logic
└── Service/       3 service contracts + 2 classes ← CurrencyCommandServiceInterface,
│                                                     CurrencyQueryServiceInterface,
│                                                     CurrencyManagementQueryServiceInterface
```

### Public Contracts

- `Service\CurrencyCommandServiceInterface` — all currency and content mutations.
- `Service\CurrencyQueryServiceInterface` — consumer currency reads, dropdown reads, and decimal-places read.
- `Service\CurrencyManagementQueryServiceInterface` — management read API: typed-criteria paginated currency/content reads and content lookups.
- `Criteria\CurrencyListCriteriaDTO` and `Criteria\CurrencyContentListCriteriaDTO` — typed management query criteria.
- `Repository\CurrencyCommandRepositoryInterface`, `CurrencyQueryReaderInterface`,
  `CurrencyWriteScopeInterface`, `CurrencyDropdownQueryInterface`,
  `CurrencyDecimalPlacesReaderInterface` — persistence boundaries.
- `Contract\CurrencyFinancialUsageCheckerInterface` — Host-owned financial usage boundary.
- `Exception\CurrencyExceptionInterface` — exception umbrella marker.

---

## ⚠️ Rule: depend on the service interfaces

Controllers and consumers must depend on the service interfaces implemented by
the two Services, not on concrete PDO repositories. Repositories implement their
contracts and are infrastructure details; dropdown and decimal-places reads are
exposed through `CurrencyQueryServiceInterface` as well as their direct read
contracts. Management reads use `CurrencyManagementQueryServiceInterface` with
`maatify/php-persistence` `PageRequest`/`PageResultDTO`; consumer reads use
`CurrencyQueryServiceInterface`.

---

## Management API — `CurrencyManagementQueryServiceInterface`

Pagination mechanics are delegated to `maatify/php-persistence`'s
`Maatify\PhpPersistence\Pagination` API (`PdoPaginator`,
`PdoPaginationQueryDescriptor`, `PageRequest`, `PaginationConfig`,
`PageResultDTO`). The Package owns criteria, SQL, mapping, and domain
visibility; the shared library owns page/per-page normalization, total/filtered
counts, offset handling, deterministic sorting, and canonical pagination
metadata.

```php
paginateCurrencies(
    CurrencyListCriteriaDTO $criteria,
    PageRequest $pageRequest,
): PageResultDTO<CurrencyDTO>
// Default sort: display_order ASC, tie-breaker id ASC.
// Allowed sort keys: id, code, symbol, display_order, name, is_active.
// Page size: default 20, min 1, max 200.
// total = all currencies; filtered = currencies matching criteria.

paginateContents(
    int $currencyId,
    CurrencyContentListCriteriaDTO $criteria,
    PageRequest $pageRequest,
): PageResultDTO<CurrencyContentDTO>
// Stored content rows of one currency.
// Default sort: id ASC; allowed sort keys: id, language_code, name.
// total = all content rows of the currency; filtered = rows matching criteria.

findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO
// Exact identity lookup; null = unlocalized (language_code IS NULL); no fallback.

getContentById(int $contentId): ?CurrencyContentDTO
// Content lookup by its own row identity.
```

### Management Criteria

```php
// CurrencyListCriteriaDTO (all optional):
//   languageCode: ?string — exact content identity; null = unlocalized (language_code IS NULL)
//   search:       ?string — matches currency code or exact-language content name
//   code:         ?string — exact currency code (normalized uppercase)
//   name:         ?string — contains match on exact-language content name
//   isActive:     ?bool   — exact active flag
//   id:           ?int    — exact currency id

// CurrencyContentListCriteriaDTO (all optional):
//   languageCode: ?string — exact non-null language code filter
//   name:         ?string — contains match on content name
//   search:       ?string — matches content name or language code fragment
```

---

## Consumer API — `CurrencyQueryServiceInterface`

### Currency List (Website)

```php
activeList(?string $languageCode = null): list<CurrencyDTO>
// Returns active currencies only, ordered by display_order ASC, id ASC.
// The exact content row for $languageCode (null = unlocalized) fills CurrencyDTO::$name;
// there is no implicit fallback to another language or to unlocalized content.
```

### Single-Record Lookups

```php
getById(int $id, ?string $languageCode = null): CurrencyDTO   // throws CurrencyNotFoundException
getByCode(string $code, ?string $languageCode = null): CurrencyDTO  // throws CurrencyNotFoundException
```

### Content identity

Content identity is `(currency_id, language_code)`:

- `language_code = NULL` is the single unlocalized content identity.
- A non-NULL `language_code` is an exact-language content identity.
- The Package performs only syntactic/storage language validation; the Host
  owns semantic language support, fallback, and locale policy.
- Reads are exact-match only: the Package performs no implicit fallback to
  another language or to the unlocalized row.

### Dropdown Reads

```php
dropdownFindById(int $id, ?string $languageCode = null): ?CurrencyDropdownItemDTO
dropdownFindByCode(string $code, ?string $languageCode = null): ?CurrencyDropdownItemDTO
dropdownListAll(?string $languageCode = null): CurrencyDropdownCollectionDTO
dropdownListActive(?string $languageCode = null): CurrencyDropdownCollectionDTO
// Exact content matching (NULL = unlocalized); no implicit language fallback.
// Ordered by display_order ASC, id ASC. Returns only active currencies in dropdownListActive.
```

### Decimal Places Read

```php
decimalPlacesForCode(string $code): ?int
// Delegates to CurrencyDecimalPlacesReaderInterface; null = unknown or not configured.
// Independent of is_active; code compared after strtoupper(trim()).
```

---

## Operational Read / Reporting Classification

**In Scope.** The Package owns persisted currency and currency-content state
(`maa_currency_currencies`, `maa_currency_currency_contents`) and therefore
exposes stable, framework-agnostic PHP Operational Read / Reporting contracts:

- **Persisted concepts:** currency identity, ISO 4217 code, symbol, minor
  units, activation, display order; unlocalized and exact-language content
  names keyed by nullable `language_code`.
- **Stable read contracts:** `CurrencyManagementQueryServiceInterface`
  (paginated listing/search with typed criteria), `CurrencyQueryServiceInterface`
  (consumer active list, exact lookups, dropdown reads, decimal places),
  `CurrencyDropdownQueryInterface`, `CurrencyDecimalPlacesReaderInterface`.
- **Filters and counts:** typed criteria filters on code, exact-language content
  name, search, active flag, id, and content language/name; `total` is the
  unfiltered collection count and `filtered` is the criteria-matching count as
  defined by the shared paginator.
- **Ownership boundaries and non-goals:** no Host table joins/FKs, no HTTP
  controllers/routes/middleware/dashboards/exports, no Host actor or name
  resolution, no time-window/audit/history semantics (not tracked by this
  Package), and no cross-package reporting. Host-specific reporting and
  presentation stay outside the Package.

---

## CurrencyCommandService — Write Side

### Create

```php
create(CreateCurrencyCommand $command): CurrencyDTO
// throws CurrencyCodeAlreadyExistsException

// CreateCurrencyCommand:
//   code:          string  — ISO 4217 (normalised to UPPERCASE)
//   symbol:        string  — ISO glyph ($, €, …)
//   decimalPlaces: int     — REQUIRED, 0..4 (ISO 4217 minor units)
//   isActive:      bool    — default: true
// display_order is assigned through maatify/php-persistence Ordering API:
// getNextPositionForUpdate() inside PdoTransactionRunner (append to end).
```

### Update

```php
update(UpdateCurrencyCommand $command): CurrencyDTO
// throws CurrencyNotFoundException, CurrencyCodeAlreadyExistsException,
//        CurrencyInvalidArgumentException (decimalPlaces outside 0..4),
//        CurrencyPrecisionLockedException (see "Protection after financial use")
// If displayOrder changed → surrounding rows re-sorted atomically (FOR UPDATE + transaction)

// UpdateCurrencyCommand:
//   id, code, symbol, isActive,
//   decimalPlaces: ?int — null leaves the stored value untouched
// Names are not part of the structural currency update; use the content commands.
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
CurrencyQueryServiceInterface::decimalPlacesForCode(string $code): ?int
// Delegates to CurrencyDecimalPlacesReaderInterface::decimalPlacesForCode().
// null = unknown or not configured. Independent of is_active.
// The code is compared after strtoupper(trim()).
```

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

// Delegates movement entirely to maatify/php-persistence Ordering API
// (ScopedOrderingManager::moveWithinScope). Persistence owns clamping, scope
// locking, range shifting, transaction/savepoint ownership, and identifier
// validation.
//
// Repository contract returns bool:
//   true  — moved successfully or already at the requested/clamped position
//   false — target row does not exist in the ordering scope
// The Service converts false to CurrencyNotFoundException.
```

### Content Create

```php
createContent(CreateCurrencyContentCommand $command): CurrencyContentDTO
// throws CurrencyNotFoundException, CurrencyContentAlreadyExistsException

// CreateCurrencyContentCommand:
//   currencyId:   int
//   languageCode: string|null — null is the unlocalized identity; non-NULL is exact language
//   name:         string
```

### Content Update

```php
updateContent(UpdateCurrencyContentCommand $command): CurrencyContentDTO
// throws CurrencyContentNotFoundException

// UpdateCurrencyContentCommand:
//   contentId: int, name: string
// The owning currency and language identity are immutable.
```

### Content Delete

```php
deleteContent(DeleteCurrencyContentCommand $command): void
// throws CurrencyContentNotFoundException

// DeleteCurrencyContentCommand:
//   contentId: int
```

---

## DTOs

All DTOs implement `JsonSerializable` — `json_encode($dto)` and `json_encode($list)` work directly in the controller without a manual conversion call.

### CurrencyDTO

```php
$dto->id              // int
$dto->code            // string  — ISO 4217 (always UPPERCASE)
$dto->symbol          // string  — ISO glyph, never translated
$dto->decimalPlaces   // int|null — 0..4, null = not configured
$dto->isActive        // bool
$dto->displayOrder    // int
$dto->createdAt       // string
$dto->updatedAt       // string|null
$dto->name            // string|null — exact-language content name; null when absent (no fallback)
$dto->languageCode    // string|null — the exact content language requested (null = unlocalized)

$dto->hasContent()     // bool — ($name !== null)
$dto->jsonSerialize()  // array{id, code, symbol, decimal_places, is_active, display_order,
                       //        created_at, updated_at, name, language_code}
```

### CurrencyContentDTO

```php
$dto->id              // int
$dto->currencyId      // int
$dto->languageCode    // string|null — null = unlocalized content identity
$dto->name            // string      — stored content name
$dto->createdAt       // string
$dto->updatedAt       // string|null

$dto->jsonSerialize()  // array{id, currency_id, language_code, name, created_at, updated_at}
```

### CurrencyDropdownItemDTO / CurrencyDropdownCollectionDTO

```php
$item->id              // int
$item->name            // string|null — exact-language content name; null when absent (no fallback)
$item->code            // string
$item->symbol          // string
$item->isActive        // int
$item->decimalPlaces   // int|null
$item->languageCode    // string|null — exact content language requested (null = unlocalized)
$item->hasContent()    // bool — ($name !== null)

$item->jsonSerialize() // array{id, name, code, symbol, is_active, decimal_places, language_code}
$collection->items     // list<CurrencyDropdownItemDTO>
$collection->isEmpty() // bool
```

---

## Exceptions

All exceptions implement `CurrencyExceptionInterface` and extend `maatify/exceptions` families.

| Exception | Family | HTTP | When thrown |
|---|---|---|---|
| `CurrencyNotFoundException` | NotFound | 404 | Currency id / code not found |
| `CurrencyContentNotFoundException` | NotFound | 404 | Currency content row not found by content id |
| `CurrencyCodeAlreadyExistsException` | Conflict | 409 | Duplicate ISO 4217 code on create or update |
| `CurrencyContentAlreadyExistsException` | Conflict | 409 | Content already exists for the exact `(currency_id, language_code)` identity |
| `CurrencyInvalidArgumentException` | Validation | 400 | `newOrder < 1` · bad DTO field type |
| `CurrencyPrecisionLockedException` | Validation | 400 | `code` or an already configured `decimal_places` changed on a currency used financially (or no usage checker bound) |
| `CurrencyPersistenceException` | System | 500 | PDO prepare failure · unexpected column type · DI container mismatch |

```php
// Catch any currency exception
catch (CurrencyExceptionInterface $e) { ... }

// Catch a specific one
catch (CurrencyNotFoundException $e) { ... }
```

---

## Content Listing Behaviour

```
paginateContents($currencyId, CurrencyContentListCriteriaDTO, PageRequest)
└── stored rows of maa_currency_currency_contents for this currency only
    (default sort: id ASC; allowed keys: id, language_code, name)

Result for a currency with content rows for ar, en, and the unlocalized NULL identity:

  [
    { language_code: "ar", name: "دولار أمريكي" },
    { language_code: "en", name: "US Dollar" },
    { language_code: null, name: "US Dollar" }
  ]
```

No implicit fallback is performed: requesting `languageCode = "fr"` returns
`name = null` when no exact `fr` content row exists, and the Host decides how
to resolve locale fallback or defaults.

---

## Schema

The package-owned SQL contract lives in [`schema/currency.sql`](schema/currency.sql)
(indexed by [`schema/README.md`](schema/README.md)). It creates exactly two
`maa_currency_` tables:

```sql
maa_currency_currencies              -- ISO 4217 code, symbol, decimal_places (0..4, NULL = not configured), display_order
maa_currency_currency_contents       -- one row per (currency_id, language_code); NULL = unlocalized identity
```

Key constraints:

```sql
maa_currency_currencies.code              UNIQUE
maa_currency_currencies.decimal_places    CHECK (NULL or 0..4)
maa_currency_currency_contents.(currency_id, language_code_identity)  UNIQUE
fk_maa_currency_currency_contents_currency  ON DELETE CASCADE
```

`maa_currency_currency_contents.language_code` is nullable: `NULL` is the single
unlocalized content identity and a non-NULL value is an exact-language identity.
The Host owns semantic language support, fallback, and locale policy; the schema
stores only a `language_code` string with no foreign key and no JOIN to a Host
table. The Package schema creates only its own two tables.
