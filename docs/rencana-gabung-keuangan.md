# Rencana Penggabungan Aplikasi Keuangan (gkt) ke gktsinai

Status: **sudah pindah (7 Des 2026)**. Data gkt diimpor & dibandingkan (semua tabel & saldo sama), ikon Keuangan → /keuangan (SIJ_KEUANGAN_URL), gkt.cattleyaapp.com dialihkan 302 ke /keuangan (.htaccess public_html/gkt; batalkan dengan .htaccess.bak-20261207050339). Backup sebelum pindah: folder backup/ lokal. Sisa: aktivasi hPanel (Tahap 0), Tahap 5.

## 1. Tujuan

- **Satu aplikasi, satu sumber kode, satu database, satu login, satu deploy** di gktsinai.cattleyaapp.com.
- Pengguna dengan peran **Bendahara** bisa memakai **seluruh fitur dan data Keuangan** yang sekarang ada di gkt: kas, transaksi, kategori, anggaran, biaya rutin, pengajuan/LPJ Kas Sekretariat, laporan persembahan, laporan keuangan, rekonsiliasi bank, kunci periode, dan data persepuluhan.
- Repo `gkt` akhirnya diarsipkan dan tidak dikembangkan lagi.
- **Syarat mutlak:** logika saldo, transaksi, dan laporan tidak boleh berubah. Angka di aplikasi baru harus sama persis dengan angka di gkt.

## 2. Kondisi saat ini (hasil analisa)

| | gktsinai (Sistem Jemaat) | gkt (Keuangan) |
|---|---|---|
| Stack | Laravel 13, Filament 5, Blade, + API Sanctum (Android) | Laravel 13 API + SPA React 19 (Vite, shadcn, React Query) |
| Login | Session (Filament `/admin`), token Sanctum untuk Android | Token Sanctum Bearer di `localStorage` |
| Peran | Spatie Permission: `super_admin`, `sekretariat`, `pendeta`, `majelis`, `koordinator_*`, `tim_*`, `penyambut`, `petugas_absensi` (**belum ada `bendahara`**). Akses menu ada di `role_menu_access` / `HakAkses` | Enum `UserRole`: `admin`, `bendahara`, `sekretariat`, `viewer` + matriks `role_permissions` per modul + `role_cash_accounts` (kas mana yang boleh dilihat per peran) |
| Ukuran | 22 model, 17 migrasi | 25 model, 19 service, 26 migrasi, 102 route API, 27 file tes, 149 file PHP, 103 file TS/TSX |
| Paket tambahan | dompdf, maatwebsite/excel, spatie/permission | phpoffice/phpspreadsheet (sudah ikut lewat maatwebsite/excel) |
| Tes | MySQL `gktsinai_test` | SQLite in-memory |
| Deploy | Manual: push lalu SSH `git pull && migrate` | GitHub Actions (build FE + composer) ke branch deploy, lalu cron `post-deploy.sh` menjalankan migrate |
| File unggahan | — | Lampiran nota di `storage/app/attachments/YYYY/MM` |

### Benturan yang harus diselesaikan

1. **Tabel framework** sama namanya: `users`, `sessions`, `cache`, `jobs`, `personal_access_tokens`, `password_reset_tokens`. Tabel bisnis gkt **tidak ada yang bentrok** (`categories`, `cash_accounts`, `transactions`, dst. belum ada di gktsinai). Tabel framework tidak disalin; user gkt **dipetakan** ke user gktsinai.
2. **Nama kelas** yang bentrok atau membingungkan: `User`, `ActivityLog` (gktsinai punya `AuditLog`), `AppSetting`, `Attachment`, `DatabaseBackupService`, `SystemUpdateService`. Solusi: semua kode gkt masuk namespace sendiri `App\Keuangan\...`.
3. **Middleware `role:`**: gkt punya middleware `role:` sendiri, padahal gktsinai memakai `role` milik Spatie. Di gktsinai, middleware gkt diganti nama menjadi `keuangan.role:`. Ada 17 tempat yang memakai `hasRole`/`UserRole::`.
4. **Login SPA**: token Bearer di `localStorage` diganti cookie session Sanctum (domain sama). Pengguna cukup sekali login di gktsinai.
5. **`users.id` berbeda** di kedua DB. Semua kolom `created_by`/`user_id` di tabel gkt harus dipetakan ulang lewat `username`.
6. **Data persepuluhan** (`tithe_members`: kode + alias) mirip dengan `members` gktsinai. Untuk sekarang dibiarkan terpisah, lalu ditautkan setelah penggabungan selesai (Tahap 6).

