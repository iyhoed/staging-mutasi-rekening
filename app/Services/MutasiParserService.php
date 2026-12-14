<?php

namespace App\Services;

use App\Models\MutasiTransaction;

class MutasiParserService
{
    public function parse(string $filePath, int $year): array
    {
        $yearStr = sprintf('%04d', $year);

        $meta = [
            'account_number' => null,
            'account_name' => null,
            'period' => null,
        ];

        $rawLines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$rawLines) {
            return ['meta' => $meta, 'rows' => [], 'skipped' => 0];
        }

        $rawLines[0] = preg_replace('/^\xEF\xBB\xBF/', '', $rawLines[0]);
        $delimiter = substr_count($rawLines[0], '|') >= 3 ? '|' : ',';

        $occurrenceInBatch = [];
        $rows = [];
        $skipped = 0;

        foreach ($rawLines as $line) {
            $row = str_getcsv($line, $delimiter);
            if (!$row || count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) {
                continue;
            }

            $c0 = trim((string)($row[0] ?? ''));

            if (str_contains($c0, ':')) {
                [$k, $v] = array_map('trim', explode(':', $c0, 2));
                if ($k === 'No. rekening') {
                    $meta['account_number'] = $v;
                } elseif ($k === 'Nama') {
                    $meta['account_name'] = $v;
                } elseif ($k === 'Periode') {
                    $meta['period'] = $v;
                }
                continue;
            }

            if (in_array(strtolower($c0), ['tanggal', 'tanggal transaksi', 'informasi rekening - mutasi rekening'], true)) {
                continue;
            }

            $trxNo = null;
            $branch = null;
            $balance = null;

            if ($delimiter === '|' && count($row) >= 5) {
                $tglRaw = $c0;
                $desc = preg_replace('/\s+/', ' ', trim((string)($row[1] ?? '')));
                $branch = trim((string)($row[2] ?? ''));
                $nominalRaw = trim((string)($row[3] ?? ''));
                $dc = strtoupper(trim((string)($row[4] ?? '')));
                $balance = trim((string)($row[5] ?? ''));

                if (preg_match('/^\d{2}\/\d{2}$/', $tglRaw)) {
                    $trxDate = "{$tglRaw}/{$yearStr}";
                } elseif (preg_match('/^(\d{2}\/\d{2})\/\d{4}$/', $tglRaw, $dm)) {
                    $trxDate = "{$dm[1]}/{$yearStr}";
                } else {
                    $trxDate = "01/01/{$yearStr}";
                }
            } else {
                if (!($c0 === 'PEND' || preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $c0))) {
                    continue;
                }
                $desc = preg_replace('/\s+/', ' ', trim((string)($row[1] ?? '')));
                $branch = trim((string)($row[2] ?? ''));
                $jumlahStr = trim((string)($row[3] ?? ''));
                $balance = trim((string)($row[4] ?? ''));

                $nominalRaw = $jumlahStr;
                $dc = '';
                if (preg_match('/^(.*?)\s+(DB|CR)$/i', $jumlahStr, $m)) {
                    $nominalRaw = trim($m[1]);
                    $dc = strtoupper($m[2]);
                }

                if (preg_match('/\b(\d{4}\/[A-Z0-9]+\/[A-Z0-9]+)\b/', $desc, $tm)) {
                    $trxNo = $tm[1];
                }

                $trxDate = $this->resolveDateWithYear($trxNo, $c0, (string)$meta['period'], $yearStr);
            }

            $nominalClean = str_replace(',', '', $nominalRaw);
            $nominalNum = (float)$nominalClean;

            $nominalDisplay = number_format($nominalNum, 2, '.', ',');
            $nominalDot = number_format($nominalNum, 2, '.', '');
            $nominalComma = number_format($nominalNum, 2, ',', '');

            $descNorm = strtolower(preg_replace('/\s+/', ' ', $desc));
            $baseFp = hash('sha256', "{$dc}|{$nominalDot}|{$descNorm}|{$branch}");
            $occurrenceInBatch[$baseFp] = ($occurrenceInBatch[$baseFp] ?? 0) + 1;
            $occ = $occurrenceInBatch[$baseFp];
            $dedupKey = "{$baseFp}#{$occ}";

            if (MutasiTransaction::where('dedup_key', $dedupKey)->exists()) {
                $skipped++;
                continue;
            }

            $rows[] = [
                'dedup_key' => $dedupKey,
                'trx_date' => $trxDate,
                'trx_no' => $trxNo,
                'dc' => $dc,
                'branch' => $branch,
                'nominal_display' => $nominalDisplay,
                'nominal_dot' => $nominalDot,
                'nominal_comma' => $nominalComma,
                'description' => $desc,
                'balance' => $balance,
            ];
        }

        return [
            'meta' => $meta,
            'rows' => $rows,
            'skipped' => $skipped,
        ];
    }

    private function resolveDateWithYear(?string $trxNo, string $col0, string $period, string $yearStr): string
    {
        if ($trxNo && preg_match('/^(\d{2})(\d{2})\//', $trxNo, $dm)) {
            return sprintf('%s/%s/%s', $dm[1], $dm[2], $yearStr);
        }
        if (preg_match('/^(\d{2}\/\d{2})\/\d{4}$/', $col0, $cm)) {
            return "{$cm[1]}/{$yearStr}";
        }
        if (preg_match('/^(\d{2}\/\d{2})\/\d{4}/', trim($period), $pm)) {
            return "{$pm[1]}/{$yearStr}";
        }
        return "01/01/{$yearStr}";
    }
}