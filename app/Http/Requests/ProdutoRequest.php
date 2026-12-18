<?php

namespace App\Http\Requests;

use App\Models\Produto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProdutoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('valor_produto') && is_string($this->valor_produto)) {
            $limpo = trim(str_replace(['R$', ' ', "\xC2\xA0"], '', $this->valor_produto));
            if (str_contains($limpo, ',')) {
                $limpo = str_replace('.', '', $limpo);
                $limpo = str_replace(',', '.', $limpo);
            }

            $this->merge([
                'valor_produto' => is_numeric($limpo) ? (float) $limpo : $this->valor_produto,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'tipo_produto_id' => 'required|integer|exists:tipo_produtos,id',
            'sabor_id' => 'required|integer|exists:sabores,id',
            'tamanho_id' => 'required|integer|exists:tamanhos,id',
            'valor_produto' => 'required|numeric|min:0|max:999999.99',
            'ativo' => 'sometimes|boolean',
            'ativar_dependencias' => 'sometimes|boolean',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $produtoRota = $this->route('produto');
            $ignorarId = $produtoRota instanceof Produto ? $produtoRota->id : (is_numeric($produtoRota) ? (int) $produtoRota : null);

            $jaExiste = Produto::query()
                ->where('tipo_produto_id', (int) $this->input('tipo_produto_id'))
                ->where('sabor_id', (int) $this->input('sabor_id'))
                ->where('tamanho_id', (int) $this->input('tamanho_id'))
                ->when($ignorarId !== null, fn ($query) => $query->where('id', '!=', $ignorarId))
                ->exists();

            if ($jaExiste) {
                $validator->errors()->add(
                    'tipo_produto_id',
                    'Já existe um produto cadastrado com esta combinação de tipo, sabor e tamanho.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'tipo_produto_id.required' => 'O tipo de produto é obrigatório.',
            'tipo_produto_id.exists' => 'O tipo de produto selecionado é inválido.',
            'sabor_id.required' => 'O sabor é obrigatório.',
            'sabor_id.exists' => 'O sabor selecionado é inválido.',
            'tamanho_id.required' => 'O tamanho é obrigatório.',
            'tamanho_id.exists' => 'O tamanho selecionado é inválido.',
            'valor_produto.required' => 'O valor do produto é obrigatório.',
            'valor_produto.numeric' => 'O valor do produto deve ser um número válido.',
            'valor_produto.min' => 'O valor do produto não pode ser negativo.',
            'valor_produto.max' => 'O valor do produto não pode ultrapassar R$ 999.999,99.',
        ];
    }
}
