<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

/**
 * Marker interface — the umbrella type for every package-defined exception
 * thrown by the Maatify Currency package.
 *
 * All concrete currency exceptions implement this interface and extend the
 * appropriate Maatify exception family class, giving callers two options:
 *
 *   catch (CurrencyExceptionInterface $e)   // catch any package-defined exception
 *   catch (CurrencyNotFoundException $e)    // catch a specific one
 *
 * External throwables from the delegated `maatify/php-persistence` dependency
 * or from a Host callback are not package-defined exceptions and propagate
 * unchanged; they do not implement this marker.
 *
 * The Maatify parent class determines the HTTP status and error category;
 * this interface provides package-level grouping without breaking that taxonomy.
 */
interface CurrencyExceptionInterface extends \Throwable {}
