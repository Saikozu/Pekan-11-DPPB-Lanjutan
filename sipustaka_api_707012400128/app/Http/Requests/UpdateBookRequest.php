<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'judul' => ['sometimes', 'required', 'string', 'max:255'],
            'penulis' => ['sometimes', 'required', 'string', 'max:255'],
            'penerbit' => ['sometimes', 'required', 'string', 'max:255'],
            'tahun_terbit' => ['sometimes', 'required', 'integer', 'min:1000', 'max:' . (date('Y') + 1)],
            'stok' => ['sometimes', 'required', 'integer', 'min:0'],
            'cover' => ['nullable', 'file', 'max:2048', 'mimes:jpg,jpeg,png'],
            'remove_cover' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'judul.required' => 'Judul buku tidak boleh kosong.',
            'penulis.required' => 'Penulis buku tidak boleh kosong.',
            'penerbit.required' => 'Penerbit buku tidak boleh kosong.',
            'tahun_terbit.integer' => 'Tahun terbit harus berupa angka.',
            'stok.integer' => 'Stok harus berupa bilangan bulat.',
            'stok.min' => 'Stok tidak boleh negatif.',
            'cover.max' => 'Ukuran file sampul maksimal 2 MB.',
            'cover.mimes' => 'Format file sampul harus berupa JPG, JPEG, atau PNG.',
            'cover.file' => 'Sampul harus berupa file hasil upload.',
        ];
    }
}
