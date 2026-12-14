<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Staging Mutasi Rekening (Laravel)</title>
  <style>
    body { font-family: Arial, sans-serif; margin: 20px; background: #f8fafc; color: #0f172a; }
    .card { background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 14px 16px; margin-bottom: 14px; }
    .row-flex { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; }
    table { width: 100%; border-collapse: collapse; background: #fff; }
    th, td { border: 1px solid #cbd5e1; padding: 7px 9px; font-size: 13px; vertical-align: top; }
    th { background: #3768d9; color: #fff; text-align: left; }
    tbody tr:nth-child(even) { background: #f8fafc; }
    tbody tr:hover { background: #51a8fff5; color:#fff;}
    tr.done,
    tbody tr.done:nth-child(even),
    tbody tr.done:hover { background: #dcfce7; opacity: 0.78; }
    .copy-btn { cursor: pointer; padding: 2px 7px; font-size: 11px; border: 1px solid #94a3b8; border-radius: 4px; background: #f1f5f9; }
    .copy-btn:hover { background: #e2e8f0; }
    .badge-db { background: #fee2e2; color: #991b1b; padding: 2px 6px; border-radius: 4px; font-weight: bold; }
    .badge-cr { background: #dbeafe; color: #1e40af; padding: 2px 6px; border-radius: 4px; font-weight: bold; }
    .modal-backdrop { position: fixed; inset: 0; background: rgba(15,23,42,0.5); display: flex; align-items: center; justify-content: center; z-index: 99; }
    .modal-card { background: #fff; padding: 20px 24px; border-radius: 10px; max-width: 380px; width: 90%; box-shadow: 0 10px 25px rgba(0,0,0,0.2); }
  </style>
</head>
<body>

  <div class="card">
    <div class="row-flex">
      <div>
        <h2 style="margin:0 0 4px;">Staging Mutasi Rekening</h2>
        <small style="color:#475569;">Unggah file mutasi (CSV / delimiter |), salin angka/keterangan, dan tandai baris yang sudah diinput.</small>
      </div>

      @if($bankAccounts->isNotEmpty())
        <form method="get" action="{{ route('mutasi.index') }}">
          <label for="account_id"><strong>Rekening:</strong></label>
          <select id="account_id" name="account_id" onchange="this.form.submit()">
            <option value="">Semua rekening</option>
            @foreach($bankAccounts as $account)
              <option value="{{ $account->id }}" {{ (int)request('account_id') === $account->id ? 'selected' : '' }}>
                {{ $account->bank_code }} - {{ $account->account_number }} ({{ $account->account_name }})
              </option>
            @endforeach
          </select>
        </form>
      @endif

      @if($batches->isNotEmpty())
        <form method="get" action="{{ route('mutasi.index') }}">
          @if(request('account_id'))
            <input type="hidden" name="account_id" value="{{ request('account_id') }}">
          @endif
          <label for="batch"><strong>Batch:</strong></label>
          <select id="batch" name="batch" onchange="this.form.submit()">
            @foreach($batches as $b)
              <option value="{{ $b->id }}" {{ $activeBatch && $activeBatch->id === $b->id ? 'selected' : '' }}>
                #{{ $b->id }} — {{ $b->original_name }} ({{ $b->imported_count }} baris)
              </option>
            @endforeach
          </select>
        </form>
      @endif
    </div>

   @php
      $currentYear = (int) date('Y');
      $yearOptions = range($currentYear - 3, $currentYear + 1);
      $selectedYear = (int) old('tahun', $activeBatch->mutation_year ?? $currentYear);
      $selectedBankCode = old('bank_code', $activeBatch->bank_code ?? '');
      $selectedAccountId = old('bank_account_id', $activeBatch->bank_account_id ?? '');
    @endphp

    <form method="post" action="{{ route('mutasi.upload') }}" enctype="multipart/form-data" style="margin-top:12px;">
      @csrf
      <label for="tahun"><strong>Tahun Mutasi (Wajib):</strong></label>
      <select id="tahun" name="tahun" required>
        <option value="">-- Pilih Tahun --</option>
        @foreach($yearOptions as $th)
          <option value="{{ $th }}" {{ $selectedYear === $th ? 'selected' : '' }}>{{ $th }}</option>
        @endforeach
      </select>

      <label for="bank_code"><strong>Bank (Wajib):</strong></label>
      <select id="bank_code" name="bank_code" required>
        <option value="">-- Pilih Bank --</option>
        @foreach($bankAccounts->pluck('bank_code')->unique() as $bankCode)
          <option value="{{ $bankCode }}" {{ $selectedBankCode === $bankCode ? 'selected' : '' }}>{{ $bankCode }}</option>
        @endforeach
      </select>

      <label for="bank_account_id"><strong>Rekening (Wajib):</strong></label>
      <select id="bank_account_id" name="bank_account_id" required>
        <option value="">-- Pilih Rekening --</option>
        @foreach($bankAccounts as $account)
          <option value="{{ $account->id }}" data-bank-code="{{ $account->bank_code }}" {{ (string)$selectedAccountId === (string)$account->id ? 'selected' : '' }}>
            {{ $account->account_number }} - {{ $account->account_name }}
          </option>
        @endforeach
      </select>

      <input type="file" name="mutasi_file" accept=".csv,.txt,text/csv,text/plain" required>
      <button type="submit">Proses ke Staging</button>
    </form>

    @if($errors->any())
      <p style="color:#b91c1c; margin-top:8px;">{{ $errors->first() }}</p>
    @endif
  </div>

  @if($activeBatch)
    <div class="card">
      <strong>File:</strong> {{ $activeBatch->original_name }} |
      <strong>Rekening:</strong> {{ $activeBatch->account_number ?? '-' }} ({{ $activeBatch->account_name ?? '-' }}) |
      <strong>Periode:</strong> {{ $activeBatch->period ?? '-' }} |
      <strong>Masuk:</strong> {{ $activeBatch->imported_count }} baris |
      <strong>Dobel Dibuang:</strong> {{ $activeBatch->skipped_duplicate_count }} baris
      <a href="{{ route('mutasi.export', $activeBatch) }}" style="margin-left:12px;">Ekspor Jurnal Accurate</a>
    </div>
  @endif

  @if($transactions->isNotEmpty())
    <table>
      <thead>
        <tr>
          <th style="width:45px;">Input</th>
          <th style="width:95px;">Tanggal</th>
          <th>Keterangan</th>
          <th style="width:225px;">Nominal</th>
          <th style="width:55px;">DB/CR</th>
          <th style="width:130px;">Saldo</th>
          <th style="width:180px;">Contra COA</th>
        </tr>
      </thead>
      <tbody>
        @foreach($transactions as $tx)
          <tr id="row-{{ $tx->id }}" class="{{ $tx->is_inputted ? 'done' : '' }}">
            <td style="text-align:center;">
              <input
                type="checkbox"
                {{ $tx->is_inputted ? 'checked' : '' }}
                onchange="toggleInputted({{ $tx->id }}, this.checked)"
              >
            </td>
            <td>{{ $tx->trx_date }}</td>
            
            
            <td>
              {{ $tx->description }}
              <button type="button" class="copy-btn" onclick="copyText(@js($tx->description), this)">Salin</button>
            </td>
            <td>
              <strong>{{ $tx->nominal_display }}</strong>
              <button type="button" class="copy-btn" onclick="copyText('{{ $tx->nominal_dot }}', this)">Salin .</button>
              <button type="button" class="copy-btn" onclick="copyText('{{ $tx->nominal_comma }}', this)">Salin ,</button>
            </td>
            <td>
              <span class="{{ $tx->dc === 'DB' ? 'badge-db' : 'badge-cr' }}">{{ $tx->dc }}</span>
            </td>
            <td>{{ $tx->balance }}</td>
            <td>
              <select onchange="updateContraCoa({{ $tx->id }}, this.value)">
                <option value="">-- Pilih COA --</option>
                @foreach($chartOfAccounts as $coa)
                  <option value="{{ $coa->code }}" {{ $tx->contra_coa_code === $coa->code ? 'selected' : '' }}>
                    {{ $coa->code }} - {{ $coa->name }}
                  </option>
                @endforeach
              </select>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
    {{ $transactions->links() }}
  @endif

  @if((int)session('skipped_count', 0) > 0)
    <div id="dupModal" class="modal-backdrop">
      <div class="modal-card">
        <h4 style="margin-top:0;">Informasi Staging</h4>
        <p>{{ (int)session('skipped_count') }} baris data dobel dibuang</p>
        <button type="button" onclick="document.getElementById('dupModal').remove()">Tutup</button>
      </div>
    </div>
  @endif

  <script>
    function copyText(val, btn) {
      navigator.clipboard.writeText(val).then(() => {
        const prev = btn.textContent;
        btn.textContent = 'OK';
        setTimeout(() => { btn.textContent = prev; }, 900);
      });
    }

    function toggleInputted(id, checked) {
      const row = document.getElementById('row-' + id);
      if (row) {
        row.classList.toggle('done', checked);
      }
      fetch(`/mutasi/transactions/${id}/toggle`, {
        method: 'PATCH',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
          'Accept': 'application/json',
        },
        body: JSON.stringify({ is_inputted: checked })
      });
    }

    function updateContraCoa(id, code) {
      fetch('/mutasi/transactions/' + id + '/contra-coa', {
        method: 'PATCH',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
          'Accept': 'application/json',
        },
        body: JSON.stringify({ contra_coa_code: code || null })
      });
    }

    function filterBankAccounts(resetSelection = false) {
      const bankSelect = document.getElementById('bank_code');
      const accountSelect = document.getElementById('bank_account_id');
      if (resetSelection) {
        accountSelect.value = '';
      }
      Array.from(accountSelect.options).forEach((option) => {
        option.hidden = option.value !== '' && option.dataset.bankCode !== bankSelect.value;
      });
    }

    document.getElementById('bank_code')?.addEventListener('change', () => filterBankAccounts(true));
    if (document.getElementById('bank_code')) {
      filterBankAccounts();
    }
  </script>
</body>
</html>
