# Maatify Currency Package Reference

> **Package:** `maatify/php-currency`
> **Namespace:** `Maatify\Currency`
> **PHP:** `^8.4` (technical minimum `8.4.0`)
> **Dependencies:** `ext-pdo`, `ext-pdo_mysql`, `maatify/exceptions`, `maatify/php-persistence`

This is the canonical package reference for `maatify/php-currency`. It owns the
stable public runtime contract, behavioral guarantees, public API inventory, and
package boundaries. Composer metadata is owned by `composer.json`; SQL details
are owned by [`schema/currency.sql`](schema/currency.sql) and indexed by
[`schema/README.md`](schema/README.md). Language and locale policy are owned by
the Host.

---

## 1. Boundaries and ownership

**The Package owns:**

- ISO 4217 currency structural rows: identity, code, symbol, minor units
  (`decimal_places`), activation flag, and display order.
- Unlocalized and exact-language currency content rows keyed by
  `(currency_id, nullable language_code)`.
- Domain validation, persistence orchestration, ordering integration,
  pagination management reads, dropdown reads, and exception contracts.

**The Host owns:**

- The `PDO` connection and its attributes (the intended runtime is a qualified
  connection with `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`).
- Dependency wiring (the Package is framework-agnostic; it provides no
  container bindings, routes, controllers, middleware, dashboards, or exports).
- Language identity and locale policy: which languages exist, their activation,
  semantic language validation on writes, and any fallback chain. The Package
  performs only syntactic/storage language validation and **no implicit language
  fallback**.
- Financial usage facts through `CurrencyFinancialUsageCheckerInterface`.
- Any Host-specific reporting, presentation, or aggregation.

**Out of scope / non-goals:** no Host table foreign keys or joins, no language
package dependency, no HTTP layer, no Host actor/name resolution, no generic
logger or repository, no time-window or audit-history reporting (not tracked by
this Package), and no cross-package reporting.

---

## 2. Operational Read / Reporting Classification

**Classification: In Scope.** The Package owns persisted currency and content
state (`maa_currency_currencies`, `maa_currency_currency_contents`) and exposes
stable, framework-agnostic PHP read contracts for it:

- **Persisted concepts:** currency identity, ISO 4217 code, symbol, minor units,
  activation, display order; unlocalized and exact-language names keyed by
  nullable `language_code`.
- **Stable read contracts:** `CurrencyManagementQueryServiceInterface`
  (paginated listing/search with typed criteria), `CurrencyQueryServiceInterface`
  (consumer active list, exact lookups, dropdown reads, decimal-places read),
  `CurrencyDropdownQueryInterface`, and `CurrencyDecimalPlacesReaderInterface`.
- **Filters and counts:** typed criteria filter by code, exact-language content
  name, search, active flag, id, and content language/name. Paginated results
  use `Maatify\PhpPersistence\Pagination\DTO\PageResultDTO`: `total` is the
  unfiltered collection count and `filtered` is the criteria-matching count.
- **Semantic guarantees:** all read contracts are read-only and never mutate
  Package state. Content matching is exact on the requested nullable language
  code (`NULL` = unlocalized; non-NULL = exact language); fallback policy belongs
  to the Host.
- **Boundaries and non-goals:** the Package never joins Host tables, resolves
  Host actors/names, or reads another Package's internal storage. Time-window,
  audit-history, and cross-package aggregations are Host concerns.

Real-engine Integration verification runs on MySQL `8.0.16` and `8.4` through
`compose.integration.yaml` and `scripts/with-integration-db.sh`; the Integration
suite covers schema constraints, CRUD, exact content identity, financial
protection, pagination counts/filters/sorting, ordering, transaction rollback,
and repeatability.

---

## 3. Source topology and structure

```text
Source Topology: Single Capability
```

```text
src/
├── Command/       6 immutable command objects
├── Contract/      1 host-owned boundary
│                  └── CurrencyFinancialUsageCheckerInterface
├── Criteria/      2 typed management criteria DTOs
├── DTO/           4 read-model DTOs
├── Exception/     8 exceptions + CurrencyExceptionInterface marker
├── Repository/    5 contracts + Pdo/ 4 implementations
└── Service/       3 service contracts + 2 service implementations
```

Every public service and repository capability intended for substitution is
behind an interface. Interfaces live with the responsibility they describe
(`Repository/` for repositories, `Service/` for services, `Contract/` for the
Host-owned financial usage boundary, `Exception/` for the exception marker).

