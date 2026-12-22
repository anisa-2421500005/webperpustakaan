<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Http\Request;

class BookController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'external_id'        => 'nullable|string|unique:books,external_id',
            'title'              => 'required|string|max:255',
            'author_name'        => 'nullable|string|max:255',
            'first_publish_year' => 'nullable|integer|min:1000|max:2100',
        ]);

        $book = Book::create($data);

        return response()->json($book, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Book $book)
    {
        return $book;
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Book $book)
    {
        $data = $request->validate([
            'title'              => 'sometimes|required|string|max:255',
            'author_name'        => 'nullable|string|max:255',
            'first_publish_year' => 'nullable|integer|min:1000|max:2100',
        ]);    

        $book->update($data);

        return $book;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Book $book)
    {
        $book->delete();

        return response()->noContent();
    }
}
