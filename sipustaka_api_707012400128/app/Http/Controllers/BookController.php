<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookController extends Controller
{
    // GET /api/books - semua buku (Publik)
    public function index(): JsonResponse
    {
        return response()->json(Book::latest()->get());
    }

    // GET /api/books/{id} - satu buku (Publik)
    public function show(int|string $id): JsonResponse
    {
        return response()->json($this->findBook($id));
    }

    // POST /api/books - tambah buku (Wajib Login)
    public function store(StoreBookRequest $request): JsonResponse
    {
        $data = $request->safe()->only(['judul', 'penulis', 'penerbit', 'tahun_terbit', 'stok']);

        if ($request->hasFile('cover')) {
            $data = [...$data, ...$this->storeCover($request->file('cover'))];
        }

        $book = Book::create($data);

        return response()->json($book, 201);
    }

    // PATCH /api/books/{id} - ubah buku (Wajib Login)
    // Jika mengirim cover baru, gunakan POST + _method=PATCH
    public function update(UpdateBookRequest $request, int|string $id): JsonResponse
    {
        $book = $this->findBook($id);
        $data = $request->safe()->only(['judul', 'penulis', 'penerbit', 'tahun_terbit', 'stok']);

        if ($request->hasFile('cover')) {
            $this->deleteCover($book);
            $data = [...$data, ...$this->storeCover($request->file('cover'))];
        } elseif ($request->boolean('remove_cover')) {
            $this->deleteCover($book);
            $data = [...$data, 'cover_path' => null, 'cover_name' => null];
        }

        $book->update($data);

        return response()->json($book);
    }

    // DELETE /api/books/{id} - hapus buku beserta filenya (Wajib Login)
    public function destroy(int|string $id): JsonResponse
    {
        $book = $this->findBook($id);
        $this->deleteCover($book);
        $book->delete();

        return response()->json(['message' => 'Buku berhasil dihapus']);
    }

    // GET /api/books/{id}/cover - melihat sampul (Publik)
    public function cover(int|string $id): StreamedResponse
    {
        $book = $this->findBook($id);

        if (! $book->cover_path || ! Storage::disk('local')->exists($book->cover_path)) {
            abort(404, 'Sampul buku tidak ditemukan');
        }

        return Storage::disk('local')->response(
            $book->cover_path,
            $book->cover_name,
            [],
            'inline'
        );
    }

    private function findBook(int|string $id): Book
    {
        $book = Book::find($id);

        if (! $book) {
            abort(404, 'Buku tidak ditemukan');
        }

        return $book;
    }

    private function storeCover(UploadedFile $file): array
    {
        return [
            'cover_path' => $file->store('books', 'local'),
            'cover_name' => $file->getClientOriginalName(),
        ];
    }

    private function deleteCover(Book $book): void
    {
        if ($book->cover_path && Storage::disk('local')->exists($book->cover_path)) {
            Storage::disk('local')->delete($book->cover_path);
        }
    }
}