---

## 4. Public Runtime API inventory

### 4.1 Service contracts

| Contract | Responsibility |
|---|---|
| `Service\CurrencyCommandServiceInterface` | Currency and content mutations |
| `Service\CurrencyQueryServiceInterface` | Consumer currency reads, dropdown reads, decimal-places read |
| `Service\CurrencyManagementQueryServiceInterface` | Management paginated currency/content reads and content lookups |
| `Service\CurrencyCommandService` | Concrete command service implementing `CurrencyCommandServiceInterface` |
| `Service\CurrencyQueryService` | Concrete read service implementing both read service contracts |

### 4.2 Repository and Host contracts

| Contract | Responsibility |
|---|---|
| `Repository\CurrencyCommandRepositoryInterface` | Currency and content write persistence boundary |
| `Repository\CurrencyQueryReaderInterface` | Currency/content read persistence boundary |
| `Repository\CurrencyWriteScopeInterface` | Optional transactional row-lock boundary used by the command service |
| `Repository\CurrencyDropdownQueryInterface` | Dropdown read persistence boundary |
| `Repository\CurrencyDecimalPlacesReaderInterface` | Decimal-places read boundary |
| `Contract\CurrencyFinancialUsageCheckerInterface` | Host-owned financial usage boundary |
| `Exception\CurrencyExceptionInterface` | Exception marker extending `\Throwable` |

### 4.3 Commands

All commands are `final readonly` self-validating value objects (Package
Building §8). Constructors validate the input contract and MUST NOT perform
business orchestration: `code` must be a three-letter ASCII ISO 4217 code
(lowercase accepted; the service normalizes uppercase before persistence),
required text fields (`symbol`, `name`, and non-null `languageCode`) must not
be blank, Host IDs (`id`, `currencyId`, `contentId`) must be positive integers,
and `decimalPlaces` must be 0..4 when supplied. Schema length, uniqueness, and
referential constraints remain enforced at the database boundary; existence,
uniqueness, financial-usage, and ordering orchestration belong to
`CurrencyCommandService`. Display order is never accepted by command
constructors.

```php
CreateCurrencyCommand(
    string $code,
    string $symbol,
    int $decimalPlaces,
    bool $isActive = true,
)
// Constructor validates code (3 ASCII letters), non-blank symbol, decimalPlaces 0..4.
// display_order is never accepted by CreateCurrencyCommand; the Package assigns
// it through maatify/php-persistence Ordering (getNextPositionForUpdate inside
// PdoTransactionRunner).

UpdateCurrencyCommand(
    int $id,
    string $code,
    string $symbol,
    bool $isActive,
    ?int $decimalPlaces = null, // null leaves the stored value untouched
)
// Constructor validates positive id, 3-letter code, non-blank symbol, and decimalPlaces 0..4 or null.

UpdateCurrencyStatusCommand(int $id, bool $isActive)
// Constructor validates positive id.

CreateCurrencyContentCommand(
    int $currencyId,
    ?string $languageCode, // null = unlocalized identity
    string $name,
)
// Constructor validates positive currencyId, non-blank name, and non-blank languageCode when non-null.

UpdateCurrencyContentCommand(int $contentId, string $name)
// Constructor validates positive contentId and non-blank name.

DeleteCurrencyContentCommand(int $contentId)
// Constructor validates positive contentId.
```

### 4.4 DTOs

All DTOs are immutable, implement `\JsonSerializable`, and serialize with
snake_case keys.

**`CurrencyDTO`** — structural currency row plus optional exact-content name:

```php
$dto->id              // int
$dto->code            // string — ISO 4217, stored uppercase
$dto->symbol          // string
$dto->decimalPlaces   // int|null — 0..4; null = not configured
$dto->isActive        // bool
$dto->displayOrder    // int
$dto->createdAt       // string
$dto->updatedAt       // string|null
$dto->name            // string|null — exact-language content name; null when absent (no fallback)
$dto->languageCode    // string|null — exact content language requested (null = unlocalized)

$dto->hasContent()    // bool — ($name !== null)
$dto->jsonSerialize() // array{id, code, symbol, decimal_places, is_active, display_order,
                      //        created_at, updated_at, name, language_code}
```

**`CurrencyContentDTO`** — stored content row:

