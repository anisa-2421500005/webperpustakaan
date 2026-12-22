<?php

namespace App\Services;

use App\Models\Book;
use App\Models\SyncLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class OpenLibrarySyncService
{
    private const ENDPOINT = 'https://openlibrary.org/search.json';

    public function sync(string $query = 'laravel', int $limit = 20): SyncLog
    {
        $log = SyncLog::create(['started_at' => now()]);

        try {
            $response = Http::withHeaders([
                    // Ganti dengan email kamu (diminta Open Library untuk identifikasi)
                    'User-Agent' => 'PerpustakaanSync/1.0 (emailkamu@example.com)',
                ])
                ->timeout(15)
                ->get(self::ENDPOINT, [
                    'q'      => $query,
                    'limit'  => $limit,
                    'fields' => 'key,title,author_name,first_publish_year',
                ]);

            $response->throw();

            $docs = $response->json('docs', []);

            $inserted = 0;
            $updated  = 0;

            foreach ($docs as $doc) {
                if (empty($doc['key']) || empty($doc['title'])) {
                    continue; // lewati data tidak lengkap
                }

                $book = Book::firstOrNew(['external_id' => $doc['key']]);
                $isNew = ! $book->exists;

                $book->title = Str::limit($doc['title'], 255, '');
                $book->author_name = isset($doc['author_name'])
                    ? Str::limit(implode(', ', $doc['author_name']), 255, '')
                    : null;
                $book->first_publish_year = $doc['first_publish_year'] ?? null;
                $book->synced_at = now();
                $book->save();

                $isNew ? $inserted++ : $updated++;
            }

            $log->update([
                'finished_at'    => now(),
                'total_fetched'  => count($docs),
                'total_inserted' => $inserted,
                'total_updated'  => $updated,
            ]);
        } catch (Throwable $e) {
            $log->update([
                'finished_at'   => now(),
                'error_message' => $e->getMessage(),
            ]);
        }

        return $log->fresh();
    }
}