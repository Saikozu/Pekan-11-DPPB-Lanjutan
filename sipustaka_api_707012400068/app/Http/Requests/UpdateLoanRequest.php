<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'required', 'in:Dipinjam,Dikembalikan'],
            'tanggal_kembali' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => 'Status peminjaman harus Dipinjam atau Dikembalikan.',
            'tanggal_kembali.date' => 'Format tanggal kembali tidak valid.',
        ];
    }
}
