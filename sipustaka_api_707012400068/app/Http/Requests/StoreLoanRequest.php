<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'tanggal_pinjam' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'book_id.required' => 'Buku yang dipinjam wajib dipilih.',
            'book_id.exists' => 'Buku tidak ditemukan di katalog.',
            'tanggal_pinjam.date' => 'Format tanggal pinjam tidak valid.',
        ];
    }
}