## 3. Pilihan arsitektur

| Opsi | Penjelasan | Penilaian |
|---|---|---|
| **A. Modul `/keuangan` (direkomendasikan)** | Backend gkt disalin ke `app/Keuangan` + `routes/keuangan.php` (prefix `/api/keuangan`). SPA React dibangun ke `public/keuangan` dan dibuka di `/keuangan`. Tampilan Keuangan tetap sama persis. | Risiko paling kecil, karena logika keuangan tidak ditulis ulang. Bendahara tidak perlu belajar ulang. |
| B. Tulis ulang Keuangan di Filament | Semua layar dibuat ulang sebagai resource Filament. | Pekerjaannya sangat besar dan rawan selisih angka. **Ditolak.** |
| C. Dua aplikasi + login bersama (SSO) | Kode dan DB tetap terpisah. | Tidak memenuhi syarat "1 source". **Ditolak.** |

## 4. Desain hak akses: satu peran (disepakati 6 Desember 2026)

Tidak ada lagi peran terpisah untuk Keuangan. **Satu user punya satu peran Spatie di gktsinai**, dan peran Keuangan (dipakai `role_permissions` dan `role_cash_accounts` milik gkt) **diturunkan otomatis** dari peran itu:

| Peran gktsinai | Peran Keuangan | Isi akses Keuangan (sesuai matriks gkt sekarang) |
|---|---|---|
| `super_admin` | `admin` | Semua |
| **`bendahara`** (baru) | `bendahara` | Kelola kas, transaksi, kategori, anggaran, biaya rutin, persembahan, persepuluhan, pengajuan; lihat laporan |
| `sekretariat` | `sekretariat` | Hanya **Kas Sekretariat**: pengajuan/LPJ, lihat persembahan & laporan sekretariat (seperti sekarang) |
| `majelis`, `pendeta` | — | **Belum ada akses** untuk sementara; diatur ulang setelah penggabungan selesai. Peran `viewer` gkt tetap ada di kode, tapi belum dipakai peran mana pun |
| peran lain | — | Tidak ada akses Keuangan |

- Kalau user punya lebih dari satu peran, yang dipakai adalah peran Keuangan tertinggi (admin > bendahara > sekretariat).
- Implementasinya `User::financeRole()`: dihitung dari peran Spatie, tanpa kolom baru. Matriks hak akses per modul tetap bisa diatur admin di menu Keuangan seperti sekarang.
- **Bendahara bisa melihat data jemaat** di `/admin`, dengan akses lihat setara sekretariat (detail final mengikuti `HakAkses`).
- **Ikon pintasan "Keuangan"** ada di banner dashboard `/admin` dan di sidebar. Ikon ini tampil untuk siapa pun yang punya peran Keuangan, dan paling menonjol untuk bendahara.
- `/keuangan` adalah **dashboard sendiri** (tampilan SPA gkt), dengan tombol kembali ke Sistem Jemaat.
- Keuangan **hanya di web** untuk saat ini. Versi Android dikembangkan setelah penggabungan selesai.

## 5. Tahapan

Selama Tahap 1–3, gkt.cattleyaapp.com tetap menjadi tempat input. Begitu Tahap 3 lolos uji, **pindah dilakukan segera** (Tahap 4), tanpa masa uji paralel yang panjang. Ini aman karena seluruh data disalin dan dicocokkan otomatis angka per angka sebelum gkt dikunci.

### Tahap 0: Deploy otomatis (dikerjakan duluan, karena memudahkan semua tahap)
- GitHub Actions di gktsinai, mengikuti pola gkt: setiap push ke `main` menjalankan **tes**, lalu **build** SPA Keuangan + `composer install --no-dev`, lalu push hasilnya ke branch `deploy`.
- Langkah terakhir workflow: SSH ke Hostinger (kunci disimpan sebagai GitHub Secret), lalu `git pull` branch `deploy` → `php artisan migrate --force` → `optimize:clear`. Push ke `main` = otomatis online, dan kalau tes gagal, deploy dibatalkan.
- `public/build` dan hasil build SPA tidak perlu di-commit lagi ke `main`.
- Butuh dari user: menambah 1 secret (kunci SSH) di GitHub. Panduannya langkah demi langkah.

