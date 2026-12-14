<?php

namespace App\Console\Commands;

use App\Models\ChartOfAccount;
use App\Services\Spreadsheet\XlsxReader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('coa:import
        {file=database/akun-perkiraan.xlsx : Path file akun-perkiraan.xlsx}
        {--sheet=Daftar Akun : Nama sheet}
        {--start-row=2 : Baris awal header}')]
#[Description('Import chart of accounts dari file XLSX Accurate.')]
class ImportChartOfAccounts extends Command
{
    public function handle(XlsxReader $reader): int
    {
        $filePath = (string) $this->argument('file');
        if (! is_file($filePath)) {
            $this->error("File tidak ditemukan: {$filePath}");

            return self::FAILURE;
        }

        try {
            $rows = $reader->rows($filePath, (string) $this->option('sheet'), (int) $this->option('start-row'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $headers = array_map(fn ($header): string => $this->normalize((string) $header), array_shift($rows) ?? []);
        $imported = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $data = $this->mapRow($headers, $row);
            if (($data['code'] ?? '') === '' || ($data['name'] ?? '') === '') {
                $skipped++;

                continue;
            }

            ChartOfAccount::updateOrCreate(['code' => $data['code']], $data);
            $imported++;
        }

        $this->info("COA diimpor: {$imported}; dilewati: {$skipped}.");

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string|null>  $row
     * @return array<string, mixed>
     */
    private function mapRow(array $headers, array $row): array
    {
        $aliases = [
            'code' => ['code', 'kode', 'account code', 'kode akun', 'kode perkiraan'],
            'name' => ['name', 'nama', 'account name', 'nama akun', 'nama perkiraan'],
            'account_type' => ['account type', 'account_type', 'tipe akun', 'jenis akun', 'tipe'],
            'parent_code' => ['parent code', 'parent_code', 'kode induk', 'parent', 'sub akun dari'],
            'currency' => ['currency', 'mata uang'],
            'default_branch' => ['default branch', 'default_branch', 'cabang default', 'nama cabang', 'cabang'],
            'is_active' => ['active', 'is active', 'is_active', 'aktif', 'status'],
        ];
        $data = [];

        foreach ($aliases as $field => $acceptedHeaders) {
            foreach ($acceptedHeaders as $acceptedHeader) {
                $index = array_search($this->normalize($acceptedHeader), $headers, true);
                if ($index === false) {
                    continue;
                }

                $value = trim((string) ($row[$index] ?? ''));
                $data[$field] = $field === 'is_active'
                    ? ! in_array(strtolower($value), ['0', 'no', 'false', 'tidak', 'nonaktif', 'inactive'], true)
                    : ($value !== '' ? $value : null);
                break;
            }
        }

        return $data;
    }

    private function normalize(string $value): string
    {
        return strtolower(trim((string) preg_replace('/\s+/', ' ', str_replace('_', ' ', $value))));
    }
}
