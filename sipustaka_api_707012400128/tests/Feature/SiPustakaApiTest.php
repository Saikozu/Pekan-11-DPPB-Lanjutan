<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SiPustakaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_registration_and_login(): void
    {
        // 1. Registrasi Sukses
        $regResponse = $this->postJson('/api/auth/register', [
            'name' => 'Fadli Sugiardi',
            'email' => 'fadli@sipustaka.ac.id',
            'password' => 'rahasia123',
        ]);

        $regResponse->assertStatus(201)
            ->assertJson([
                'message' => 'Registrasi berhasil',
                'user' => [
                    'name' => 'Fadli Sugiardi',
                    'email' => 'fadli@sipustaka.ac.id',
                ],
            ]);

        // 2. Email Duplikat (409 Conflict)
        $dupResponse = $this->postJson('/api/auth/register', [
            'name' => 'Fadli Clone',
            'email' => 'fadli@sipustaka.ac.id',
            'password' => 'rahasia123',
        ]);
        $dupResponse->assertStatus(409)
            ->assertJson(['message' => 'Email sudah terdaftar']);

        // 3. Login Gagal (401)
        $invalidLogin = $this->postJson('/api/auth/login', [
            'email' => 'fadli@sipustaka.ac.id',
            'password' => 'salahpassword',
        ]);
        $invalidLogin->assertStatus(401)
            ->assertJson(['message' => 'Email atau password salah']);

        // 4. Login Sukses (200 & Token)
        $validLogin = $this->postJson('/api/auth/login', [
            'email' => 'fadli@sipustaka.ac.id',
            'password' => 'rahasia123',
        ]);
        $validLogin->assertStatus(200)
            ->assertJsonStructure(['access_token', 'token_type', 'user']);
    }

    public function test_book_crud_validation_and_cover_upload(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();

        // 1. Melihat buku boleh tanpa login (Publik)
        $publicGet = $this->getJson('/api/books');
        $publicGet->assertStatus(200);

        // 2. Tambah buku tanpa login ditolak (401)
        $unauthPost = $this->postJson('/api/books', [
            'judul' => 'Belajar Laravel 11',
            'penulis' => 'Taylor Otwell',
            'penerbit' => 'Laravel Press',
            'tahun_terbit' => 2024,
            'stok' => 5,
        ]);
        $unauthPost->assertStatus(401);

        // 3. Tambah buku dengan login tapi validasi gagal (422)
        Sanctum::actingAs($user);
        $invalidBook = $this->postJson('/api/books', [
            'judul' => '',
            'stok' => 'bukan-angka',
        ]);
        $invalidBook->assertStatus(422)
            ->assertJsonValidationErrors(['judul', 'penulis', 'penerbit', 'tahun_terbit', 'stok']);

        // 4. Validasi file cover: format salah (.pdf atau .txt ditolak) (422)
        $invalidFile = UploadedFile::fake()->create('dokumen.txt', 100, 'text/plain');
        $wrongFormatBook = $this->postJson('/api/books', [
            'judul' => 'Buku Salah Cover',
            'penulis' => 'Penulis X',
            'penerbit' => 'Penerbit Y',
            'tahun_terbit' => 2023,
            'stok' => 3,
            'cover' => $invalidFile,
        ]);
        $wrongFormatBook->assertStatus(422)
            ->assertJsonValidationErrors(['cover']);

        // 5. Validasi file cover: ukuran lebih dari 2 MB (max:2048) (422)
        $largeFile = UploadedFile::fake()->create('big_cover.jpg', 3000, 'image/jpeg');
        $oversizedBook = $this->postJson('/api/books', [
            'judul' => 'Buku Sampul Besar',
            'penulis' => 'Penulis X',
            'penerbit' => 'Penerbit Y',
            'tahun_terbit' => 2023,
            'stok' => 3,
            'cover' => $largeFile,
        ]);
        $oversizedBook->assertStatus(422)
            ->assertJsonValidationErrors(['cover']);

        // 6. Tambah buku sukses dengan sampul valid (< 2MB, JPG) (201)
        $validCover = UploadedFile::fake()->create('sampul_laravel.jpg', 500, 'image/jpeg');
        $createBook = $this->postJson('/api/books', [
            'judul' => 'Pemrograman Web Modern dengan Laravel',
            'penulis' => 'Fadli Sugiardi',
            'penerbit' => 'Informatika',
            'tahun_terbit' => 2024,
            'stok' => 10,
            'cover' => $validCover,
        ]);

        $createBook->assertStatus(201)
            ->assertJsonPath('judul', 'Pemrograman Web Modern dengan Laravel')
            ->assertJsonPath('cover_name', 'sampul_laravel.jpg');

        $bookId = $createBook->json('id');
        $this->assertNotNull($createBook->json('cover_url'));

        // 7. Endpoint publik cover buku (200)
        $coverResponse = $this->get("/api/books/{$bookId}/cover");
        $coverResponse->assertStatus(200);

        // 8. Update buku (PATCH)
        $updateBook = $this->patchJson("/api/books/{$bookId}", [
            'judul' => 'Pemrograman Web Modern dengan Laravel (Edisi 2)',
            'stok' => 12,
        ]);
        $updateBook->assertStatus(200)
            ->assertJsonPath('judul', 'Pemrograman Web Modern dengan Laravel (Edisi 2)')
            ->assertJsonPath('stok', 12);

        // 9. Hapus buku (DELETE)
        $deleteBook = $this->deleteJson("/api/books/{$bookId}");
        $deleteBook->assertStatus(200)
            ->assertJson(['message' => 'Buku berhasil dihapus']);

        // Buku sekarang 404
        $this->getJson("/api/books/{$bookId}")->assertStatus(404);
    }

    public function test_loans_crud_and_ownership_authorization(): void
    {
        $user1 = User::factory()->create(['name' => 'Budi Santoso']);
        $user2 = User::factory()->create(['name' => 'Andi Pratama']);

        $book = Book::create([
            'judul' => 'Struktur Data & Algoritma',
            'penulis' => 'Rinaldi Munir',
            'penerbit' => 'Informatika Bandung',
            'tahun_terbit' => 2021,
            'stok' => 1,
        ]);

        // 1. Peminjaman tanpa login ditolak (401)
        $this->postJson('/api/loans', ['book_id' => $book->id])->assertStatus(401);

        // 2. User 1 meminjam buku (Stok berkurang dari 1 jadi 0)
        Sanctum::actingAs($user1);
        $loanResponse = $this->postJson('/api/loans', [
            'book_id' => $book->id,
        ]);
        $loanResponse->assertStatus(201)
            ->assertJsonPath('status', 'Dipinjam')
            ->assertJsonPath('book_id', $book->id);

        $loanId = $loanResponse->json('id');
        $this->assertEquals(0, $book->fresh()->stok);

        // 3. User 2 mencoba pinjam buku yang sama saat stok 0 (422)
        Sanctum::actingAs($user2);
        $emptyStockLoan = $this->postJson('/api/loans', [
            'book_id' => $book->id,
        ]);
        $emptyStockLoan->assertStatus(422)
            ->assertJson(['message' => 'Stok buku ini sedang habis.']);

        // 4. User 2 mencoba melihat peminjaman milik User 1 (403 Forbidden)
        $this->getJson("/api/loans/{$loanId}")->assertStatus(403);

        // 5. User 2 mencoba mengubah status peminjaman milik User 1 (403 Forbidden)
        $this->patchJson("/api/loans/{$loanId}", [
            'status' => 'Dikembalikan',
        ])->assertStatus(403);

        // 6. User 2 mencoba menghapus peminjaman milik User 1 (403 Forbidden)
        $this->deleteJson("/api/loans/{$loanId}")->assertStatus(403);

        // 7. User 1 (pemilik) mengembalikan buku -> stok bertambah kembali jadi 1
        Sanctum::actingAs($user1);
        $returnResponse = $this->patchJson("/api/loans/{$loanId}", [
            'status' => 'Dikembalikan',
        ]);
        $returnResponse->assertStatus(200)
            ->assertJsonPath('status', 'Dikembalikan');
        $this->assertEquals(1, $book->fresh()->stok);

        // 8. User 1 menghapus data peminjaman miliknya
        $deleteLoan = $this->deleteJson("/api/loans/{$loanId}");
        $deleteLoan->assertStatus(200)
            ->assertJson(['message' => 'Peminjaman berhasil dihapus']);
    }

    public function test_logout(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $logout = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/auth/logout');

        $logout->assertStatus(200)
            ->assertJson(['message' => 'Logout berhasil']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
