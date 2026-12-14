# Staging Mutasi Rekening (`staging-mutasi-rekening`)

> **Status Dokumen:** Draf awal (akan terus dilengkapi seiring perkembangan fitur dan rekonsiliasi).  
> **Catatan Keamanan Repositori:** Repositori ini disiapkan untuk dapat diakses secara publik (`public`), sehingga **dilarang keras** mengunggah file `.env`, file database lokal (`database/*.sqlite*`), kredensial akses, maupun file mutasi/e-Statement asli milik perusahaan.

---

## 1. Tujuan Aplikasi

Aplikasi **Staging Mutasi Rekening** dibangun di atas **Laravel** (dengan dukungan **SQLite** untuk deployment lokal cepat maupun **MySQL**) sebagai meja kerja perantara (*staging area*) antara mutasi rekening bank dan pencatatan jurnal akuntansi (seperti **Accurate Online**).

Tujuan utama aplikasi ini adalah:
1. **Mempercepat & Meminimalkan Salah Salin (*Human Error*):** Menyajikan data mutasi bank dalam tabel kerja yang rapi, lengkap dengan tombol salin cepat untuk nominal (titik/koma desimal) dan keterangan/referensi transaksi, serta penanda baris yang sudah diinput (`is_inputted`).
2. **Mendukung Multi-Bank & Multi-Rekening:** Memisahkan *parser* sesuai format file tiap bank (misalnya format *pipe* `|` BCA dan bank lain seperti Mandiri, BRI, atau BNI) serta mengelola banyak rekening dan *batch* unggahan.
3. **Mencegah Duplikasi Data Saat Unggah Berulang:** Menyaring baris yang sudah masuk secara aman menggunakan kunci deduplikasi yang mempertimbangkan konteks bank, rekening, nominal, arah mutasi (`DB`/`CR`), saldo berjalan, dan kemunculan baris, disertai notifikasi jumlah baris duplikat yang dibuang.
4. **Menjaga Konsistensi Periode & Tahun Mutasi:** Mewajibkan pemilihan **Tahun Mutasi** saat pemrosesan agar tanggal transaksi (`DD/MM`) terpetakan secara deterministik meskipun operator berganti atau file diunduh lintas rentang tanggal.
5. **Menyiapkan Jalur Rekonsiliasi & Ekspor Jurnal:** Menjadi fondasi untuk validasi saldo harian/bulanan (RK / PDF e-Statement) serta pemetaan Chart of Accounts (COA) ke format impor Jurnal Umum (`.xlsx`) **Accurate Online**.

---

## 2. Cara Instalasi & Menjalankan di Lokal / LAN

### Prasyarat
- **PHP** (sesuai versi Laravel yang terpasang) & **Composer**
- **SQLite** (bawaan PHP/PDO SQLite untuk mode lokal cepat) atau **MySQL** (bila memakai database relasional terpisah)
- **Git** (dan opsional **GitHub CLI `gh`** untuk pengelolaan repositori)

### Langkah Instalasi
1. **Clone repositori**
   ```bash
   git clone https://github.com/iyhoed/staging-mutasi-rekening.git
   cd staging-mutasi-rekening
   ```
2. **Instal dependensi PHP**
   ```bash
   composer install
   ```
3. **Siapkan konfigurasi lingkungan (`.env`)**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   - Jika memakai **SQLite**, pastikan `DB_CONNECTION=sqlite` dan buat file `database/database.sqlite` bila belum ada (file ini sudah diabaikan oleh `.gitignore`).
   - Jika memakai **MySQL**, sesuaikan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` pada `.env`.
4. **Jalankan migrasi database**
   ```bash
   php artisan migrate
   ```
5. **Jalankan server aplikasi**
   - **Akses lokal saja:**
     ```bash
     php artisan serve
     ```
   - **Akses dari PC lain di jaringan LAN:**
     ```bash
     php artisan serve --host=0.0.0.0 --port=8000
     ```
     Pastikan port yang digunakan diizinkan pada *firewall* PC host dan buka `http://<IP-LAN-PC-HOST>:8000` dari browser perangkat lain dalam jaringan yang sama.

---

## 3. Skema Database & Arsitektur (Hingga Tahap Terakhir)

### 3.1 Tabel & Relasi Utama
- **`bank_accounts`**
  - Menyimpan daftar rekening yang dikelola (`bank_code`, `account_number`, `account_name`, serta rencana kolom `coa_code` untuk pemetaan akun bank di Accurate).
  - Unik pada kombinasi `(bank_code, account_number)`.
- **`mutasi_batches`**
  - Menyimpan metadata setiap file mutasi yang diunggah (`original_name`, `bank_code`, `bank_account_id`, `mutation_year`, `account_number`, `account_name`, `period`, `imported_count`, `skipped_duplicate_count`, timestamps).
