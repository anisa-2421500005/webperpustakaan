<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BookController extends Controller
{
    // GET /api/books
    public function index()
    {
        return Book::latest()->paginate(20);
    }

    // POST /api/books
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'external_id'        => 'nullable|string|unique:books,external_id',
            'title'              => 'required|string|max:255',
            'author_name'        => 'nullable|string|max:255',
            'first_publish_year' => 'nullable|integer|min:1000|max:2100',
        ]);

        $data['synced_at'] = now();

        $book = Book::create($data);

        return response()->json($book, 201);
    }

    // GET /api/books/{book}
    public function show(Book $book): Book
    {
        return $book;
    }

    // PUT/PATCH /api/books/{book}
    public function update(Request $request, Book $book): Book
    {
        $data = $request->validate([
            'title'              => 'sometimes|required|string|max:255',
            'author_name'        => 'nullable|string|max:255',
            'first_publish_year' => 'nullable|integer|min:1000|max:2100',
        ]);

        $data['synced_at'] = now();

        $book->update($data);

        return $book;
    }

    // DELETE /api/books/{book}
    public function destroy(Book $book): Response
    {
        $book->delete();

        return response()->noContent();
    }
}