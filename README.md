# UPZ Zakat Unsil — Backend API

> REST API untuk sistem manajemen zakat **UPZ Universitas Siliwangi**.
> Dibangun dengan **Laravel 12** + **Laravel Sanctum** + **PostgreSQL (Neon)** + **WhatsApp Service (Baileys)**.

---

## Prasyarat

| Tool | Versi Minimal | Catatan |
| --- | --- | --- |
| PHP | 8.2+ | Aktifkan ekstensi `pdo_pgsql`, `pgsql`, `pdo_sqlite`, `mbstring`, `openssl`, `curl`, `zip`, `gd` |
| Composer | 2.x | Package manager PHP |
| Node.js | 20+ | Opsional, untuk menjalankan `whatsapp-service/` |
| Git | - | |

> PostgreSQL dapat menggunakan server lokal maupun cloud seperti [Neon](https://neon.tech).

---

## Setup dari Nol

### 1. Clone Repository & Install Dependencies

```bash
git clone https://github.com/ndiecyber/UPZ-Backend.git
cd UPZ-Backend
composer install
```

### 2. Aktifkan Ekstensi PHP (`php.ini`)

Jika muncul error `could not find driver (Connection: pgsql)` atau `sqlite`, cek lokasi `php.ini` dengan `php --ini` lalu aktifkan:

```ini
extension=pdo_pgsql
extension=pgsql
extension=pdo_sqlite
```

### 3. Konfigurasi Environment

```bash
cp .env.example .env
php artisan key:generate
```

Sesuaikan `.env`:

```env
APP_NAME="UPZ Zakat Unsil"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
APP_LOCALE=id
APP_FALLBACK_LOCALE=id

FRONTEND_URL=http://localhost:5173

DB_CONNECTION=pgsql
DB_HOST=<host-postgresql-atau-neon>
DB_PORT=5432
DB_DATABASE=<nama-database>
DB_USERNAME=<username>
DB_PASSWORD=<password-atau-endpoint=ep-xxx;password>
DB_SSLMODE=require

# Pengiriman email kredensial (opsional)
MAIL_MAILER=resend
RESEND_API_KEY=re_your_api_key_here
MAIL_FROM_ADDRESS="onboarding@resend.dev"

# Layanan WhatsApp Baileys (opsional)
WHATSAPP_SERVICE_URL=http://localhost:3001
WHATSAPP_API_KEY=

# Path file Excel pegawai untuk PegawaiExcelSeeder (opsional)
PEGAWAI_EXCEL_PATH=
```

> **Catatan Neon**: Jika endpoint Neon memerlukan prefix endpoint ID, gunakan format `DB_PASSWORD=endpoint=ep-xxxxx-xxxxx;password-asli` dan `DB_SSLMODE=require`.

### 4. Migrasi & Seeder

```bash
php artisan migrate
php artisan db:seed
```

`DatabaseSeeder` menjalankan: `UserSeeder`, `PengaturanSeeder`, `PengurusSeeder`, `BeritaSeeder`, `MustahikSeeder`, `MuzakkiSeeder`, `ProgramSeeder`, dan `TransaksiSeeder`.

**Akun default hasil `UserSeeder`:**

| Role | Email | Password |
| --- | --- | --- |
| `administrator` | `admin@unsil.ac.id` | `password` |
| `administrator` | `bendahara@unsil.ac.id` | `password` |
| `muzakki` | `muzakki@unsil.ac.id` | `password` |

#### Impor Master Data Pegawai UNSIL (`PegawaiExcelSeeder`)

Data kepegawaian UNSIL disimpan pada tabel terpisah (`pegawai`) dan **tidak** di-commit ke Git. Untuk mengimpor/memperbarui dari `pegawai.xlsx` (sheet `GABUNGAN`) secara idempotent tanpa menyentuh tabel `muzakki`:

```bash
php artisan db:seed --class=PegawaiExcelSeeder
```

Lokasi pencarian file otomatis:
1. Env `PEGAWAI_EXCEL_PATH`
2. `../upz-zakat-frontend/src/assets/data/pegawai.xlsx`
3. `storage/app/pegawai.xlsx`

### 5. Jalankan Server Development

```bash
php artisan serve --port=8000
```

API berjalan di `http://localhost:8000`.

---

## Standar Error Handling & Keamanan

- **Semua rute `/api/*` selalu mengembalikan JSON** (meski client tidak mengirim header `Accept: application/json`).
- **Pesan validasi & exception berbahasa Indonesia** (`lang/id/validation.php` & `bootstrap/app.php`):
  - `401`: Sesi tidak valid / belum masuk.
  - `403`: Hak akses tidak mencukupi.
  - `404`: Data atau endpoint tidak ditemukan (tanpa membocorkan nama class `App\Models\...`).
  - `422`: Validasi gagal / pelanggaran duplikat unik (`UniqueConstraintViolationException` / SQLSTATE `23505`).
  - `429`: Rate limit terlampaui (disertai `retry_after`).
  - `500`: Pesan generik ramah pengguna saat `APP_DEBUG=false`.
- **Rate Limiting (`throttle:20,1`)** aktif pada endpoint publik sensitif: lookup pegawai, lookup muzakki, pendaftaran muzakki, pengajuan perubahan zakat, donasi, dan login.
- **Proteksi Path Traversal** pada `/api/storage/{folder}/{file}` menggunakan validasi `realpath()`.

---

## Struktur API

Semua endpoint diawali prefix `/api`.

### 1. Endpoint Publik (Tanpa Auth)

| Method | Endpoint | Deskripsi |
| --- | --- | --- |
| `GET` | `/api/public/pengaturan` | Semua pengaturan publik (beranda, kontak, footer) |
| `GET` | `/api/public/pengaturan/{key}` | Pengaturan publik spesifik (`beranda`, `kontak`, `footer`, `sistem`) |
| `GET` | `/api/public/pengurus` | Daftar susunan pengurus UPZ |
| `GET` | `/api/public/program` | Daftar program penyaluran publik |
| `GET` | `/api/public/program/{idOrSlug}` | Detail program penyaluran publik |
| `GET` | `/api/public/laporan` | Ringkasan laporan transparansi publik |
| `GET` | `/api/public/berita` | Daftar berita dipublikasikan |
| `GET` | `/api/public/berita/{idOrSlug}` | Detail berita berdasarkan ID numerik atau slug |
| `GET` | `/api/public/muzakki` | Daftar transparansi muzakki terdaftar (tanpa PII) |
| `POST` | `/api/public/pegawai/lookup` | Lookup 1 pegawai UNSIL dengan kombinasi tepat NIP + Tanggal Lahir (`throttle:20,1`) |
| `POST` | `/api/public/muzakki/lookup` | Lookup muzakki terdaftar dengan NIP/NIK atau No. HP (`throttle:20,1`) |
| `POST` | `/api/public/muzakki/register` | Pendaftaran muzakki baru + pembuatan akun portal (`throttle:20,1`) |
| `POST` | `/api/public/zakat-request` | Pengajuan perubahan kesepakatan zakat (`throttle:20,1`) |
| `POST` | `/api/donasi` | Submisi donasi/zakat online publik (`throttle:20,1`) |
| `POST` | `/api/auth/login` | Login Administrator & Operator (`throttle:20,1`) |
| `POST` | `/api/muzakki/login` | Login Portal Muzakki (`throttle:20,1`) |
| `GET` | `/api/storage/{folder}/{file}` | Serve media publik terproteksi path traversal |

### 2. Endpoint Auth Umum (`auth:sanctum`)

| Method | Endpoint | Deskripsi |
| --- | --- | --- |
| `POST` | `/api/auth/logout` | Revoke token aktif |
| `GET` | `/api/auth/me` | Data profil user yang sedang login |
| `PUT` | `/api/auth/profile` | Ubah nama & email akun sendiri |
| `PUT` | `/api/auth/password` | Ubah kata sandi akun sendiri |

### 3. Endpoint Portal Muzakki (`role:muzakki`)

| Method | Endpoint | Deskripsi |
| --- | --- | --- |
| `POST` | `/api/muzakki/set-password` | Setel password baru saat login pertama |
| `GET` | `/api/muzakki/dashboard` | Ringkasan dashboard muzakki, NPWZ & transaksi terbaru |
| `GET, PUT` | `/api/muzakki/profile` | Lihat & perbarui profil muzakki (dalam DB transaction) |
| `PUT` | `/api/muzakki/password` | Ubah password akun muzakki |
| `GET` | `/api/muzakki/transaksi` | Riwayat transaksi zakat muzakki (filter tahun/bulan) |
| `POST` | `/api/muzakki/bayar` | Submit pembayaran zakat dari portal |

### 4. Endpoint Dashboard Staf (`role:administrator,operator`)

| Resource | Method | Endpoint | Deskripsi |
| --- | --- | --- | --- |
| **Dashboard** | `GET` | `/api/dashboard/all`, `/stats`, `/ringkasan-dana`, `/grafik`, `/program-aktif` | Data statistik & grafik dashboard |
| **Muzakki** | `GET, POST, PUT, DELETE` | `/api/muzakki`, `/api/muzakki/{muzakki}` | CRUD muzakki |
| | `GET` | `/api/muzakki/options`, `/api/muzakki/export` | Opsi combobox & ekspor Excel |
| | `POST` | `/api/muzakki/create-account` | Buat akun portal muzakki (role terkunci `muzakki`) |
| **Mustahik** | `GET, POST, PUT, DELETE` | `/api/mustahik`, `/api/mustahik/{mustahik}` | CRUD mustahik |
| **Program** | `GET, POST, PUT, DELETE` | `/api/program`, `/api/program/{program}`, `/api/program/options` | CRUD program penyaluran |
| **Transaksi** | `GET, POST` | `/api/transaksi/pengumpulan`, `/api/transaksi/penyaluran`, `/api/transaksi` | Pencatatan pengumpulan & penyaluran |
| **Donasi Online** | `GET, PATCH` | `/api/donasi`, `/api/donasi/{id}/verify`, `/api/donasi/{id}/reject` | Daftar, verifikasi & tolak donasi online |
| **Berita** | `GET, POST, PUT, DELETE` | `/api/berita`, `/api/berita/{berita}`, `/api/berita/upload-image` | CRUD berita & upload gambar |
| **Permohonan Zakat** | `GET, PATCH` | `/api/zakat-requests`, `/pending-count`, `/{id}/approve`, `/{id}/reject` | Review perubahan kesepakatan zakat |
| **Tagihan** | `GET, POST` | `/api/tagihan`, `/api/tagihan/catat-bayar` | Pemantauan tagihan & catat pembayaran |
| **CMS & Pengurus** | `GET, POST, PUT, DELETE` | `/api/pengaturan/{key}`, `/api/pengurus`, `/api/pengurus/reset-default` | Kelola konten publik & pengurus |

### 5. Endpoint Khusus Administrator (`role:administrator`)

| Resource | Method | Endpoint | Deskripsi |
| --- | --- | --- | --- |
| **Hapus Transaksi** | `DELETE` | `/api/transaksi/{id}` | Hapus transaksi & koreksi saldo |
| **Laporan Keuangan** | `GET` | `/api/laporan/ringkasan` | Laporan keuangan tahunan |
| **Jurnal Akuntansi** | `GET, POST, PUT, DELETE` | `/api/jurnal`, `/api/jurnal/{jurnal}` | CRUD buku jurnal |
| **Manajemen Pengguna** | `GET, POST, PUT, DELETE` | `/api/users`, `/api/users/{user}` | CRUD akun administrator & operator |
| **Pengaturan Sistem** | `POST, PUT` | `/api/pengaturan/sistem` | Konfigurasi profil lembaga, nisab, kategori (dibatasi admin) |

---

## Struktur Database

```text
users                    — Akun administrator, operator, dan muzakki
pegawai                  — Data master kepegawaian UNSIL (impor Excel, terpisah dari muzakki)
muzakki                  — Data muzakki terdaftar & komitmen zakat
mustahik                 — Data penerima manfaat & kategori asnaf
program_penyaluran       — Master program distribusi zakat
transaksi                — Pencatatan pengumpulan, penyaluran, dan donasi online
jurnals                  — Entri jurnal akuntansi debit/kredit
berita                   — Artikel berita & kegiatan
pengurus                 — Susunan kepengurusan UPZ
pengaturan               — Konfigurasi CMS (beranda, kontak, footer) & sistem (nisab/profil)
zakat_agreement_requests — Permohonan perubahan kesepakatan zakat muzakki
personal_access_tokens   — Token Sanctum
```

---

## Layanan WhatsApp (`whatsapp-service/`)

Microservice Node.js (Express + Baileys) di `upz-zakat-backend/whatsapp-service`:

```bash
cd whatsapp-service
npm install
npm start
```

| Endpoint | Method | Keterangan |
| --- | --- | --- |
| `/health` | `GET` | Health check layanan |
| `/status` | `GET` | Status koneksi & ketersediaan QR (dilindungi `WHATSAPP_API_KEY` bila diset) |
| `/qr` | `GET` | Ambil QR code pairing WhatsApp |
| `/send` | `POST` | Kirim pesan `{ "phone": "...", "message": "..." }` |

---

## Pengujian & Perintah Berguna

```bash
# Jalankan seluruh PHPUnit feature & unit test
php -d extension=pdo_sqlite vendor/phpunit/phpunit/phpunit --testdox

# Cek syntax seluruh file PHP
php -l app/Http/Controllers/MuzakkiController.php

# Cek syntax layanan WhatsApp
node --check whatsapp-service/server.js

# Lihat semua route API
php artisan route:list --path=api

# Bersihkan cache konfigurasi setelah ubah .env
php artisan config:clear
```

---

## Tech Stack

- **Laravel 12** & **PHP 8.2+**
- **Laravel Sanctum 4** — Autentikasi Bearer Token
- **PostgreSQL (Neon)** — Database utama (`SQLite` in-memory untuk PHPUnit)
- **Maatwebsite Excel 3.1 / PhpSpreadsheet** — Impor & ekspor Excel
- **Resend PHP** — Pengiriman email
- **Node.js + Express + Baileys** — Notifikasi WhatsApp
