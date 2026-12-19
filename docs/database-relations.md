# ERD dan Relasi Database

ERD ini mencerminkan skema database proyek saat ini. Tabel domain dan foreign
key-nya berasal dari migrasi Laravel; database sasaran adalah MySQL.
Tipe pada tabel mengikuti deklarasi migrasi.

```mermaid
erDiagram
    categories ||--o{ programs : memiliki
    programs ||--o{ donations : menerima
    programs ||--o{ distributions : disalurkan
    users |o--o{ donations : membuat
```

## Tabel Domain

### `users`

| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | integer | Primary key |
| `name` | varchar | Nama pengguna |
| `email` | varchar | Wajib dan unik |
| `phone` | varchar(20) | Nullable |
| `role` | varchar(20) | Default `donor` |
| `password` | varchar | Password ter-hash |
| `email_verified_at` | timestamp | Nullable |
| `remember_token` | varchar | Nullable |
| `created_at`, `updated_at` | timestamp | Nullable; dikelola Laravel |

### `categories` (master data)

| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | unsigned big integer | Primary key |
| `name` | varchar(100) | Nama kategori, unik |
| `created_at`, `updated_at` | timestamp | Nullable |

### `programs`

| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | integer | Primary key |
| `title` | varchar | Judul program |
| `category_id` | unsigned big integer | Foreign key wajib ke `categories.id` |
| `description` | text | Deskripsi program |
| `image` | varchar(2048) | Foto sampul (path file atau URL), nullable |
| `target_amount` | unsigned big integer | Target donasi |
| `status` | varchar(20) | Default `active`; memiliki indeks |
| `created_at`, `updated_at` | timestamp | Nullable; dikelola Laravel |

### `donations`

| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | integer | Primary key |
| `program_id` | unsigned big integer | Foreign key wajib ke `programs.id` |
| `user_id` | unsigned big integer | Foreign key nullable ke `users.id` |
| `invoice` | varchar | Wajib dan unik |
| `donor_name` | varchar | Nama donatur yang disimpan pada transaksi |
| `donor_email` | varchar | Nullable |
| `amount` | unsigned big integer | Nominal donasi |
| `message` | text | Nullable |
| `is_anonymous` | boolean | Default `false` |
| `status` | varchar(20) | Default `pending`; memiliki indeks |
| `paid_at` | timestamp | Nullable; memiliki indeks |
| `payment_method` | varchar(20) | Metode pembayaran; nullable |
| `payment_proof` | varchar | Kolom bukti bayar lama; nullable |
| `payment_proof_path` | varchar(2048) | Lokasi bukti transfer; nullable |
| `payment_submitted_at` | timestamp | Waktu bukti dikirim; nullable |
| `midtrans_order_id` | varchar(50) | Unik; nullable |
| `midtrans_snap_token` | varchar | Token Snap; nullable |
| `midtrans_redirect_url` | text | URL pembayaran; nullable |
| `midtrans_status` | varchar(30) | Status Midtrans; nullable |
| `midtrans_payment_preference` | varchar(30) | Pilihan metode; nullable |
| `midtrans_payment_type` | varchar(50) | Tipe pembayaran; nullable |
| `midtrans_transaction_id` | varchar(100) | ID transaksi; nullable |
| `midtrans_attempt` | unsigned small integer | Default 0 |
| `review_rating` | unsigned tiny integer | Rating ulasan; nullable |
| `review_comment` | text | Isi ulasan; nullable |
| `reviewed_at` | timestamp | Waktu ulasan; nullable |
| `created_at`, `updated_at` | timestamp | Nullable; dikelola Laravel |

### `distributions` (Penyaluran Bantuan)

| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | unsigned big integer | Primary key |
| `program_id` | unsigned big integer | Foreign key wajib ke `programs.id` |
| `recipient_name` | varchar | Nama penerima |
| `amount` | unsigned big integer | Nominal penyaluran |
| `distributed_at` | date | Tanggal penyaluran |
| `notes` | text | Nullable |
| `proof_path` | varchar(2048) | Bukti penyaluran, nullable |
| `created_at`, `updated_at` | timestamp | Nullable |

Indeks tambahan yang dibuat untuk relasi dan query aplikasi:

- `donations.user_id`
- `donations(program_id, status)`
- `donations.created_at`
- `programs.created_at`

## Tabel Relasi

| Tabel induk | Tabel anak | Kardinalitas | Foreign key | Aturan penghapusan |
| --- | --- | --- | --- | --- |
| `categories` | `programs` | Satu kategori memiliki nol atau banyak program; setiap program wajib memiliki satu kategori | `programs.category_id` -> `categories.id` | `RESTRICT` |
| `programs` | `distributions` | Satu program memiliki nol atau banyak penyaluran | `distributions.program_id` -> `programs.id` | `RESTRICT` |
| `users` | `donations` | Satu pengguna memiliki nol atau banyak donasi; satu donasi dapat tanpa akun pengguna | `donations.user_id` -> `users.id` | `SET NULL` |
| `programs` | `donations` | Satu program memiliki nol atau banyak donasi; setiap donasi harus memiliki satu program | `donations.program_id` -> `programs.id` | `RESTRICT` |

`donor_name` dan `donor_email` pada `donations` menyimpan data donatur pada saat
transaksi dibuat. Karena itu, donasi tetap menyimpan identitas transaksi ketika
akun pengguna dihapus; `user_id` akan menjadi `NULL`.

## Tabel Pendukung Laravel

Tabel berikut ada untuk infrastruktur Laravel dan tidak memiliki foreign key
domain pada skema proyek:

| Tabel | Kegunaan |
| --- | --- |
| `cache`, `cache_locks` | Cache dan penguncian cache |
| `jobs`, `job_batches`, `failed_jobs` | Queue, batch job, dan job gagal |
| `migrations` | Catatan migrasi yang telah dijalankan |
| `password_reset_tokens` | Token reset password |
| `sessions` | Data sesi aplikasi; `user_id` hanya berindeks, bukan foreign key |
