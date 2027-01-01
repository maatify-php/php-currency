/* ==========================================================
 * maatify/currency — canonical schema
 * ----------------------------------------------------------
 * Tables (prefix `maa_currency_`, Package Building §6):
 *   1) maa_currency_currencies
 *   2) maa_currency_currency_translations
 *
 * Policies
 * - Primary key: every table has `PRIMARY KEY (id)`.
 * - Soft delete: none. The Package has no currency delete operation;
 *   a currency is hidden with `is_active = 0`. A translation row can be
 *   removed explicitly through `deleteTranslation()`.
 * - Display order: `maa_currency_currencies.display_order`, lower = earlier
 *   (one global sequence, no scope column), assigned and moved by the
 *   Package through the maatify/php-persistence Ordering API.
 * - Uniqueness: one row per ISO 4217 `code` (case-insensitive under the
 *   column collation, stored uppercase by the Package); one translation row
 *   per (`currency_id`, `language_id`).
 * - Foreign keys:
 *     maa_currency_currency_translations.currency_id -> maa_currency_currencies.id
 *       ON DELETE CASCADE ON UPDATE CASCADE
 *   `language_id` is a Host-provided language identity stored only as a stable
 *   external value. No FK and no JOIN to a Host table or to any language
 *   package table; the Package never creates or drops Host tables.
 * - Charset/collation: utf8mb4 / utf8mb4_unicode_ci. `code` is matched
 *   case-insensitively by this collation; the Package stores uppercase codes.
 * - Install: apply this file once to a fresh database. It creates tables only
 *   and defines no triggers, routines, or seed rows.
 * ========================================================== */

CREATE TABLE `maa_currency_currencies` (
    `id`             INT UNSIGNED     NOT NULL AUTO_INCREMENT
        COMMENT 'Internal numeric currency identity',

    `code`           CHAR(3)          NOT NULL
        COMMENT 'ISO 4217 currency code (USD, QAR, EUR); stored uppercase; unique under the column collation',

    `name`           VARCHAR(50)      NOT NULL
        COMMENT 'Base currency name (English or the default locale)',

    `symbol`         VARCHAR(10)      NOT NULL
        COMMENT 'ISO 4217 currency symbol (for example $ or EUR); never translated',

    `decimal_places` TINYINT UNSIGNED NULL
        COMMENT 'ISO 4217 minor units (0..4); NULL means not configured yet',

    `is_active`      TINYINT(1)       NOT NULL DEFAULT 1
        COMMENT '1 = offered by the application layer, 0 = hidden',

    `display_order`  INT UNSIGNED     NOT NULL DEFAULT 0
        COMMENT 'Display position, lower = earlier; assigned and moved by the Package through maatify/php-persistence Ordering',

    `created_at`     DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP
        COMMENT 'Creation timestamp',

    `updated_at`     DATETIME         NULL ON UPDATE CURRENT_TIMESTAMP
        COMMENT 'Last update timestamp, NULL until the first update',

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maa_currency_currencies_code` (`code`),
    KEY `idx_maa_currency_currencies_is_active` (`is_active`),
    KEY `idx_maa_currency_currencies_display_order` (`display_order`),
    CONSTRAINT `chk_maa_currency_currencies_decimal_places`
        CHECK (`decimal_places` IS NULL OR `decimal_places` BETWEEN 0 AND 4)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='ISO 4217 currency catalog with base names, minor units, and display ordering';

CREATE TABLE `maa_currency_currency_translations` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT
        COMMENT 'Internal numeric translation identity',

    `currency_id` INT UNSIGNED NOT NULL
        COMMENT 'Owning currency (maa_currency_currencies.id); deleted with its currency',

    `language_id` INT UNSIGNED NOT NULL
        COMMENT 'Host-provided ID. No FK.',

    `name`        VARCHAR(50)  NOT NULL
        COMMENT 'Localised currency name',

    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
        COMMENT 'Creation timestamp',

    `updated_at`  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP
        COMMENT 'Last update timestamp, NULL until the first update',

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_maa_currency_currency_translations_pair` (`currency_id`, `language_id`),
    KEY `idx_maa_currency_currency_translations_language` (`language_id`),
    CONSTRAINT `fk_maa_currency_currency_translations_currency`
        FOREIGN KEY (`currency_id`)
            REFERENCES `maa_currency_currencies` (`id`)
            ON DELETE CASCADE
            ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Localised currency names per language with base-name fallback';
