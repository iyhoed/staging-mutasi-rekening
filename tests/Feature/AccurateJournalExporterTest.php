<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\MutasiBatch;
use App\Models\MutasiTransaction;
use App\Services\AccurateJournalExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class AccurateJournalExporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_exports_each_selected_transaction_as_balanced_journal_rows(): void
    {
        ChartOfAccount::create([
            'code' => '110101',
            'name' => 'Bank',
            'default_branch' => 'Kantor Pusat',
        ]);
        ChartOfAccount::create([
            'code' => '410101',
            'name' => 'Pendapatan',
        ]);
        $bankAccount = BankAccount::create([
            'bank_code' => 'BCA',
            'account_number' => '123',
            'account_name' => 'Rekening BCA',
            'coa_code' => '110101',
        ]);
        $batch = MutasiBatch::create([
            'original_name' => 'mutasi.csv',
            'bank_code' => 'BCA',
            'bank_account_id' => $bankAccount->id,
            'mutation_year' => 2026,
        ]);
        $transaction = MutasiTransaction::create([
            'mutasi_batch_id' => $batch->id,
            'dedup_key' => 'test-export',
            'trx_date' => '01/01/2026',
            'dc' => 'CR',
            'nominal_display' => '100.00',
            'nominal_dot' => '100.00',
            'nominal_comma' => '100,00',
            'description' => 'Setoran',
            'contra_coa_code' => '410101',
        ]);

        $path = app(AccurateJournalExporter::class)->export(collect([$transaction]), $bankAccount);
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($path));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        $this->assertStringContainsString('HEADER', $sheet);
        $this->assertStringContainsString('ACCOUNT', $sheet);
        $this->assertSame(5, substr_count($sheet, '<row r="'));
        $this->assertStringContainsString('DEBIT', $sheet);
        $this->assertStringContainsString('CREDIT', $sheet);
        $this->assertSame(2, substr_count($sheet, '<v>100</v>'));
        $this->assertNotNull($transaction->fresh()->exported_at);
    }
}
