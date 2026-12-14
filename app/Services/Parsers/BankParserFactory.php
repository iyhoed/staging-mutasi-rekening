<?php

namespace App\Services\Parsers;

use InvalidArgumentException;

class BankParserFactory
{
    public function make(string $bankCode): BankParserInterface
    {
        return match (strtoupper($bankCode)) {
            'BCA' => new BcaCsvPipeParser,
            default => throw new InvalidArgumentException("Parser bank belum tersedia: {$bankCode}"),
        };
    }
}
