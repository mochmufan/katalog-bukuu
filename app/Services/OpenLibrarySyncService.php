<?php

namespace App\Services;

use App\Models\Book;
use App\Models\SyncLog;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

class OpenLibrarySyncService
{
    public function sync(string $query = 'laravel', int $limit = 20): SyncLog
    {
        $log = SyncLog::create([
            'query' => $query,
            'started_at' => now(),
            'status' => 'running',
        ]);

        try {
            $response = Http::baseUrl('https://openlibrary.org')
                ->acceptJson()
                ->withHeaders([
                    'User-Agent' => 'KatalogBukuu/1.0 (academic-sync)',
                ])
                ->timeout(15)
                ->retry(
                    times: 4,
                    sleepMilliseconds: function (int $attempt, Throwable $exception): int {
                        if ($exception instanceof RequestException && $exception->response?->status() === 429) {
                            $retryAfter = (int) ($exception->response->header('Retry-After') ?: 0);
                            return $retryAfter > 0 ? $retryAfter * 1000 : (int) (1000 * (2 ** $attempt));
                        }
                        return 500 * $attempt;
                    },
                    when: function (Throwable $exception): bool {
                        if ($exception instanceof RequestException) {
                            $status = $exception->response?->status();
                            return $status === 429 || ($status !== null && $status >= 500);
                        }
                        return true; // timeout / connection error
                    },
                    throw: true
                )
                ->get('/search.json', [
                    'q' => $query,
                    'limit' => $limit,
                ]);

            $docs = $response->json('docs', []);
            $fetched = 0;
            $inserted = 0;
            $updated = 0;
            $now = now();

            foreach ($docs as $doc) {
                $workKey = $doc['key'] ?? null;
                $title = $doc['title'] ?? null;
                if (! $workKey || ! $title) {
                    continue;
                }

                $fetched++;
                $authorName = isset($doc['author_name'][0]) ? (string) $doc['author_name'][0] : null;
                $year = isset($doc['first_publish_year']) ? (int) $doc['first_publish_year'] : null;

                $book = Book::where('external_id', $workKey)->first();

                if (! $book) {
                    Book::create([
                        'external_id' => $workKey,
                        'title' => $title,
                        'author_name' => $authorName,
                        'first_publish_year' => $year,
                        'synced_at' => $now,
                    ]);
                    $inserted++;
                    continue;
                }

                // Last-write-wins berbasis synced_at
                if ($book->synced_at === null || $now->greaterThanOrEqualTo($book->synced_at)) {
                    $book->update([
                        'title' => $title,
                        'author_name' => $authorName ?? $book->author_name,
                        'first_publish_year' => $year ?? $book->first_publish_year,
                        'synced_at' => $now,
                    ]);
                    $updated++;
                }
            }

            $log->update([
                'finished_at' => now(),
                'total_fetched' => $fetched,
                'total_inserted' => $inserted,
                'total_updated' => $updated,
                'status' => 'success',
            ]);

            return $log->fresh();
        } catch (Throwable $e) {
            $log->update([
                'finished_at' => now(),
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 2000),
            ]);

            return $log->fresh();
        }
    }
}