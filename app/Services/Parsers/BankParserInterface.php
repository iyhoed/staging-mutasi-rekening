<?php

namespace App\Services\Parsers;

interface BankParserInterface
{
    /**
     * @return array{meta: array{account_number: ?string, account_name: ?string, period: ?string}, rows: list<array<string, mixed>>, skipped: int}
     */
    public function parse(string $filePath, int $year, string $bankCode, string $accountNumber): array;
}
