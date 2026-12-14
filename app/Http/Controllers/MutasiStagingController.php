<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\MutasiBatch;
use App\Models\MutasiTransaction;
use App\Services\AccurateJournalExporter;
use App\Services\Parsers\BankParserFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MutasiStagingController extends Controller
{
    public function index(Request $request): View
    {
        $bankAccounts = BankAccount::query()->orderBy('bank_code')->orderBy('account_number')->get();
        $chartOfAccounts = ChartOfAccount::query()->where('is_active', true)->orderBy('code')->get();
        $batchesQuery = MutasiBatch::query()->latest();
        if ($request->filled('account_id')) {
            $batchesQuery->where('bank_account_id', $request->integer('account_id'));
        }
        $batches = $batchesQuery->get();
        $activeBatch = $request->filled('batch')
            ? $batches->firstWhere('id', (int) $request->query('batch'))
            : $batches->first();

        $transactions = $activeBatch
            ? $activeBatch->transactions()->orderBy('id')->paginate(50)->withQueryString()
            : collect();

        return view('mutasi.index', [
            'bankAccounts' => $bankAccounts,
            'chartOfAccounts' => $chartOfAccounts,
            'batches' => $batches,
            'activeBatch' => $activeBatch,
            'transactions' => $transactions,
        ]);
    }

    public function upload(Request $request, BankParserFactory $parserFactory): RedirectResponse
    {
        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'bank_code' => ['required', 'string', 'max:20'],
            'bank_account_id' => [
                'required',
                'integer',
                Rule::exists('bank_accounts', 'id')->where(fn ($query) => $query->where('bank_code', $request->string('bank_code')->upper()->toString())),
            ],
            'mutasi_file' => ['required', 'file', 'max:10240'],
        ]);

        $mutationYear = (int) $validated['tahun'];
        $bankAccount = BankAccount::findOrFail($validated['bank_account_id']);
        $file = $request->file('mutasi_file');
        $originalName = $file->getClientOriginalName();
        $storedPath = $file->storeAs('mutasi_uploads', time().'_'.preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName));

        $fullPath = storage_path('app/private/'.$storedPath);
        if (! file_exists($fullPath)) {
            $fullPath = storage_path('app/'.$storedPath);
        }

        $parser = $parserFactory->make($validated['bank_code']);
        $parsed = $parser->parse($fullPath, $mutationYear, $bankAccount->bank_code, $bankAccount->account_number);

        $batch = MutasiBatch::create([
            'original_name' => $originalName,
            'bank_code' => $bankAccount->bank_code,
            'bank_account_id' => $bankAccount->id,
            'account_number' => $parsed['meta']['account_number'],
            'account_name' => $parsed['meta']['account_name'],
            'period' => $parsed['meta']['period'],
            'mutation_year' => $mutationYear,
            'imported_count' => count($parsed['rows']),
            'skipped_duplicate_count' => $parsed['skipped'],
        ]);

        foreach ($parsed['rows'] as $row) {
            $batch->transactions()->create($row);
        }

        return redirect()
            ->route('mutasi.index', ['batch' => $batch->id])
            ->with('skipped_count', $parsed['skipped'])
            ->with('imported_count', count($parsed['rows']));
    }

    public function toggleInputted(Request $request, MutasiTransaction $transaction): JsonResponse
    {
        $checked = $request->boolean('is_inputted');
        $transaction->update([
            'is_inputted' => $checked,
            'inputted_at' => $checked ? now() : null,
        ]);

        return response()->json([
            'ok' => true,
            'is_inputted' => $transaction->is_inputted,
        ]);
    }

    public function updateContraCoa(Request $request, MutasiTransaction $transaction): JsonResponse
    {
        $validated = $request->validate([
            'contra_coa_code' => ['nullable', 'string', 'exists:chart_of_accounts,code'],
        ]);
        $transaction->update(['contra_coa_code' => $validated['contra_coa_code'] ?? null]);

        return response()->json([
            'ok' => true,
            'contra_coa_code' => $transaction->contra_coa_code,
        ]);
    }

    public function export(MutasiBatch $batch, AccurateJournalExporter $exporter): BinaryFileResponse
    {
        $transactions = $batch->transactions()->whereNotNull('contra_coa_code')->orderBy('id')->get();
        $path = $exporter->export($transactions, $batch->bankAccount()->firstOrFail());

        return response()->download($path, 'jurnal-umum-accurate-'.$batch->id.'.xlsx')->deleteFileAfterSend(true);
    }
}