### Tahap 1: Satu peran & pintasan (kecil, hanya di gktsinai)
- Tambah peran Spatie `bendahara` (di `Opsi::PERAN` + migrasi data supaya perannya terbentuk di produksi) dan hak lihat jemaat di `HakAkses`.
- `User::financeRole()` sesuai tabel di atas.
- Ikon pintasan Keuangan di dashboard dan sidebar (sementara mengarah ke gkt.cattleyaapp.com; setelah Tahap 3 diarahkan ke `/keuangan`).
- Perintah `keuangan:cocokkan-user`: mencocokkan user gkt dengan user gktsinai lewat username dan menampilkan peran hasil pemetaannya. User yang belum ada dibuat dengan peran yang sesuai.

### Tahap 2: Salin backend Keuangan
- Salin model, enum, service, controller, request, resource, dan migrasi gkt ke `app/Keuangan/...` dan `database/migrations/` (nama tabel bisnis tetap).
- `routes/keuangan.php` → `/api/keuangan/*` dengan session Sanctum + middleware `keuangan.role:`. Semua pengecekan `$user->role` gkt diganti `financeRole()`.
- Port 27 file tes gkt dan jalankan di MySQL tes. **Semua tes harus lolos tanpa mengubah ekspektasi angka.**

### Tahap 3: Pindah frontend SPA
- `frontend/` gkt → `gktsinai/keuangan-ui/`, dengan Vite `base: '/keuangan/'` dan output `public/keuangan` (di-build oleh CI).
- `src/lib/api.ts`: token Bearer diganti cookie session + CSRF. Login/logout memakai `/admin/login` milik gktsinai.
- Menu Pengguna & Hak Akses di SPA: daftar pengguna dihapus (dikelola di `/admin`). Matriks hak akses per peran tetap ada.
- Fitur backup DB / pembaruan sistem gkt dimatikan, karena sudah diganti menu Pemeliharaan gktsinai.

### Hasil Tahap 2–3 (7 Des 2026, lokal)
- Backend: `app/Keuangan` (namespace `App\Keuangan`), route `routes/keuangan.php` (web + prefix `api/keuangan`, middleware `keuangan`, `keuangan.role`, `keuangan.permission`). `User::keuanganRole()`, `peranKeuangan()`, `keuanganBoleh()` menggantikan `role` / `hasRole` / `hasPermission` gkt. Peran viewer: `config/keuangan.php` `peran_viewer` (kosong).
- Tidak ikut: login/logout API, Pengguna, Update Database, Backup (diganti /admin & deploy otomatis). Perintah `gkt:import-mutasi` dan `gkt:import-pocket` ikut.
- Tes: 132 tes gkt di `tests/Feature/Keuangan` + `tests/Unit/Keuangan` lolos tanpa mengubah angka; `ModulKeuanganTest` untuk akses per peran.
- SPA: `keuangan-ui/` → build ke `public/keuangan-app` (bukan `public/keuangan`, supaya Apache tidak menyajikan halaman tanpa cek login). Halaman `/keuangan/*` disajikan Laravel (`auth` + `keuangan`). Tombol "Sistem Jemaat" di sidebar; Keluar = logout /admin. CI membangun keuangan-ui.
- Lampiran tersimpan di disk `local` (storage/app/private/attachments), sama dengan gkt.
- Ikon Keuangan memakai `SIJ_KEUANGAN_URL`; di produksi ganti ke `/keuangan` pada hari pindah.

