<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $books = Book::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = $request->string('q');
                $q->where('title', 'like', "%{$term}%")
                  ->orWhere('author_name', 'like', "%{$term}%");
            })
            ->latest('id')
            ->paginate(15);

        return response()->json($books);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'external_id' => ['nullable', 'string', 'max:255', 'unique:books,external_id'],
            'title' => ['required', 'string', 'max:255'],
            'author_name' => ['nullable', 'string', 'max:255'],
            'first_publish_year' => ['nullable', 'integer', 'between:1000,2100'],
        ]);

        $book = Book::create($data);

        return response()->json(['data' => $book], 201);
    }

    public function show(Book $book): JsonResponse
    {
        return response()->json(['data' => $book]);
    }

    public function update(Request $request, Book $book): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'author_name' => ['nullable', 'string', 'max:255'],
            'first_publish_year' => ['nullable', 'integer', 'between:1000,2100'],
        ]);

        $book->update($data);

        return response()->json(['data' => $book->fresh()]);
    }

    public function destroy(Book $book): JsonResponse
    {
        $book->delete();

        return response()->json(['message' => 'Deleted']);
    }
}