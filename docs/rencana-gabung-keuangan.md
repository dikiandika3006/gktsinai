# Rencana Penggabungan Aplikasi Keuangan (gkt) ke gktsinai

Status: **analisa / rencana**. Belum ada kode yang diubah. Dibuat 6 Desember 2026 dan memperbarui rencana yang disepakati 10 November 2026.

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

## 4. Desain hak akses (inti permintaan)

- Tambahkan peran Spatie **`bendahara`** ke `Opsi::PERAN`, sehingga muncul di form Pengguna gktsinai.
- Tambahkan kolom **`users.finance_role`** (nullable: `admin` / `bendahara` / `sekretariat` / `viewer`). Kolom ini dipakai oleh seluruh kode Keuangan sebagai pengganti `users.role` milik gkt, supaya matriks `role_permissions` dan `role_cash_accounts` tetap berjalan apa adanya.
- **Aturan sinkron:** memberi peran Spatie `bendahara` otomatis mengisi `finance_role = bendahara`. `super_admin` otomatis dianggap `finance_role = admin`. Peran lain bisa diberi akses Keuangan secara manual lewat kolom "Akses Keuangan" di form Pengguna.
- Menu **Keuangan** di sidebar `/admin` (dan tombolnya di dashboard) hanya tampil bagi user yang `finance_role`-nya terisi. Di dalam `/keuangan`, aturan gkt berlaku persis seperti sekarang.
- Pertanyaan terbuka: apakah bendahara juga boleh **melihat data jemaat** (misalnya untuk menautkan pemberi persepuluhan)? Usulan: lihat nama dan kode saja, tanpa kontak.

## 5. Tahapan

Setiap tahap selesai sampai teruji dan aplikasi di produksi tetap jalan, baru lanjut ke tahap berikutnya. Selama Tahap 1–4, **gkt.cattleyaapp.com tetap menjadi tempat input resmi**.

### Tahap 1: Satu pengguna (kecil, hanya di gktsinai)
- Migrasi `users.finance_role`, peran Spatie `bendahara`, kolom "Akses Keuangan" di form Pengguna, dan aturan sinkron di atas.
- Perintah `keuangan:cocokkan-user`: membaca daftar user gkt (username, nama, peran) lalu menampilkan pasangannya di gktsinai. User yang belum ada dibuat otomatis (password acak, wajib reset).
- Hasil: semua bendahara/admin gkt punya akun gktsinai dengan akses yang setara.

### Tahap 2: Salin backend Keuangan (sedang, hanya-baca di produksi)
- Salin model, enum, service, controller, request, resource, dan migrasi gkt ke `app/Keuangan/...` dan `database/migrations/keuangan/`, lalu sesuaikan namespace-nya.
- `routes/keuangan.php` → `/api/keuangan/*` dengan middleware `auth:sanctum` (session) + `keuangan.role:`.
- `User` gktsinai mendapat helper yang dipakai kode gkt (`financeRole()`, `canFinance($module, $level)`).
- Port 27 file tes gkt dan jalankan di MySQL tes. **Semua tes gkt harus lolos tanpa mengubah ekspektasi angkanya.**
- Selama transisi ada sakelar `KEUANGAN_READONLY=true`, sehingga semua endpoint tulis ditolak di produksi.

### Tahap 3: Pindah frontend SPA (sedang)
- Salin `frontend/` ke `gktsinai/keuangan-ui/`, atur Vite `base: '/keuangan/'`, dan arahkan build ke `public/keuangan`.
- `src/lib/api.ts`: hapus token Bearer, ganti dengan `withCredentials` + cookie CSRF Sanctum. Halaman login SPA diganti dengan redirect ke `/admin/login`, dan logout memakai logout gktsinai.
- Route web `/keuangan/{any}` menyajikan `index.html` SPA (hanya untuk user ber-`finance_role`).
- Fitur "Pembaruan sistem/backup DB" milik gkt dimatikan atau disatukan dengan menu Pemeliharaan gktsinai.

### Tahap 4: Salin data & uji paralel (penting, tanpa ubah kode)
- Perintah `keuangan:impor-dari-gkt`: membaca DB gkt lewat koneksi `gkt` (hanya dipakai oleh perintah ini), lalu menyalin semua tabel bisnis ke gktsinai dengan `id` dipertahankan dan kolom user dipetakan ulang lewat username. Perintah ini bisa diulang (menimpa salinan), jadi bisa dijalankan berkali-kali sebelum hari pindah.
- Salin folder `storage/app/attachments` gkt ke gktsinai.
- **Uji pencocokan otomatis** `keuangan:bandingkan`: saldo setiap kas, saldo setiap kantong, total per kategori per bulan, laporan bulanan, rekap persembahan, dan realisasi anggaran harus sama persis antara gkt dan gktsinai. Selisih Rp 1 pun menggagalkan uji.
- Bendahara mencoba `/keuangan` versi baca-saja dan membandingkan dengan yang biasa dipakai.

### Tahap 5: Hari pindah / cutover (singkat, terjadwal)
1. Umumkan jadwalnya. Pilih hari tanpa input, misalnya Senin setelah laporan persembahan Minggu selesai.
2. Backup kedua DB dan folder lampiran.
3. gkt dibuat read-only.
4. Jalankan impor terakhir, lalu `keuangan:bandingkan` (harus 100% cocok).
5. Set `KEUANGAN_READONLY=false`, sehingga bendahara mulai input di `/keuangan`.
6. gkt.cattleyaapp.com dialihkan ke gktsinai.cattleyaapp.com/keuangan.
- **Rollback:** kalau ada masalah di hari-hari pertama, buka lagi gkt (datanya masih utuh) dan transaksi baru diinput ulang di sana.

### Tahap 6: Pasca-pindah
- gkt tetap read-only 1–2 bulan, lalu diarsipkan (repo di-archive, DB di-backup).
- Deploy gktsinai disatukan memakai pola GitHub Actions + `post-deploy.sh` milik gkt. Build SPA dikerjakan di CI, jadi tidak perlu ada `npm` di hosting.
- Integrasi jemaat ↔ keuangan: `tithe_members` dan nama pemberi persembahan ditautkan ke `members` (kode jemaat). Privasi nominal tetap dijaga: rekap per pemberi hanya bisa dilihat admin/bendahara.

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

## 7. Keputusan yang perlu dari user

1. Setuju arsitektur **Opsi A** (modul `/keuangan`, tampilan Keuangan tetap)?
2. Apakah **bendahara boleh melihat data jemaat**, dan sejauh mana (nama + kode saja / termasuk kontak)?
3. Apakah peran gkt **`sekretariat` dan `viewer`** tetap dipakai? Mereka dipetakan ke user gktsinai mana saja?
4. Apakah menu Keuangan cukup dibuka dari sidebar `/admin`, atau perlu tautan juga di aplikasi Android?
5. Kapan target **hari pindah** (sebaiknya di luar akhir bulan/tutup buku)?
6. Apakah deploy gktsinai boleh diganti ke pola GitHub Actions seperti gkt?

## 8. Aturan kerja selama penggabungan

- Perubahan di repo **gkt** wajib mengikuti workflow 14 tahap di `gkt/CLAUDE.md` (termasuk persetujuan rencana).
- Kode Keuangan yang disalin ke gktsinai **tidak diubah logikanya**. Yang boleh diubah hanya namespace, auth, routing, dan konfigurasi.
- Setiap tahap ditutup dengan tes lolos + konfirmasi user sebelum lanjut.
