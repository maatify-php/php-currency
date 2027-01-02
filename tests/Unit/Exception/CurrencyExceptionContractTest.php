<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Exception;

use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyExceptionInterface;
use Maatify\Currency\Exception\CurrencyHydrationException;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;
use Maatify\Exceptions\Enum\ErrorCategoryEnum;
use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\MaatifyException;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(CurrencyCodeAlreadyExistsException::class)]
#[CoversClass(CurrencyContentAlreadyExistsException::class)]
#[CoversClass(CurrencyContentNotFoundException::class)]
#[CoversClass(CurrencyExceptionInterface::class)]
#[CoversClass(CurrencyHydrationException::class)]
#[CoversClass(CurrencyInvalidArgumentException::class)]
#[CoversClass(CurrencyNotFoundException::class)]
#[CoversClass(CurrencyPersistenceException::class)]
#[CoversClass(CurrencyPrecisionLockedException::class)]
/**
 * Contract coverage for every package-defined exception family, HTTP status, category, error code, and previous link.
 */
final class CurrencyExceptionContractTest extends TestCase
{
    #[Test]
    public function all_package_exceptions_implement_the_marker_and_expected_maatify_taxonomy(): void
    {
        $driverFailure = new PDOException('driver failure');
        $cases = [
            'not found id' => [CurrencyNotFoundException::withId(7), 404, ErrorCategoryEnum::NOT_FOUND, ErrorCodeEnum::RESOURCE_NOT_FOUND],
            'not found code' => [CurrencyNotFoundException::withCode('USD'), 404, ErrorCategoryEnum::NOT_FOUND, ErrorCodeEnum::RESOURCE_NOT_FOUND],
            'content not found' => [CurrencyContentNotFoundException::withId(7), 404, ErrorCategoryEnum::NOT_FOUND, ErrorCodeEnum::RESOURCE_NOT_FOUND],
            'code conflict' => [CurrencyCodeAlreadyExistsException::withCode('USD', $driverFailure), 409, ErrorCategoryEnum::CONFLICT, ErrorCodeEnum::CONFLICT],
            'content conflict unlocalized' => [CurrencyContentAlreadyExistsException::for(7, null, $driverFailure), 409, ErrorCategoryEnum::CONFLICT, ErrorCodeEnum::CONFLICT],
            'content conflict localized' => [CurrencyContentAlreadyExistsException::for(7, 'ar'), 409, ErrorCategoryEnum::CONFLICT, ErrorCodeEnum::CONFLICT],
            'invalid display order' => [CurrencyInvalidArgumentException::invalidDisplayOrder(0), 400, ErrorCategoryEnum::VALIDATION, ErrorCodeEnum::INVALID_ARGUMENT],
            'invalid decimal places' => [CurrencyInvalidArgumentException::invalidDecimalPlaces(5), 400, ErrorCategoryEnum::VALIDATION, ErrorCodeEnum::INVALID_ARGUMENT],
            'empty field' => [CurrencyInvalidArgumentException::emptyField('name'), 400, ErrorCategoryEnum::VALIDATION, ErrorCodeEnum::INVALID_ARGUMENT],
            'invalid identifier' => [CurrencyInvalidArgumentException::invalidIdentifier('id', 0), 400, ErrorCategoryEnum::VALIDATION, ErrorCodeEnum::INVALID_ARGUMENT],
            'invalid code' => [CurrencyInvalidArgumentException::invalidCode('US1'), 400, ErrorCategoryEnum::VALIDATION, ErrorCodeEnum::INVALID_ARGUMENT],
            'precision code lock' => [CurrencyPrecisionLockedException::codeChange('USD'), 400, ErrorCategoryEnum::VALIDATION, ErrorCodeEnum::INVALID_ARGUMENT],
            'precision decimal lock' => [CurrencyPrecisionLockedException::decimalPlacesChange('USD', 2, 3), 400, ErrorCategoryEnum::VALIDATION, ErrorCodeEnum::INVALID_ARGUMENT],
            'hydration failure' => [CurrencyHydrationException::invalidField('display_order'), 500, ErrorCategoryEnum::SYSTEM, ErrorCodeEnum::MAATIFY_ERROR],
            'persistence prepare' => [CurrencyPersistenceException::prepareFailed('SELECT 1'), 500, ErrorCategoryEnum::SYSTEM, ErrorCodeEnum::DATABASE_CONNECTION_FAILED],
            'persistence driver' => [CurrencyPersistenceException::fromPdoException($driverFailure), 500, ErrorCategoryEnum::SYSTEM, ErrorCodeEnum::DATABASE_CONNECTION_FAILED],
            'persistence ordering' => [CurrencyPersistenceException::orderingMoveNotApplied(7), 500, ErrorCategoryEnum::SYSTEM, ErrorCodeEnum::DATABASE_CONNECTION_FAILED],
            'persistence invalid created identity' => [CurrencyPersistenceException::invalidCreatedIdentity(), 500, ErrorCategoryEnum::SYSTEM, ErrorCodeEnum::DATABASE_CONNECTION_FAILED],
        ];

        foreach ($cases as $label => [$exception, $status, $category, $code]) {
            self::assertInstanceOf(CurrencyExceptionInterface::class, $exception, $label);
            self::assertInstanceOf(MaatifyException::class, $exception, $label);
            self::assertTrue((new ReflectionClass($exception))->isFinal(), $label . ' must be final');
            self::assertSame($status, $exception->getHttpStatus(), $label);
            self::assertSame($category, $exception->getCategory(), $label);
            self::assertSame($code, $exception->getErrorCode(), $label);
            self::assertNotSame('', $exception->getMessage(), $label);
        }

        self::assertSame($driverFailure, CurrencyCodeAlreadyExistsException::withCode('USD', $driverFailure)->getPrevious());
        self::assertSame($driverFailure, CurrencyContentAlreadyExistsException::for(7, null, $driverFailure)->getPrevious());
    }
}
