<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Contract;

use Maatify\Currency\Repository\CurrencyCommandRepositoryInterface;
use Maatify\Currency\Repository\CurrencyDecimalPlacesReaderInterface;
use Maatify\Currency\Repository\CurrencyDropdownQueryInterface;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\Repository\CurrencyWriteScopeInterface;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\Currency\Service\CurrencyCommandServiceInterface;
use Maatify\Currency\Service\CurrencyManagementQueryServiceInterface;
use Maatify\Currency\Service\CurrencyQueryService;
use Maatify\Currency\Service\CurrencyQueryServiceInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Verifies that every public service/repository capability is exposed by a
 * matching contract (Package Building §23) and that each public service method
 * is declared on its interface.
 */
final class ContractCoverageTest extends TestCase
{
    #[Test]
    public function services_implement_their_public_interfaces_with_complete_method_sets(): void
    {
        self::assertInterfacesCoverClass([CurrencyCommandServiceInterface::class], CurrencyCommandService::class);
        self::assertInterfacesCoverClass(
            [CurrencyQueryServiceInterface::class, CurrencyManagementQueryServiceInterface::class],
            CurrencyQueryService::class,
        );
    }

    #[Test]
    public function pdo_implementations_implement_every_repository_contract(): void
    {
        self::assertImplements(CurrencyCommandRepositoryInterface::class, PdoCurrencyCommandRepository::class);
        self::assertImplements(CurrencyWriteScopeInterface::class, PdoCurrencyCommandRepository::class);
        self::assertImplements(CurrencyQueryReaderInterface::class, PdoCurrencyQueryReader::class);
        self::assertImplements(CurrencyDropdownQueryInterface::class, PdoCurrencyDropdownQuery::class);
        self::assertImplements(CurrencyDecimalPlacesReaderInterface::class, PdoCurrencyDecimalPlacesReader::class);

        self::assertInterfacesCoverClass(
            [CurrencyCommandRepositoryInterface::class, CurrencyWriteScopeInterface::class],
            PdoCurrencyCommandRepository::class,
        );
        self::assertInterfacesCoverClass([CurrencyQueryReaderInterface::class], PdoCurrencyQueryReader::class);
        self::assertInterfacesCoverClass([CurrencyDropdownQueryInterface::class], PdoCurrencyDropdownQuery::class);
        self::assertInterfacesCoverClass([CurrencyDecimalPlacesReaderInterface::class], PdoCurrencyDecimalPlacesReader::class);
    }

    /**
     * @param class-string $interface
     * @param class-string $class
     */
    private static function assertImplements(string $interface, string $class): void
    {
        $reflection = new ReflectionClass($class);
        self::assertTrue($reflection->implementsInterface($interface), $class . ' must implement ' . $interface);
    }

    /**
     * @param list<class-string> $interfaces
     * @param class-string $class
     */
    private static function assertInterfacesCoverClass(array $interfaces, string $class): void
    {
        $reflection = new ReflectionClass($class);
        foreach ($interfaces as $interface) {
            self::assertTrue($reflection->implementsInterface($interface), $class . ' must implement ' . $interface);
        }

        $publicMethods = [];
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() === $class && !$method->isConstructor()) {
                $publicMethods[] = $method->getName();
            }
        }
        sort($publicMethods);

        $interfaceMethods = [];
        foreach ($interfaces as $interface) {
            $interfaceReflection = new ReflectionClass($interface);
            foreach ($interfaceReflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $interfaceMethods[] = $method->getName();
            }
        }
        $interfaceMethods = array_values(array_unique($interfaceMethods));
        sort($interfaceMethods);

        self::assertSame($interfaceMethods, $publicMethods, $class . ' public methods must match its contracts');
    }
}
