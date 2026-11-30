<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLoanRequest;
use App\Http\Requests\UpdateLoanRequest;
use App\Models\Book;
use App\Models\Loan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanController extends Controller
{
    // GET /api/loans - daftar peminjaman pengguna yang sedang login
    public function index(Request $request): JsonResponse
    {
        $loans = $request->user()->loans()->with('book')->latest()->get();

        return response()->json($loans);
    }

    // POST /api/loans - meminjam buku (Wajib Login)
    public function store(StoreLoanRequest $request): JsonResponse
    {
        $data = $request->validated();
        $book = Book::find($data['book_id']);

        if ($book->stok <= 0) {
            return response()->json([
                'message' => 'Stok buku ini sedang habis.',
            ], 422);
        }

        // Kurangi stok buku
        $book->decrement('stok');

        $loan = $request->user()->loans()->create([
            'book_id' => $book->id,
            'tanggal_pinjam' => $data['tanggal_pinjam'] ?? now()->toDateString(),
            'status' => 'Dipinjam',
        ]);

        return response()->json($loan->load('book'), 201);
    }

    // GET /api/loans/{id} - lihat satu data peminjaman (Hanya pemilik)
    public function show(Request $request, int|string $id): JsonResponse
    {
        $loan = $this->findOwnedLoan($request, $id);

        return response()->json($loan->load('book'));
    }

    // PATCH /api/loans/{id} - ubah status peminjaman (Hanya pemilik)
    public function update(UpdateLoanRequest $request, int|string $id): JsonResponse
    {
        $loan = $this->findOwnedLoan($request, $id);
        $data = $request->validated();

        // Jika mengembalikan buku, kembalikan stok buku
        if (isset($data['status']) && $data['status'] === 'Dikembalikan' && $loan->status === 'Dipinjam') {
            $loan->book()->increment('stok');

            if (empty($data['tanggal_kembali'])) {
                $data['tanggal_kembali'] = now()->toDateString();
            }
        }

        $loan->update($data);

        return response()->json($loan->fresh()->load('book'));
    }

    // DELETE /api/loans/{id} - hapus data peminjaman (Hanya pemilik)
    public function destroy(Request $request, int|string $id): JsonResponse
    {
        $loan = $this->findOwnedLoan($request, $id);

        // Jika buku belum dikembalikan dan dihapus, stok dikembalikan
        if ($loan->status === 'Dipinjam') {
            $loan->book()->increment('stok');
        }

        $loan->delete();

        return response()->json(['message' => 'Peminjaman berhasil dihapus']);
    }

    private function findLoan(int|string $id): Loan
    {
        $loan = Loan::find($id);

        if (! $loan) {
            abort(404, 'Data peminjaman tidak ditemukan');
        }

        return $loan;
    }

    // Hanya pemilik peminjaman yang boleh akses (403 Forbidden jika orang lain)
    private function findOwnedLoan(Request $request, int|string $id): Loan
    {
        $loan = $this->findLoan($id);

        if ($loan->user_id != $request->user()->id) {
            abort(403, 'Anda tidak memiliki izin untuk mengubah atau mengakses peminjaman ini');
        }

        return $loan;
    }
}
