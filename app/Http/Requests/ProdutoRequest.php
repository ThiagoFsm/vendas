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
            $valorNormalizado = $this->normalizarValorMonetario($this->valor_produto);
            $this->merge([
                'valor_produto' => $valorNormalizado !== null ? $valorNormalizado : $this->valor_produto,
            ]);
        }

        $valoresPorTamanho = $this->input('valores_por_tamanho');
        if (is_array($valoresPorTamanho)) {
            $normalizados = [];
            foreach ($valoresPorTamanho as $tamanhoId => $valor) {
                if (is_string($valor)) {
                    $valorNormalizado = $this->normalizarValorMonetario($valor);
                    $normalizados[$tamanhoId] = $valorNormalizado !== null ? $valorNormalizado : $valor;
                } else {
                    $normalizados[$tamanhoId] = $valor;
                }
            }

            $this->merge([
                'valores_por_tamanho' => $normalizados,
            ]);
        }
    }

    public function rules(): array
    {
        $todosTamanhos = $this->boolean('todos_tamanhos') && $this->route('produto') === null;

        if ($todosTamanhos) {
            return [
                'tipo_produto_id' => 'required|integer|exists:tipo_produtos,id',
                'sabor_id' => 'required|integer|exists:sabores,id',
                'todos_tamanhos' => 'sometimes|boolean',
                'valores_por_tamanho' => 'required|array|min:1',
                'valores_por_tamanho.*' => 'required|numeric|min:0|max:999999.99',
                'ativo' => 'sometimes|boolean',
                'ativar_dependencias' => 'sometimes|boolean',
            ];
        }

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

            if ($this->boolean('todos_tamanhos') && $this->route('produto') === null) {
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
            'valores_por_tamanho.required' => 'Informe o valor para os tamanhos selecionados.',
            'valores_por_tamanho.array' => 'Os valores por tamanho informados são inválidos.',
            'valores_por_tamanho.min' => 'Informe o valor para pelo menos um tamanho.',
            'valores_por_tamanho.*.required' => 'O valor do produto é obrigatório para todos os tamanhos.',
            'valores_por_tamanho.*.numeric' => 'O valor do produto deve ser um número válido.',
            'valores_por_tamanho.*.min' => 'O valor do produto não pode ser negativo.',
            'valores_por_tamanho.*.max' => 'O valor do produto não pode ultrapassar R$ 999.999,99.',
        ];
    }

    private function normalizarValorMonetario(string $valor): ?float
    {
        $limpo = trim(str_replace(['R$', ' ', "\xC2\xA0"], '', $valor));
        if ($limpo === '') {
            return null;
        }

        if (str_contains($limpo, ',')) {
            $limpo = str_replace('.', '', $limpo);
            $limpo = str_replace(',', '.', $limpo);
        }

        return is_numeric($limpo) ? (float) $limpo : null;
    }
}
