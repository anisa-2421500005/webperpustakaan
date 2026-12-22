<?php

namespace App\Services;

use App\Models\Book;
use App\Models\SyncLog;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class OpenLibrarySyncService
{
    private const ENDPOINT = 'https://openlibrary.org/search.json';

    // Jeda sebelum percobaan ulang (milidetik): 1 dtk, 2 dtk, 4 dtk
    private const BACKOFF_MS = [1000, 2000, 4000];

    // Status HTTP yang layak dicoba ulang
    private const RETRY_STATUS = [429, 500, 502, 503, 504];

    public function sync(string $query = 'laravel', int $limit = 20): SyncLog
    {
        $log = SyncLog::create(['started_at' => now()]);

        // Waktu data diminta = "synced_at" milik data dari API
        $requestedAt = now();

        try {
            $docs = $this->fetch($query, $limit);

            [$inserted, $updated, $skipped] = $this->store($docs, $requestedAt);

            $log->update([
                'finished_at'    => now(),
                'total_fetched'  => count($docs),
                'total_inserted' => $inserted,
                'total_updated'  => $updated,
            ]);

            if ($skipped > 0) {
                Log::info("Sinkronisasi: {$skipped} buku dilewati karena data lokal lebih baru (last-write-wins).");
            }
        } catch (RequestException $e) {
            // Respons error dari API (misalnya 429 yang tetap gagal setelah retry)
            $this->fail($log, 'HTTP ' . $e->response->status() . ': ' . Str::limit($e->response->body(), 500, '...'));
        } catch (ConnectionException $e) {
            // Timeout atau koneksi gagal
            $this->fail($log, 'Koneksi gagal/timeout: ' . $e->getMessage());
        } catch (Throwable $e) {
            $this->fail($log, $e->getMessage());
        }

        return $log->fresh();
    }

    /**
     * Ambil data dari Open Library dengan timeout dan retry backoff.
     */
    private function fetch(string $query, int $limit): array
    {
        $response = Http::withHeaders([
                // Ganti dengan email kamu (diminta Open Library untuk identifikasi)
                'User-Agent' => 'PerpustakaanSync/1.0 (anisa.2421500005@unuja.ac.id)',
            ])
            ->connectTimeout(5)
            ->timeout(15)
            ->retry(self::BACKOFF_MS, when: function (Throwable $e): bool {
                if ($e instanceof ConnectionException) {
                    return true; // timeout / koneksi putus
                }

                return $e instanceof RequestException
                    && in_array($e->response->status(), self::RETRY_STATUS, true);
            })
            ->get(self::ENDPOINT, [
                'q'      => $query,
                'limit'  => $limit,
                'fields' => 'key,title,author_name,first_publish_year',
            ]);

        return $response->json('docs', []);
    }

    /**
     * Simpan data: insert/update berdasarkan external_id, dengan aturan last-write-wins.
     * Semua dalam satu transaksi: jika gagal di tengah, tidak ada data setengah jadi.
     *
     * @return array{0:int,1:int,2:int} [inserted, updated, skipped]
     */
    private function store(array $docs, Carbon $requestedAt): array
    {
        $inserted = 0;
        $updated  = 0;
        $skipped  = 0;

        DB::transaction(function () use ($docs, $requestedAt, &$inserted, &$updated, &$skipped) {
            foreach ($docs as $doc) {
                if (empty($doc['key']) || empty($doc['title'])) {
                    continue; // lewati data tidak lengkap
                }

                $book = Book::firstOrNew(['external_id' => $doc['key']]);

                // Last-write-wins: jika data lokal lebih baru, jangan ditimpa
                if ($book->exists && $book->synced_at && $book->synced_at->greaterThan($requestedAt)) {
                    $skipped++;
                    continue;
                }

                $isNew = ! $book->exists;

                $book->title = Str::limit($doc['title'], 255, '');
                $book->author_name = isset($doc['author_name'])
                    ? Str::limit(implode(', ', $doc['author_name']), 255, '')
                    : null;
                $book->first_publish_year = $doc['first_publish_year'] ?? null;
                $book->synced_at = $requestedAt;
                $book->save();

                $isNew ? $inserted++ : $updated++;
            }
        });

        return [$inserted, $updated, $skipped];
    }

    private function fail(SyncLog $log, string $message): void
    {
        $log->update([
            'finished_at'   => now(),
            'error_message' => $message,
        ]);
    }
}