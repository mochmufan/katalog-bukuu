<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncOpenLibraryBooksJob;
use App\Models\SyncLog;
use App\Services\OpenLibrarySyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function sync(Request $request, OpenLibrarySyncService $service): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
            'async' => ['nullable', 'boolean'],
        ]);

        $query = $validated['q'] ?? 'laravel';
        $limit = $validated['limit'] ?? 20;

        if (! empty($validated['async'])) {
            SyncOpenLibraryBooksJob::dispatch($query, $limit);
            return response()->json([
                'message' => 'Sync job dispatched',
                'query' => $query,
                'limit' => $limit,
            ], 202);
        }

        $log = $service->sync($query, $limit);

        return response()->json(['data' => $log], $log->status === 'failed' ? 502 : 200);
    }

    public function logs(): JsonResponse
    {
        return response()->json(SyncLog::latest('id')->paginate(20));
    }
}