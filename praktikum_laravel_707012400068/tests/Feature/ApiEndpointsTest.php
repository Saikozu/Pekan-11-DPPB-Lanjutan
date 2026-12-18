<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_registration_and_validation(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Fadli Sugiardi',
            'email' => 'fadli@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'message' => 'Registrasi berhasil',
                'user' => [
                    'name' => 'Fadli Sugiardi',
                    'email' => 'fadli@example.com',
                ],
            ]);

        // Duplicate registration check
        $duplicateResponse = $this->postJson('/api/auth/register', [
            'name' => 'Fadli Sugiardi 2',
            'email' => 'fadli@example.com',
            'password' => 'password123',
        ]);

        $duplicateResponse->assertStatus(409)
            ->assertJson([
                'message' => 'Email sudah terdaftar',
            ]);
    }

    public function test_user_login(): void
    {
        $user = User::factory()->create([
            'email' => 'budi@example.com',
            'password' => bcrypt('praktikum123'),
        ]);

        $invalidResponse = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'wrongpassword',
        ]);

        $invalidResponse->assertStatus(401)
            ->assertJson([
                'message' => 'Email atau password salah',
            ]);

        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'praktikum123',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'token_type',
                'access_token',
                'user' => ['id', 'name', 'email'],
            ]);
    }

    public function test_protected_routes_and_ownership(): void
    {
        Storage::fake('local');

        // 1. POST /api/posts without token (401)
        $unauthPost = $this->postJson('/api/posts', [
            'title' => 'Tanpa Token',
            'content' => 'Isi',
        ]);
        $unauthPost->assertStatus(401);

        // 2. Create users Budi & Andi
        $budi = User::factory()->create(['name' => 'Budi Santoso', 'email' => 'budi@example.com']);
        $andi = User::factory()->create(['name' => 'Andi Pratama', 'email' => 'andi@example.com']);

        // 3. Post created by Budi
        Sanctum::actingAs($budi);

        $file = UploadedFile::fake()->create('2.jpg', 100, 'image/jpeg');
        $createPost = $this->postJson('/api/posts', [
            'title' => 'Artikel Budi',
            'content' => 'Isi artikel milik Budi.',
            'file' => $file,
        ]);

        $createPost->assertStatus(201)
            ->assertJsonPath('title', 'Artikel Budi')
            ->assertJsonPath('file_name', '2.jpg');

        $postId = $createPost->json('id');
        $this->assertEquals($budi->id, $createPost->json('user_id'));

        // 4. Public routes
        $indexResponse = $this->getJson('/api/posts');
        $indexResponse->assertStatus(200);

        $showResponse = $this->getJson('/api/posts/' . $postId);
        $showResponse->assertStatus(200)
            ->assertJsonPath('title', 'Artikel Budi');

        $fileResponse = $this->get('/api/posts/' . $postId . '/file');
        $fileResponse->assertStatus(200);

        // 5. Andi tries to update Budi's post (403 Forbidden)
        Sanctum::actingAs($andi);
        $unauthorizedUpdate = $this->patchJson('/api/posts/' . $postId, [
            'title' => 'Diubah oleh Andi',
        ]);
        $unauthorizedUpdate->assertStatus(403);

        // 6. Andi tries to delete Budi's post (403 Forbidden)
        $unauthorizedDelete = $this->deleteJson('/api/posts/' . $postId);
        $unauthorizedDelete->assertStatus(403);

        // 7. Budi updates own post
        Sanctum::actingAs($budi);
        $authorizedUpdate = $this->patchJson('/api/posts/' . $postId, [
            'title' => 'Judul Diubah oleh Budi',
        ]);
        $authorizedUpdate->assertStatus(200)
            ->assertJsonPath('title', 'Judul Diubah oleh Budi');

        // 8. Budi deletes own post
        $authorizedDelete = $this->deleteJson('/api/posts/' . $postId);
        $authorizedDelete->assertStatus(200)
            ->assertJson(['message' => 'Post berhasil dihapus']);

        // 9. Post is now 404
        $notFound = $this->getJson('/api/posts/' . $postId);
        $notFound->assertStatus(404);
    }

    public function test_logout_invalidates_token(): void
    {
        $user = User::factory()->create([
            'email' => 'logout@example.com',
            'password' => bcrypt('praktikum123'),
        ]);

        // Login to get real token
        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'logout@example.com',
            'password' => 'praktikum123',
        ]);
        $token = $loginResponse->json('access_token');

        // Access me with token
        $me = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/auth/me');
        $me->assertStatus(200)
            ->assertJsonPath('email', 'logout@example.com');

        // Logout
        $logout = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/auth/logout');
        $logout->assertStatus(200)
            ->assertJson(['message' => 'Logout berhasil']);

        // Verify token deleted from DB
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
