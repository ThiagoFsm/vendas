<?php

namespace App\Http\Requests;

use App\Models\Sabor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaborRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('descricao') && is_string($this->descricao)) {
            $this->merge([
                'descricao' => trim($this->descricao),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'descricao' => 'required|string|max:120',
            'ativo' => 'sometimes|boolean',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $saborRota = $this->route('sabor');
            $ignorarId = $saborRota instanceof Sabor ? $saborRota->id : (is_numeric($saborRota) ? (int) $saborRota : null);
            $descricao = mb_strtolower(trim((string) $this->input('descricao')));

            $jaExiste = Sabor::query()
                ->whereRaw('LOWER(TRIM(descricao)) = ?', [$descricao])
                ->when($ignorarId !== null, fn ($query) => $query->where('id', '!=', $ignorarId))
                ->exists();

            if ($jaExiste) {
                $validator->errors()->add('descricao', 'Já existe um sabor cadastrado com esta descrição.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'descricao.required' => 'A descrição do sabor é obrigatória.',
            'descricao.string' => 'A descrição do sabor deve ser um texto válido.',
            'descricao.max' => 'A descrição do sabor não pode ter mais de 120 caracteres.',
        ];
    }
}