```php
$dto->id              // int
$dto->currencyId      // int
$dto->languageCode    // string|null — null = unlocalized content identity
$dto->name            // string
$dto->createdAt       // string
$dto->updatedAt       // string|null
$dto->jsonSerialize() // array{id, currency_id, language_code, name, created_at, updated_at}
```

**`CurrencyDropdownItemDTO`** and **`CurrencyDropdownCollectionDTO`**:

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
$collection->getIterator() // ArrayIterator<int, CurrencyDropdownItemDTO>
$collection->jsonSerialize() // list<array{...item shape...}>
```

**Stored-row hydration:** `CurrencyDTO::fromRow()`, `CurrencyContentDTO::fromRow()`,
and the dropdown repository validate every stored value instead of casting
`mixed` directly. Integers accept only an `int` or canonical ASCII decimal text
(no floats, booleans, signs, whitespace, decimal notation, or leading zeroes);
`id`/`currency_id` must be `1..4294967295`, `display_order` must be
`0..4294967295`, `decimal_places` must be `null` or `0..4`, and `is_active`
must be `0`, `1`, `'0'`, or `'1'`. Codes must be three ASCII letters; required
text fields must be non-blank strings; timestamps are preserved as stored
strings. A malformed stored row raises `CurrencyHydrationException`; rows are
never silently skipped, coerced, truncated, or defaulted.

### 4.5 Management criteria DTOs

**`Criteria\CurrencyListCriteriaDTO`** (all optional):

```php
languageCode: ?string // exact content identity; null = unlocalized (language_code IS NULL)
search:       ?string // matches currency code or exact-language content name
code:         ?string // exact currency code (normalized uppercase)
name:         ?string // contains match on exact-language content name
isActive:     ?bool   // exact activation flag
id:           ?int    // exact currency id
```

**`Criteria\CurrencyContentListCriteriaDTO`** (all optional):

```php
languageCode: ?string // exact non-null language code filter
name:         ?string // contains match on content name
search:       ?string // matches content name or language_code fragment
```

Both implement `\JsonSerializable` with snake_case keys. Their constructors
validate supplied filters before any persistence call: non-null text filters
must not be blank, `CurrencyListCriteriaDTO::$code` must be a three-letter ASCII
ISO 4217 code, and `CurrencyListCriteriaDTO::$id` must be positive; invalid
filters raise `CurrencyInvalidArgumentException`.

---

## 5. Construction and wiring

The Package is framework-agnostic and provides no container bindings. The Host
constructs the PDO connection, chooses concrete implementations or Host
adapters, and wires the services itself:

```php
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\Currency\Service\CurrencyQueryService;