- **`mutasi_transactions`**
  - Menyimpan baris transaksi hasil *parsing* per *batch* (`mutasi_batch_id`, `trx_date`, `description`, `nominal_display`, `nominal_dot`, `nominal_comma`, `dc`, `balance`, `dedup_key`, `is_inputted`, serta rencana kolom `contra_coa_code` dan `exported_at`).
- **Rencana Tabel Tahap Berikutnya (Impor COA & Rekonsiliasi)**
  - **`chart_of_accounts`**: master akun perkiraan dari Accurate Online (`code` unik, `name`, `account_type`, `parent_code`, `currency`, `default_branch`, `is_active`).
  - **Rekonsiliasi Harian & Bulanan (RK)**: pencocokan saldo awal, mutasi `DB`/`CR`, dan saldo akhir terhadap mutasi harian maupun e-Statement akhir bulan.

### 3.2 Pola Parser & Alur Aplikasi
- **`BankParserInterface`**, **`BcaCsvPipeParser`**, dan **`BankParserFactory`**: memisahkan logika *parsing* per bank agar penambahan format bank baru tidak mengganggu *parser* bank yang sudah berjalan.
- **`MutasiStagingController` & `resources/views/mutasi/index.blade.php`**:
  - Filter/pilih rekening dan pilih *batch* mutasi.
  - Pilihan bank (wajib), daftar rekening, tahun mutasi (wajib), dan unggah file mutasi.
  - Tabel kerja dengan *checkbox* status input (`is_inputted`), tombol salin cepat, *pagination* (`paginate(50)->withQueryString()`), dan modal notifikasi baris duplikat yang dibuang.

---

## 4. Ketentuan & Lisensi Framework Laravel (*Terms & Conditions*)

Aplikasi ini dibangun menggunakan kerangka kerja **Laravel**. Berikut hal-hal pokok terkait ketentuan penggunaan dan lisensi Laravel yang perlu diperhatikan:

1. **Lisensi Open-Source MIT:**  
   Framework Laravel dirilis di bawah **MIT License**. Lisensi ini mengizinkan penggunaan, penyalinan, modifikasi, penggabungan, publikasi, distribusi, dan/atau penggunaan komersial maupun internal, selama pemberitahuan hak cipta (*copyright notice*) dan pemberitahuan izin (*permission notice*) dari Laravel tetap disertakan pada salinan atau bagian substansial perangkat lunak.
2. **Tanpa Jaminan (*As-Is / No Warranty*):**  
   Sesuai ketentuan MIT License, perangkat lunak disediakan *"sebagaimana adanya" (as is)* tanpa jaminan apa pun, baik tersurat maupun tersirat—termasuk jaminan kelayakan diperdagangkan, kesesuaian untuk tujuan tertentu, maupun bebas dari *bug*/kesalahan. Penulis maupun pemegang hak cipta tidak bertanggung jawab atas klaim, kerugian, atau kerusakan akibat penggunaan aplikasi.
3. **Merek Dagang & Atribusi:**  
   Nama dan logo **Laravel** merupakan merek dagang milik pemiliknya masing-masing. Penggunaan nama Laravel untuk menjelaskan bahwa aplikasi ini dibangun menggunakan framework Laravel tetap wajar dilakukan, selama tidak memberi kesan bahwa aplikasi ini merupakan produk resmi atau didukung secara langsung oleh Laravel tanpa izin.
4. **Ketergantungan Paket Pihak Ketiga:**  
   Paket tambahan yang dipasang melalui Composer (seperti pustaka manipulasi Excel/PDF atau dependensi lainnya) memiliki lisensi masing-masing di dalam `vendor/` dan tunduk pada ketentuan lisensi paket tersebut.
5. **Tanggung Jawab Data Keuangan:**  
   Lisensi framework tidak mencakup validasi akuntansi, kepatuhan pajak/audit, atau keamanan data keuangan pengguna. Verifikasi saldo, jurnal, dan keamanan penyimpanan data mutasi sepenuhnya menjadi tanggung jawab pengelola aplikasi dan organisasi pengguna.

---

## 5. Rencana Pengembangan Selanjutnya (Checklist)
- [ ] Impor daftar akun perkiraan (`akun-perkiraan.xlsx`) ke tabel `chart_of_accounts`.
- [ ] Pemetaan COA rekening bank (`coa_code`) dan akun lawan (`contra_coa_code`) per transaksi.
- [ ] Generator file `.xlsx` sesuai format `Template Jurnal Umum` Accurate Online (`HEADER` + baris `ACCOUNT` `DEBIT`/`CREDIT` seimbang).
- [ ] Modul cek rekonsiliasi saldo harian dan bulanan (RK / e-Statement).
- [ ] Penambahan *parser* CSV/mutasi untuk bank selain BCA.