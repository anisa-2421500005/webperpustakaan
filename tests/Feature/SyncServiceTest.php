<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\SyncLog;
use App\Services\OpenLibrarySyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class SyncServiceTest extends TestCase
{
    use RefreshDatabase;

    private function body(string $title = 'Judul Remote'): array
    {
        return ['docs' => [[
            'key'                => '/works/OL1W',
            'title'              => $title,
            'author_name'        => ['Penulis A', 'Penulis B'],
            'first_publish_year' => 2020,
        ]]];
    }

    private function runSync(): SyncLog
    {
        return $this->app->make(OpenLibrarySyncService::class)->sync('laravel', 10);
    }

    public function test_sync_pertama_insert_lalu_kedua_update_tanpa_duplikat(): void
    {
        Http::fake(['openlibrary.org/*' => Http::response($this->body(), 200)]);

        $log1 = $this->runSync();
        $this->assertSame(1, $log1->total_inserted);
        $this->assertSame(0, $log1->total_updated);

        $log2 = $this->runSync();
        $this->assertSame(0, $log2->total_inserted);
        $this->assertSame(1, $log2->total_updated);

        $this->assertDatabaseCount('books', 1);
    }

    public function test_last_write_wins_data_lokal_lebih_baru_dipertahankan(): void
    {
        Book::create([
            'external_id' => '/works/OL1W',
            'title'       => 'Judul Lokal',
            'synced_at'   => now()->addMinutes(5),
        ]);

        Http::fake(['openlibrary.org/*' => Http::response($this->body(), 200)]);

        $log = $this->runSync();

        $this->assertSame(0, $log->total_updated);
        $this->assertDatabaseHas('books', ['external_id' => '/works/OL1W', 'title' => 'Judul Lokal']);
    }

    public function test_last_write_wins_data_remote_lebih_baru_menimpa(): void
    {
        Book::create([
            'external_id' => '/works/OL1W',
            'title'       => 'Judul Lokal',
            'synced_at'   => now()->subDay(),
        ]);

        Http::fake(['openlibrary.org/*' => Http::response($this->body(), 200)]);

        $log = $this->runSync();

        $this->assertSame(1, $log->total_updated);
        $this->assertDatabaseHas('books', ['external_id' => '/works/OL1W', 'title' => 'Judul Remote']);
    }

    public function test_http_429_dicoba_ulang_lalu_berhasil(): void
    {
        Sleep::fake();

        Http::fake([
            'openlibrary.org/*' => Http::sequence()
                ->push('Too Many Requests', 429)
                ->push('Too Many Requests', 429)
                ->push($this->body(), 200),
        ]);

        $log = $this->runSync();

        $this->assertNull($log->error_message);
        $this->assertSame(1, $log->total_inserted);
        Http::assertSentCount(3);
    }

    public function test_http_429_terus_menerus_dicatat_di_sync_logs(): void
    {
        Sleep::fake();

        Http::fake(['openlibrary.org/*' => Http::response('Too Many Requests', 429)]);

        $log = $this->runSync();

        $this->assertStringContainsString('HTTP 429', $log->error_message);
        $this->assertSame(0, $log->total_inserted);
        $this->assertDatabaseCount('books', 0);
        Http::assertSentCount(4); // 1 percobaan awal + 3 retry
    }

    public function test_timeout_dicatat_di_sync_logs(): void
    {
        Sleep::fake();

        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $log = $this->runSync();

        $this->assertStringContainsString('timeout', strtolower($log->error_message));
        $this->assertDatabaseCount('books', 0);
    }
}