### Tahap 4: Pindah data & hari pindah (segera setelah Tahap 3)
1. Backup DB gkt dan DB gktsinai serta folder lampiran.
2. gkt dikunci (read-only).
3. `php artisan keuangan:impor-dari-gkt --pasangan=gktsinai:admin --lampiran=<gkt>/storage/app/private --simpan`: menyalin semua tabel bisnis dengan `id` tetap (menimpa, bisa diulang), memetakan kolom user lewat username, mengganti `App\Models\X` → `App\Keuangan\Models\X` di kolom polymorphic, lalu menyalin file lampiran. Jalankan `keuangan:cocokkan-user --simpan` lebih dulu.
4. `php artisan keuangan:bandingkan --pasangan=gktsinai:admin`: isi setiap tabel baris per baris + saldo per kas (uji lokal 7 Des: semua sama). Saldo setiap kas dan kantong, total per kategori per bulan, laporan bulanan, rekap persembahan, dan realisasi anggaran **harus identik**. Kalau gagal, pindah dibatalkan dan gkt dibuka lagi.
5. Bendahara mulai input di `/admin` → ikon Keuangan. gkt.cattleyaapp.com dialihkan ke `/keuangan`.
- **Rollback:** DB gkt tidak disentuh, jadi gkt tinggal dibuka lagi kalau ada masalah di hari-hari pertama.

### Tahap 5: Pasca-pindah
- gkt read-only 1–2 bulan, lalu repo di-archive dan DB di-backup.
- Integrasi: `tithe_members` dan nama pemberi persembahan ditautkan ke `members` (kode jemaat).
  - Disepakati user (7 Des 2026, dikerjakan nanti): nama ditandai ke ORANG (member_id), bukan teks. Ejaan lain disimpan sebagai alias (kolom `alias` tithe_members). Salah ketik dicarikan kemiripan bunyi/huruf seperti pencarian absensi Android (mis. "Lim Ik Mei" → saran "Lie Ik Mei"), hanya SARAN dan dikonfirmasi bendahara. Data lama (±333 nama di mutasi) dikelompokkan otomatis jadi usulan untuk dicentang.
- Keuangan di aplikasi Android.

## 6. Risiko & mitigasi

| Risiko | Mitigasi |
|---|---|
| Selisih saldo atau laporan setelah pindah | Port semua tes gkt + uji `keuangan:bandingkan` angka per angka + masa uji paralel |
| Bendahara terganggu saat transisi | gkt tetap jadi sumber resmi sampai hari pindah; `/keuangan` baca-saja sebelumnya |
| SQL laporan tidak portabel (tes gkt memakai SQLite, gktsinai memakai MySQL) | Tes Keuangan dijalankan di MySQL; aturan "SQL portabel" gkt tetap diikuti |
| Lampiran nota hilang | Salin folder lampiran + cek jumlah file = jumlah baris `attachments` |
| Bentrok nama kelas atau middleware | Namespace `App\Keuangan` + alias middleware `keuangan.role` |
| Login ganda / sesi bercampur | SPA memakai session gktsinai; token Bearer lama tidak dipakai lagi |
| Bugfix di gkt selama transisi tidak ikut tersalin | Bekukan fitur baru di gkt; setiap bugfix gkt dicatat dan ikut disalin |

## 7. Keputusan user (6 Desember 2026)

1. ✅ Modul `/keuangan` sebagai dashboard sendiri, dengan ikon pintasan untuk bendahara.
2. ✅ Satu peran saja; bendahara bisa melihat data jemaat.
3. ✅ Sekretariat tetap bisa melihat Keuangan, tapi hanya Kas Sekretariat (seperti sekarang), dan juga tetap bisa memakai gktsinai.
4. ✅ Keuangan di web `/admin` dulu; Android setelah penggabungan selesai.
5. ✅ Pindah segera setelah siap (tanpa masa paralel panjang), karena semua data dipindah dan dicocokkan.
6. ✅ Deploy dibuat otomatis (Tahap 0).

7. ✅ Majelis & Pendeta belum boleh melihat Keuangan dulu; perannya diatur lagi setelah penggabungan. User "Majelis (Viewer)" di gkt tidak dipetakan.

## 8. Aturan kerja selama penggabungan

- Perubahan di repo **gkt** wajib mengikuti workflow 14 tahap di `gkt/CLAUDE.md` (termasuk persetujuan rencana).
- Kode Keuangan yang disalin ke gktsinai **tidak diubah logikanya**. Yang boleh diubah hanya namespace, auth, routing, dan konfigurasi.
- Setiap tahap ditutup dengan tes lolos + konfirmasi user sebelum lanjut.
