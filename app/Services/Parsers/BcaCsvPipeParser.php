<?php

namespace App\Services\Parsers;

use App\Models\MutasiTransaction;

class BcaCsvPipeParser implements BankParserInterface
{
    public function parse(string $filePath, int $year, string $bankCode, string $accountNumber): array
    {
        $yearString = sprintf('%04d', $year);
        $meta = ['account_number' => $accountNumber, 'account_name' => null, 'period' => null];
        $rawLines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if (! $rawLines) {
            return ['meta' => $meta, 'rows' => [], 'skipped' => 0];
        }

        $rawLines[0] = preg_replace('/^\xEF\xBB\xBF/', '', $rawLines[0]);
        $delimiter = substr_count($rawLines[0], '|') >= 3 ? '|' : ',';
        $occurrences = [];
        $rows = [];
        $skipped = 0;

        foreach ($rawLines as $line) {
            $row = str_getcsv($line, $delimiter);
            if (! $row || count(array_filter($row, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $firstColumn = trim((string) ($row[0] ?? ''));
            if (str_contains($firstColumn, ':')) {
                [$key, $value] = array_map('trim', explode(':', $firstColumn, 2));
                if ($key === 'No. rekening') {
                    $meta['account_number'] = $value;
                } elseif ($key === 'Nama') {
                    $meta['account_name'] = $value;
                } elseif ($key === 'Periode') {
                    $meta['period'] = $value;
                }

                continue;
            }

            if (in_array(strtolower($firstColumn), ['tanggal', 'tanggal transaksi', 'informasi rekening - mutasi rekening'], true)) {
                continue;
            }

            $transactionNumber = null;
            if ($delimiter === '|' && count($row) >= 5) {
                $dateRaw = $firstColumn;
                $description = preg_replace('/\s+/', ' ', trim((string) ($row[1] ?? '')));
                $branch = trim((string) ($row[2] ?? ''));
                $nominalRaw = trim((string) ($row[3] ?? ''));
                $dc = strtoupper(trim((string) ($row[4] ?? '')));
                $balance = trim((string) ($row[5] ?? ''));
                $transactionDate = preg_match('/^\d{2}\/\d{2}$/', $dateRaw)
                    ? "{$dateRaw}/{$yearString}"
                    : (preg_match('/^(\d{2}\/\d{2})\/\d{4}$/', $dateRaw, $dateMatch) ? "{$dateMatch[1]}/{$yearString}" : "01/01/{$yearString}");
            } else {
                if (! ($firstColumn === 'PEND' || preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $firstColumn))) {
                    continue;
                }

                $description = preg_replace('/\s+/', ' ', trim((string) ($row[1] ?? '')));
                $branch = trim((string) ($row[2] ?? ''));
                $amount = trim((string) ($row[3] ?? ''));
                $balance = trim((string) ($row[4] ?? ''));
                $nominalRaw = $amount;
                $dc = '';
                if (preg_match('/^(.*?)\s+(DB|CR)$/i', $amount, $amountMatch)) {
                    $nominalRaw = trim($amountMatch[1]);
                    $dc = strtoupper($amountMatch[2]);
                }
                if (preg_match('/\b(\d{4}\/[A-Z0-9]+\/[A-Z0-9]+)\b/', $description, $transactionMatch)) {
                    $transactionNumber = $transactionMatch[1];
                }
                $transactionDate = $this->resolveDateWithYear($transactionNumber, $firstColumn, (string) $meta['period'], $yearString);
            }

            $nominalNumber = (float) str_replace(',', '', $nominalRaw);
            $nominalDisplay = number_format($nominalNumber, 2, '.', ',');
            $nominalDot = number_format($nominalNumber, 2, '.', '');
            $nominalComma = number_format($nominalNumber, 2, ',', '');
            $descriptionNormalized = strtolower(preg_replace('/\s+/', ' ', $description));
            $baseFingerprint = hash('sha256', implode('|', [$bankCode, $accountNumber, $dc, $nominalDot, $descriptionNormalized, $branch]));
            $occurrences[$baseFingerprint] = ($occurrences[$baseFingerprint] ?? 0) + 1;
            $dedupKey = "{$baseFingerprint}#{$occurrences[$baseFingerprint]}";

            if (MutasiTransaction::where('dedup_key', $dedupKey)->exists()) {
                $skipped++;

                continue;
            }

            $rows[] = [
                'dedup_key' => $dedupKey,
                'trx_date' => $transactionDate,
                'trx_no' => $transactionNumber,
                'dc' => $dc,
                'branch' => $branch,
                'nominal_display' => $nominalDisplay,
                'nominal_dot' => $nominalDot,
                'nominal_comma' => $nominalComma,
                'description' => $description,
                'balance' => $balance,
            ];
        }

        return ['meta' => $meta, 'rows' => $rows, 'skipped' => $skipped];
    }

    private function resolveDateWithYear(?string $transactionNumber, string $column, string $period, string $year): string
    {
        if ($transactionNumber && preg_match('/^(\d{2})(\d{2})\//', $transactionNumber, $dateMatch)) {
            return sprintf('%s/%s/%s', $dateMatch[1], $dateMatch[2], $year);
        }
        if (preg_match('/^(\d{2}\/\d{2})\/\d{4}$/', $column, $columnMatch)) {
            return "{$columnMatch[1]}/{$year}";
        }
        if (preg_match('/^(\d{2}\/\d{2})\/\d{4}/', trim($period), $periodMatch)) {
            return "{$periodMatch[1]}/{$year}";
        }

        return "01/01/{$year}";
    }
}
