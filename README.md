# Perpustakaan Sync

Aplikasi Laravel untuk katalog buku lokal (CRUD) yang disinkronkan dari
Open Library Search API (`https://openlibrary.org/search.json`).
Tugas T3 MKU221505 - Integrasi API Eksternal.

## Fitur
- CRUD buku (`/api/books`)
- Sinkronisasi dari Open Library (`POST /api/sync`)
- Log sinkronisasi (`GET /api/sync-logs`)
- Kunci sinkronisasi `external_id` (work key), konflik last-write-wins berbasis `synced_at`
- Retry dengan backoff untuk HTTP 429/5xx, serta penanganan timeout

## Menjalankan
```bash
composer install
cp .env.example .env
php artisan key:generate
# atur DB_* di .env, lalu:
php artisan migrate
php artisan serve
```

## Pengujian
```bash
php artisan test --filter=SyncServiceTest
```