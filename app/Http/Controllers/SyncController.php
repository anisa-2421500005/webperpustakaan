<?php

namespace App\Http\Controllers;

use App\Jobs\SyncBooksJob;
use App\Models\SyncLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    // POST /api/sync
    public function run(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q'     => 'nullable|string|max:100',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        SyncBooksJob::dispatch($data['q'] ?? 'laravel', $data['limit'] ?? 20);

        return response()->json([
            'message'  => 'Sinkronisasi dijalankan',
            'last_log' => SyncLog::latest('id')->first(),
        ], 202);
    }

    // GET /api/sync-logs
    public function logs()
    {
        return SyncLog::latest('id')->paginate(20);
    }
}