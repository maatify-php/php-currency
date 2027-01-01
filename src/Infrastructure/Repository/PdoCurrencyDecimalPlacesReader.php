<?php

declare(strict_types=1);

namespace Maatify\Currency\Infrastructure\Repository;

use Maatify\Currency\Contract\CurrencyDecimalPlacesReaderInterface;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use PDO;

final readonly class PdoCurrencyDecimalPlacesReader implements CurrencyDecimalPlacesReaderInterface
{
    public function __construct(
        private PDO $pdo,
    ) {}

    public function decimalPlacesForCode(string $code): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT `decimal_places` FROM `currencies` WHERE `code` = :code LIMIT 1',
        );
        if ($stmt === false) {
            throw CurrencyPersistenceException::prepareFailed('decimal_places lookup');
        }

        $stmt->execute([':code' => strtoupper(trim($code))]);
        $value = $stmt->fetchColumn();

        if ($value === false || $value === null) {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
