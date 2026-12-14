<?php

namespace App\Http\Controllers;

use App\Models\MutasiBatch;
use App\Models\MutasiTransaction;
use App\Services\MutasiParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MutasiStagingController extends Controller
{
    public function index(Request $request): View
    {
        $batches = MutasiBatch::latest()->get();
        $activeBatch = $request->filled('batch')
            ? $batches->firstWhere('id', (int)$request->query('batch'))
            : $batches->first();

        $transactions = $activeBatch
            ? $activeBatch->transactions()->orderBy('id')->get()
            : collect();

        return view('mutasi.index', [
            'batches' => $batches,
            'activeBatch' => $activeBatch,
            'transactions' => $transactions,
        ]);
    }

   public function upload(Request $request, MutasiParserService $parser): RedirectResponse
    {
        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'mutasi_file' => ['required', 'file', 'max:10240'],
        ]);

        $mutationYear = (int) $validated['tahun'];
        $file = $request->file('mutasi_file');
        $originalName = $file->getClientOriginalName();
        $storedPath = $file->storeAs('mutasi_uploads', time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName));

        $fullPath = storage_path('app/private/' . $storedPath);
        if (!file_exists($fullPath)) {
            $fullPath = storage_path('app/' . $storedPath);
        }

        $parsed = $parser->parse($fullPath, $mutationYear);

        $batch = MutasiBatch::create([
            'original_name' => $originalName,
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
}