$pdo = new PDO($dsn, $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$reader = new PdoCurrencyQueryReader($pdo);
$commandRepository = new PdoCurrencyCommandRepository($pdo, $reader);
$dropdown = new PdoCurrencyDropdownQuery($pdo);
$decimalPlaces = new PdoCurrencyDecimalPlacesReader($pdo);

$queries = new CurrencyQueryService($reader, $dropdown, $decimalPlaces);

// $usageChecker is an optional Host implementation of
// CurrencyFinancialUsageCheckerInterface; omitting it fails closed for
// restricted changes on financially used currencies.
$commands = new CurrencyCommandService($commandRepository, $reader, $usageChecker ?? null);
```

The PDO connection must use exception error mode; the Package also fails
explicitly when `PDO::prepare()` returns `false`.

---

## 6. Database schema and content identity

The canonical schema is [`schema/currency.sql`](schema/currency.sql) (see
[`schema/README.md`](schema/README.md) for install and database rules). It
creates exactly two package-owned tables:

```sql
maa_currency_currencies         -- ISO 4217 code, symbol, decimal_places, is_active, display_order
maa_currency_currency_contents  -- (currency_id, language_code) content identity; NULL = unlocalized
```

- **Content identity:** `(currency_id, language_code)` where `NULL` is the
  single unlocalized content identity and a non-NULL value is an exact-language
  identity. A generated collation-equivalent digest and unique key enforce
  uniqueness including the `NULL` scope (`uq_maa_currency_currency_contents_identity`).
- **Language policy:** `language_code` is stored as a Host-owned identity string
  (max 16 characters, non-blank when non-NULL). The schema has no foreign key or
  join to a Host table or language package table. No implicit language fallback
  is performed by the Package.
- **Internal integrity:** every table has `PRIMARY KEY (id)`; `code` is unique;
  `decimal_places` is `NULL` or `0..4`; `name` is non-blank and at most 50
  characters; `currency_id` references `maa_currency_currencies(id)` with
  `ON DELETE CASCADE ON UPDATE CASCADE`. Currencies are never soft-deleted;
  hidden currencies retain their row with `is_active = 0`.
- **Installation:** apply the schema once to a fresh database (`mysql ... <
  schema/currency.sql`). It defines no triggers, routines, or seed data.

---

## 7. Management read service — `CurrencyManagementQueryServiceInterface`

Pagination mechanics are delegated to `maatify/php-persistence`
(`Maatify\PhpPersistence\Pagination\Repository\PdoPaginator` and its
`PdoPaginationQueryDescriptor`, `PageRequest`, `PaginationConfig`, and
`PageResultDTO`). The Package owns criteria, SQL, row mapping, and domain
visibility; the shared library owns page/per-page normalization, total/filtered
count execution, offset handling, deterministic sorting, and canonical
pagination metadata.

```php
paginateCurrencies(
    CurrencyListCriteriaDTO $criteria,
    PageRequest $pageRequest,
): PageResultDTO<CurrencyDTO>
// Default sort: display_order ASC, tie-breaker id ASC.
// Allowed sort keys: id, code, symbol, display_order, name, is_active.
// Page size: default 20, min 1, max 200.
// total = all currencies; filtered = currencies matching criteria.
// The exact content join for $criteria->languageCode supplies CurrencyDTO::$name
// (null language code = unlocalized content); no fallback is applied.

paginateContents(
    int $currencyId,
    CurrencyContentListCriteriaDTO $criteria,
    PageRequest $pageRequest,
): PageResultDTO<CurrencyContentDTO>
// Stored content rows of one currency only.
// Default sort: id ASC; allowed sort keys: id, language_code, name.
// Page size: default 20, min 1, max 200.
// total = all content rows of the currency; filtered = rows matching criteria.

findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO
// Exact identity lookup; null means the unlocalized identity (language_code IS NULL).
// Returns null when no row exists for that exact identity; no fallback.

getContentById(int $contentId): ?CurrencyContentDTO
// Content lookup by its own row identity; null when absent.
```

`paginateContents()` and `findContent()` require a positive `currencyId`;
`getContentById()` requires a positive `contentId`; a non-null `languageCode`
must not be blank. Invalid inputs raise `CurrencyInvalidArgumentException`
before any persistence call. Stored-row hydration failures raise
`CurrencyHydrationException`.

`PageResultDTO` provides the canonical pagination result:

```php
$page->data          // list<TItem> mapped objects (CurrencyDTO or CurrencyContentDTO)
$page->page          // normalized one-based page
$page->perPage       // normalized page size
$page->total         // unfiltered total
$page->filtered      // criteria-matching count
$page->totalPages    // total pages for filtered count
$page->hasNext       // bool
$page->hasPrevious   // bool
$page->sortBy        // resolved whitelist key
$page->sortDirection // Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum
```

No snapshot guarantee across the separate count/data reads is claimed by the
Package; a Host that needs a single snapshot establishes its own transaction and
isolation conditions on the shared PDO connection.

---

## 8. Consumer read service — `CurrencyQueryServiceInterface`

All currency reads accept an optional exact `$languageCode`:

- `null` selects the unlocalized content identity (`language_code IS NULL`).
- A non-null value selects that exact language content identity.
- No implicit fallback to another language or to unlocalized content is
  performed; `CurrencyDTO::$name` / `CurrencyDropdownItemDTO::$name` is null
  when the exact content row is absent. The Host applies fallback policy.

### 8.1 Currency reads

```php
activeList(?string $languageCode = null): list<CurrencyDTO>
// Returns active currencies only, ordered by display_order ASC, id ASC.

getById(int $id, ?string $languageCode = null): CurrencyDTO
getByCode(string $code, ?string $languageCode = null): CurrencyDTO
// Throw CurrencyNotFoundException when no currency row matches.
// $code is matched after strtoupper(trim()).
```

`getById()`, `dropdownFindById()`, and other query methods that take a currency
or content identifier require a positive integer; every non-null
`languageCode` must not be blank. Invalid inputs raise
`CurrencyInvalidArgumentException` before any persistence call. Malformed
stored rows raise `CurrencyHydrationException` instead of returning partial
data.

### 8.2 Dropdown reads

```php
dropdownFindById(int $id, ?string $languageCode = null): ?CurrencyDropdownItemDTO
dropdownFindByCode(string $code, ?string $languageCode = null): ?CurrencyDropdownItemDTO
dropdownListAll(?string $languageCode = null): CurrencyDropdownCollectionDTO
dropdownListActive(?string $languageCode = null): CurrencyDropdownCollectionDTO
```

- Exact nullable content matching as above; no implicit fallback.
- Ordered by `display_order ASC, id ASC`.
- `dropdownFindById`/`dropdownFindByCode` return `null` when the currency does not
  exist; `dropdownListActive` returns active currencies only.
- `dropdownListAll`/`dropdownListActive` return all matching rows without
  pagination.

### 8.3 Decimal places read

```php
decimalPlacesForCode(string $code): ?int
// Delegates to CurrencyDecimalPlacesReaderInterface::decimalPlacesForCode().
// Returns the stored 0..4 minor units, or null when unknown or not configured.
// Independent of is_active; $code is compared after strtoupper(trim()).
```

---

## 9. Command service — `CurrencyCommandServiceInterface`

### 9.1 Create currency

```php
create(CreateCurrencyCommand $command): CurrencyDTO
// throws CurrencyCodeAlreadyExistsException
// throws CurrencyNotFoundException when the created row cannot be read back
// throws CurrencyPersistenceException when PDO storage fails
// Input contract (including decimalPlaces 0..4) is validated by CreateCurrencyCommand.
```

- Structural row only; the name/content row is created separately with
  `createContent()`.
- The repository `create()` returns the verified generated integer identity
  (`1..4294967295`); the service reads the persisted row back through the query
  reader and returns that DTO. A failed insert, invalid `lastInsertId()`, or
  unreadable created row cannot produce a successful result.
- `code` is normalized to uppercase before persistence.
- `display_order` is assigned by `maatify/php-persistence` Ordering API through
  `getNextPositionForUpdate()` inside `PdoTransactionRunner` (the write and
  position allocation commit together; a caller-owned transaction is joined).
- Concurrency: an owned standalone transaction uses the persistence deadlock
  replay (up to 3 MySQL deadlock replays); successful concurrent standalone
  creations receive distinct sequence positions. When contention exhausts the
  bounded replay, or when a caller-owned transaction is joined (no replay),
  the PDO failure surfaces as `CurrencyPersistenceException` with the original
  `PDOException` as `previous`, leaving no partial row or position; the Host
  owns retry/serialization for caller-owned transactions.

### 9.2 Update currency

```php
update(UpdateCurrencyCommand $command): CurrencyDTO
// throws CurrencyNotFoundException, CurrencyCodeAlreadyExistsException,
//        CurrencyPrecisionLockedException, CurrencyPersistenceException
// Input contract (including positive id and decimalPlaces 0..4 or null) is validated
// by UpdateCurrencyCommand.
```

- Full structural replace; `display_order` is never updated here.
- When the repository implements `CurrencyWriteScopeInterface` (the PDO
  repository does), the service runs the read/check/update inside
  `withLockedCurrency()` (`SELECT ... FOR UPDATE` inside a persistence
  transaction). Otherwise it uses an unlocked existence pre-check.
- Repository `update()` returns a changed-state `bool`: `true` when a row
  changed, `false` when no row changed (missing target or identical stored
  values). The service never treats that `false` as proof of target absence;
  it reads the persisted row back (and the locked scope or read-back proves
  presence), returning the updated `CurrencyDTO`.
- Names are not part of the structural update; use content commands.

### 9.3 Update status

```php
updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO
// throws CurrencyNotFoundException
// throws CurrencyPersistenceException when PDO storage fails
// Input contract (positive id) is validated by UpdateCurrencyStatusCommand.
```

- Uses the same locked currency scope as `update()` when available, otherwise
  an existence pre-check.
- Repository `updateStatus()` returns a changed-state `bool`; the service reads
  the persisted row back and returns the updated `CurrencyDTO`. An unchanged
  status update still succeeds and returns the current row.

### 9.4 Protection after financial use

`maa_currency_currencies.decimal_places` is the single source of truth for a
currency's decimal places. `NULL` means "not configured yet" (no default).

- Changing `code`, or moving `decimal_places` from one configured value to
  another, is refused with `CurrencyPrecisionLockedException` when the currency
  is used financially. The row is not changed.
- `NULL` → value is always allowed. Any change is allowed for an unused currency.
- "Used financially" is answered by the Host-implemented
  `CurrencyFinancialUsageCheckerInterface::isUsedFinancially(int $currencyId,
  string $currencyCode): bool`. **When no checker is bound, every restricted
  change is refused (fail closed).** A throwing checker aborts the change.

### 9.5 Reorder

```php
reorder(int $id, int $newOrder): void
// throws CurrencyNotFoundException
// throws CurrencyInvalidArgumentException when id < 1 or newOrder < 1
// throws CurrencyPersistenceException when PDO storage fails
```

- Movement is delegated entirely to `maatify/php-persistence` Ordering API
  (`ScopedOrderingManager::moveWithinScope`). Persistence owns clamping to the
  locked maximum, scope locking, range shifting, transaction/savepoint
  ownership, and identifier validation.
- The repository contract returns `bool`: `true` when the row moved or already
  sits at the requested/clamped position; `false` only when the target row does
  not exist in the ordering scope (the PDO repository distinguishes a proven
  missing target from an undone zero-row move, raising
  `CurrencyPersistenceException::orderingMoveNotApplied` for the latter). The
  service converts `false` to `CurrencyNotFoundException`.

### 9.6 Content create, update, delete

```php
createContent(CreateCurrencyContentCommand $command): CurrencyContentDTO
// throws CurrencyNotFoundException when the currency does not exist
// throws CurrencyContentAlreadyExistsException for a duplicate exact identity
//        (currency_id, language_code); NULL is the unlocalized identity
// throws CurrencyContentNotFoundException when the created row cannot be read back
// throws CurrencyPersistenceException when PDO storage fails

updateContent(UpdateCurrencyContentCommand $command): CurrencyContentDTO
// throws CurrencyContentNotFoundException when the content row does not exist
// throws CurrencyPersistenceException when PDO storage fails
// Updates only the name; currency and language identity are immutable.

deleteContent(DeleteCurrencyContentCommand $command): void
// throws CurrencyContentNotFoundException when the content row does not exist
// throws CurrencyPersistenceException when PDO storage fails
// Hard-deletes the content row; no fallback row is created or promoted.
```

- Repository `createContent()` returns the verified generated integer identity;
  the service reads the persisted row back and returns that DTO.
- Repository `updateContent()` and `deleteContent()` return documented boolean
  outcomes (changed-state and deleted-row respectively). The service establishes
  existence separately and reads content back; a missing target raises
  `CurrencyContentNotFoundException`.

The Host owns semantic language-code validation; the Package performs only
syntactic/storage validation through the schema constraints.

---

## 10. Host boundary contracts

### 10.1 `CurrencyFinancialUsageCheckerInterface`

```php
interface CurrencyFinancialUsageCheckerInterface
{
    public function isUsedFinancially(int $currencyId, string $currencyCode): bool;
}
```

Implemented by the Host (the owner of financial tables). The Package calls it
inside the locked currency scope when available. Missing checker = fail closed
for restricted changes.

### 10.2 `CurrencyWriteScopeInterface`

```php
interface CurrencyWriteScopeInterface
{
    /** @param Closure(CurrencyDTO): CurrencyDTO $write */
    public function withLockedCurrency(int $id, Closure $write): CurrencyDTO;
}
```

Optional persistence capability implemented by
`PdoCurrencyCommandRepository`; runs the callback inside
`PdoTransactionRunner` with the currency row locked `FOR UPDATE`.

---

## 11. Repository contracts

- **`CurrencyCommandRepositoryInterface`** — structural currency writes and
  content writes with these return contracts:

  | Operation | Return | Documented semantics |
  |---|---|---|
  | `create(CreateCurrencyCommand)` | `int` | Verified generated currency identity (`1..4294967295`); `lastInsertId()` validated and persisted row verified before success |
  | `update(UpdateCurrencyCommand)` | `bool` | Changed-state: `true` when the UPDATE changed a row; `false` when no row changed (missing or identical values). `false` is not target-absence proof |
  | `updateStatus(UpdateCurrencyStatusCommand)` | `bool` | Changed-state, same semantics as `update()` |
  | `reorder(int $id, int $newOrder)` | `bool` | `true` when moved or already at requested/clamped position; `false` only when the target is proven missing in the ordering scope |
  | `createContent(CreateCurrencyContentCommand)` | `int` | Verified generated content identity (`1..4294967295`); `lastInsertId()` validated and persisted row verified before success |
  | `updateContent(UpdateCurrencyContentCommand)` | `bool` | Changed-state: `true` changed, `false` no row changed (missing or identical values) |
  | `deleteContent(DeleteCurrencyContentCommand)` | `bool` | `true` when the DELETE removed one row; `false` when no row matched |
- **`CurrencyQueryReaderInterface`** — consumer lookups
  (`listActiveCurrencies`, `findById`, `findByCode`), exact content lookups
  (`findContent`, `findContentById`), management pagination
  (`paginateCurrencies`, `paginateContentsForCurrency`), and aggregate
  `maxDisplayOrder()`.
- **`CurrencyWriteScopeInterface`** — locked-currency transaction boundary
  described above.
- **`CurrencyDropdownQueryInterface`** — exact-language dropdown lookups and
  lists.
- **`CurrencyDecimalPlacesReaderInterface`** — exact decimal-places read by
  currency code.
- **PDO implementations:** `PdoCurrencyCommandRepository`,
  `PdoCurrencyQueryReader`, `PdoCurrencyDropdownQuery`,
  `PdoCurrencyDecimalPlacesReader`. SQL stays in these repository classes;
  services depend only on contracts.

---

## 12. Exceptions

### Package-defined exceptions

All package-defined exceptions implement `CurrencyExceptionInterface` and
extend `maatify/exceptions` families.

| Exception | Family | HTTP | When thrown |
|---|---|---|---|
| `CurrencyNotFoundException` | NotFound | 404 | Currency id/code lookup found no row; `reorder()` target missing |
| `CurrencyContentNotFoundException` | NotFound | 404 | Content row not found by content id |
| `CurrencyCodeAlreadyExistsException` | Conflict | 409 | Duplicate ISO 4217 code on create/update (MySQL `errorInfo` SQLSTATE `23000`, driver code `1062`) |
| `CurrencyContentAlreadyExistsException` | Conflict | 409 | Content already exists for the exact `(currency_id, language_code)` identity (MySQL `errorInfo` SQLSTATE `23000`, driver code `1062`) |
| `CurrencyInvalidArgumentException` | Validation | 400 | Blank required command/criteria/query field; non-positive Host ID; invalid three-letter code; `decimalPlaces` outside `0..4`; `newOrder < 1`; invalid criteria filter |
| `CurrencyPrecisionLockedException` | Validation | 400 | `code` or an already configured `decimal_places` changed on a financially used currency, or no usage checker bound |
| `CurrencyPersistenceException` | System | 500 | PDO prepare/execution/fetch failure (original `PDOException` preserved as `previous`); invalid generated identity after INSERT; or an ordering move not applied to an existing target |
| `CurrencyHydrationException` | System | 500 | Missing, mistyped, or out-of-range stored row value while hydrating a DTO or scalar read; malformed rows are never silently skipped or cast |

```php
try {
    $commands->update($command);
} catch (CurrencyExceptionInterface $e) {
    // Handle any package-defined exception uniformly.
}
```

### Infrastructure wrapping and external throwables

- PDO driver failures at package repository boundaries are wrapped in
  `CurrencyPersistenceException` with the original `PDOException` preserved as
  `previous`. `PDO::prepare()` returning `false` raises the named
  `CurrencyPersistenceException::prepareFailed` classification.
- Duplicate-key conversion requires documented MySQL driver evidence:
  `PDOException::$errorInfo[0] === '23000'` and driver code `1062`; the schema
  has one non-primary UNIQUE constraint per package table. Conflict exceptions
  preserve the original `PDOException` as `previous`. Any other PDO error,
  including other SQLSTATE `23xxx` errors, is not classified as a conflict and
  is wrapped as `CurrencyPersistenceException`.
- Arbitrary `Throwable` instances are not blindly wrapped.
- Exceptions raised by the delegated `maatify/php-persistence` operations
  (`OrderingExecutionException`, `TransactionExecutionException`,
  `PaginationExecutionException`, and related package exceptions) propagate
  unchanged and implement `PhpPersistenceExceptionInterface`, not
  `CurrencyExceptionInterface`.
- Exceptions raised by the Host-provided
  `CurrencyFinancialUsageCheckerInterface` callback propagate unchanged; the
  Package does not convert Host failures into package-defined exceptions.

---

## 13. Behavioral summary

1. **Currencies are structural; content is separate and exact.** A currency row
   holds code/symbol/minor units/activation/display order. Names live in
   `maa_currency_currency_contents` keyed by `(currency_id, language_code)`;
   `NULL` is the single unlocalized content identity. No implicit fallback is
   performed.
2. **Language belongs to the Host.** The Package stores a validated syntactic
   language code string only; it never reads, joins, creates, or drops a Host
   language table and does not depend on a language package.
3. **Ordering and pagination are delegated to `maatify/php-persistence`.**
   `create()` allocates positions with `getNextPositionForUpdate()` inside
   `PdoTransactionRunner`; `reorder()` delegates to
   `ScopedOrderingManager::moveWithinScope`; management pagination delegates to
   `PdoPaginator`/`PageRequest`/`PageResultDTO`; financial locking uses
   `PdoTransactionRunner`.
4. **Public interactions are contract-driven.** Services, repositories,
   dropdown reads, decimal-places reads, criteria, and the Host financial
   boundary all have explicit interfaces; concrete PDO classes stay behind them.
5. **Schema is package-owned and canonical.** Only two prefixed tables exist in
   [`schema/currency.sql`](schema/currency.sql), with documented policies and
   column comments; see [`schema/README.md`](schema/README.md).
6. **Repository results and hydration are explicit.** Command repository
   `create()`/`createContent()` return verified generated integer identities;
   mutation methods return documented changed-state/deleted/missing-target
   booleans; malformed stored rows fail with `CurrencyHydrationException`
   rather than coercing or disappearing silently.

### Concurrency and transaction boundaries

- The Host owns any outer transaction on the supplied PDO connection. Package
  operations that use `PdoTransactionRunner` join it without beginning,
  committing, rolling back, or replaying it.
- Standalone `create()` replays owned transactions after MySQL deadlocks at
  most 3 times through the persistence runner; standalone `reorder()` uses the
  persistence scope lock; `update()` and `updateStatus()` serialize through
  `withLockedCurrency()` with `SELECT ... FOR UPDATE`.
- Only standalone `create()` has bounded persistence deadlock replay;
  `reorder()`, `update()`, `updateStatus()`, and caller-owned transactions are
  never retried by the Package. MySQL deadlock (driver code 1213) or lock-wait
  timeout (driver code 1205) boundaries stay with the Host for
  retry/serialization; PDO failures on all package storage paths, including
  lock acquisition, surface as `CurrencyPersistenceException` preserving the
  original `PDOException` as `previous`. Concurrent first inserts or writes in
  one outer transaction must be serialized by the Host.
- Successful concurrent creations and reorders preserve the unique contiguous
  `display_order` sequence; failed contention leaves no partial or duplicate
  position.

---

## 14. Documentation and verification references

- [`schema/README.md`](schema/README.md) — schema install, content identity,
  database-enforced rules, and verification.
- [`docs/guides/USAGE_GUIDE.md`](docs/guides/USAGE_GUIDE.md) — consumer
  integration workflows, capability map, and failure/transaction boundaries.
- [`examples/`](examples/) — runnable public-API examples executed by the
  example smoke gate.
- [`docs/CI_VERIFICATION.md`](docs/CI_VERIFICATION.md) — pinned tools, local
  parity command sequence, and CI gates.
- Unit suite: `tests/Unit/` (`composer test:unit`); contract coverage, schema
  contract, DTO, service, and repository tests.
- Integration suite: `tests/Integration/` (`composer test:integration` against
  disposable MySQL; `composer test` runs both suites through the integration
  orchestration); MySQL `8.0.16` and `8.4` with a repeated run proving
  repeatability, including real MySQL concurrency verification
  (`ConcurrencyIntegrationTest`).
- Consumer Verification Harness: `tests/Consumer/consumer-workflow.php` executed
  through `scripts/verify-consumer.sh` (`composer verify:consumer`, requiring
  Docker and `COMPOSER_PHAR`); creates a clean Composer consumer root outside
  the Package root, installs `maatify/php-currency` as a dependency with production
  autoload, applies the installed artifact's `schema/currency.sql`, and runs
  the documented public API workflow twice against fresh disposable MySQL.
- Code style: `.php-cs-fixer.php` (`@PER-CS3x0`, non-risky) with
  `composer format` and `composer format:check`.
