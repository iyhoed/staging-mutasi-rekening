<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\MutasiTransaction;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use ZipArchive;

class AccurateJournalExporter
{
    public function export(iterable $transactions, BankAccount $bankAccount): string
    {
        if ($bankAccount->coa_code === null || $bankAccount->coa_code === '') {
            throw new RuntimeException('COA rekening bank belum diisi.');
        }

        $rows = [];
        $exportedIds = [];
        $contraCodes = [];
        foreach ($transactions as $transaction) {
            if (! $transaction instanceof MutasiTransaction || ! $transaction->contra_coa_code) {
                continue;
            }

            $amount = (float) $transaction->nominal_dot;
            $bankSide = $transaction->dc === 'CR' ? 'DEBIT' : 'CREDIT';
            $contraSide = $bankSide === 'DEBIT' ? 'CREDIT' : 'DEBIT';
            $dateSerial = $this->excelDate((string) $transaction->trx_date);

            $rows[] = [
                ['type' => 'HEADER', 'date' => $dateSerial, 'branch' => '', 'description' => $transaction->description],
                ['type' => 'ACCOUNT', 'code' => $bankAccount->coa_code, 'name' => $bankAccount->account_name, 'side' => $bankSide, 'amount' => $amount, 'memo' => $transaction->description],
                ['type' => 'ACCOUNT', 'code' => $transaction->contra_coa_code, 'name' => '', 'side' => $contraSide, 'amount' => $amount, 'memo' => $transaction->description],
            ];
            $exportedIds[] = $transaction->id;
            $contraCodes[] = $transaction->contra_coa_code;
        }

        if ($rows === []) {
            throw new RuntimeException('Tidak ada transaksi dengan contra COA yang dapat diekspor.');
        }

        $contraNames = ChartOfAccount::query()
            ->whereIn('code', array_unique($contraCodes))
            ->pluck('name', 'code');
        $bankBranch = $bankAccount->coaAccount?->default_branch ?? '';
        foreach ($rows as &$journalRows) {
            $journalRows[0]['branch'] = $bankBranch;
            $journalRows[2]['name'] = $contraNames[$journalRows[2]['code']] ?? '';
        }
        unset($journalRows);

        $templatePath = base_path('database/accurate-journal-voucher-import-file.xlsx');
        if (! is_file($templatePath)) {
            throw new RuntimeException('Template Jurnal Umum Accurate tidak ditemukan.');
        }

        $outputPath = tempnam(storage_path('app'), 'accurate-journal-');
        $template = new ZipArchive;
        $output = new ZipArchive;
        if ($outputPath === false || $template->open($templatePath) !== true || $output->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('File ekspor XLSX tidak dapat dibuat.');
        }

        $sheet = $template->getFromName('xl/worksheets/sheet1.xml');
        $sheet = $this->replaceSheetData($sheet, $rows);
        for ($index = 0; $index < $template->numFiles; $index++) {
            $name = $template->getNameIndex($index);
            $output->addFromString($name, $name === 'xl/worksheets/sheet1.xml' ? $sheet : $template->getFromIndex($index));
        }
        $output->close();
        $template->close();

        MutasiTransaction::whereIn('id', $exportedIds)->update(['exported_at' => now()]);

        return $outputPath;
    }

    /**
     * @param  list<list<array<string, mixed>>>  $rows
     */
    private function replaceSheetData(string|false $sheet, array $rows): string
    {
        if ($sheet === false) {
            throw new RuntimeException('Sheet Template Jurnal Umum tidak dapat dibaca.');
        }

        preg_match('/<sheetData>(.*?)<\/sheetData>/s', $sheet, $sheetDataMatch);
        preg_match_all('/<row\b.*?<\/row>/s', $sheetDataMatch[1] ?? '', $headerMatches);
        $xmlRows = implode('', array_slice($headerMatches[0] ?? [], 0, 2));
        $rowNumber = 3;
        foreach ($rows as $journalRows) {
            foreach ($journalRows as $row) {
                $xmlRows .= $this->xmlRow($rowNumber++, $row);
            }
        }

        $updated = preg_replace('/<dimension ref="[^"]+"\/>/', '<dimension ref="A1:F'.($rowNumber - 1).'"/>', $sheet);
        $updated = preg_replace('/<sheetData>.*?<\/sheetData>/s', '<sheetData>'.$xmlRows.'</sheetData>', (string) $updated);

        return (string) $updated;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function xmlRow(int $rowNumber, array $row): string
    {
        if ($row['type'] === 'HEADER') {
            return '<row r="'.$rowNumber.'">'.$this->inlineCell('A', $rowNumber, 'HEADER', 4)
                .$this->numberCell('C', $rowNumber, (float) $row['date'], 6)
                .$this->inlineCell('D', $rowNumber, (string) $row['branch'], 5)
                .$this->inlineCell('E', $rowNumber, (string) $row['description'], 5).'</row>';
        }

        return '<row r="'.$rowNumber.'">'.$this->inlineCell('A', $rowNumber, 'ACCOUNT', 2)
            .$this->inlineCell('B', $rowNumber, (string) $row['code'], 7)
            .$this->inlineCell('C', $rowNumber, (string) $row['name'], 5)
            .$this->inlineCell('D', $rowNumber, (string) $row['side'], 5)
            .$this->numberCell('E', $rowNumber, (float) $row['amount'], 7)
            .$this->inlineCell('F', $rowNumber, (string) $row['memo'], 23).'</row>';
    }

    private function inlineCell(string $column, int $row, string $value, int $style): string
    {
        return '<c r="'.$column.$row.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'
            .htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
    }

    private function numberCell(string $column, int $row, float $value, int $style): string
    {
        return '<c r="'.$column.$row.'" s="'.$style.'"><v>'.rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.').'</v></c>';
    }

    private function excelDate(string $date): float
    {
        $parsed = DateTimeImmutable::createFromFormat('d/m/Y', $date, new DateTimeZone('UTC'));
        if ($parsed === false) {
            return 0;
        }

        return (float) $parsed->diff(new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC')))->days;
    }
}
