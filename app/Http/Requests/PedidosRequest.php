<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PedidosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->route('pedidoId')) {
            $this->merge([
                'pedidoId' => $this->route('pedidoId'),
            ]);
        }

        if (!$this->filled('pedidoId') && !$this->has('cliente') && session()->has('cliente_pendente_pedido')) {
            $this->merge([
                'cliente' => session('cliente_pendente_pedido'),
            ]);
        }

        if ($this->has('valor_antecipado')) {
            $valorBruto = $this->input('valor_antecipado');
            if ($valorBruto === null || (is_string($valorBruto) && trim($valorBruto) === '')) {
                $this->merge([
                    'valor_antecipado' => 0.0,
                ]);
            } else {
                $valorAntecipado = $this->normalizarValorMonetario($valorBruto);
                if ($valorAntecipado !== null) {
                    $this->merge([
                        'valor_antecipado' => $valorAntecipado,
                    ]);
                }
            }
        }

        if ($this->has('valor_total')) {
            $valorTotal = $this->normalizarValorMonetario($this->input('valor_total'));
            if ($valorTotal !== null) {
                $this->merge([
                    'valor_total' => $valorTotal,
                ]);
            }
        }

        $itensPedido = $this->input('pedido');
        if (is_array($itensPedido)) {
            $itensNormalizados = [];
            foreach ($itensPedido as $indice => $item) {
                if (is_array($item) && array_key_exists('valor_unitario', $item)) {
                    $valorBruto = $item['valor_unitario'];
                    if ($valorBruto === null || (is_string($valorBruto) && trim($valorBruto) === '')) {
                        $item['valor_unitario'] = null;
                    } else {
                        $valorNormalizado = $this->normalizarValorMonetario($valorBruto);
                        if ($valorNormalizado !== null) {
                            $item['valor_unitario'] = $valorNormalizado;
                        }
                    }
                }
                $itensNormalizados[$indice] = $item;
            }

            $this->merge([
                'pedido' => $itensNormalizados,
            ]);
        }

        $entregaRetirada = $this->input('entrega_retirada');
        if (is_array($entregaRetirada)) {
            foreach (['data', 'periodo', 'horas', 'bairro', 'bairro_id', 'rua', 'numero', 'entregador_id', 'origem'] as $campo) {
                if (array_key_exists($campo, $entregaRetirada) && $entregaRetirada[$campo] === '') {
                    $entregaRetirada[$campo] = null;
                }
            }

            if (array_key_exists('valor_uber', $entregaRetirada)) {
                $uberBruto = $entregaRetirada['valor_uber'];
                if ($uberBruto === null || (is_string($uberBruto) && trim($uberBruto) === '')) {
                    $entregaRetirada['valor_uber'] = null;
                } else {
                    $uberNormalizado = $this->normalizarValorMonetario($uberBruto);
                    if ($uberNormalizado !== null) {
                        $entregaRetirada['valor_uber'] = $uberNormalizado;
                    }
                }
            }

            $this->merge([
                'entrega_retirada' => $entregaRetirada,
            ]);

            if (!$this->filled('tipo_entrega_retirada')) {
                $tipoInferido = $this->inferirTipoEntregaRetirada($entregaRetirada);
                if ($tipoInferido !== null) {
                    $this->merge([
                        'tipo_entrega_retirada' => $tipoInferido,
                    ]);
                }
            }
        }
    }

    public function rules(): array
    {
        return [
            'pedidoId' => 'sometimes|nullable|integer|exists:pedidos,id',

            'cliente' => 'required_without:pedidoId|array',
            'cliente.id' => 'sometimes|nullable|integer|exists:clientes,id',
            'cliente.nome' => $this->filled('pedidoId')
                ? 'sometimes|required|string|max:255'
                : 'required_without_all:pedidoId,cliente.id|nullable|string|max:255',
            'cliente.vendedor_id' => 'required_without_all:pedidoId,cliente.id|nullable|integer|exists:vendedores,id',

            'pedido' => 'required|array|min:1',
            'pedido.*.pivot_id' => 'sometimes|nullable|integer',
            'pedido.*.origem_pivot_id' => 'sometimes|nullable|integer',
            'pedido.*.produto_id' => 'required|integer|exists:produtos,id',
            'pedido.*.produto' => 'sometimes|nullable|string',
            'pedido.*.sabor' => 'sometimes|nullable|string',
            'pedido.*.tamanho' => 'sometimes|nullable|string',
            'pedido.*.quantidade' => 'required|integer|min:1|max:99999',
            'pedido.*.valor' => 'sometimes|numeric|min:0',
            'pedido.*.valor_unitario' => $this->filled('pedidoId')
                ? 'sometimes|nullable|numeric|gt:0|max:999999.99'
                : 'sometimes|nullable|numeric|min:0',
            'pedido.*.produzido' => 'sometimes|boolean',
            'pedido.*.pronta_entrega' => 'sometimes|boolean',

            'tipo_entrega_retirada' => 'required|in:uber,retirada,entrega',
            'entrega_retirada' => 'required|array',
            'entrega_retirada.data' => 'sometimes|nullable|date',
            'entrega_retirada.periodo' => 'sometimes|nullable|string|in:Manhã,Tarde,Noite',
            'entrega_retirada.horas' => 'sometimes|nullable|date_format:H:i',
            'entrega_retirada.realizada' => 'sometimes|nullable|boolean',

            // retirada
            'entrega_retirada.bairro' => 'required_if:tipo_entrega_retirada,retirada|nullable|string|in:Jacy,Tiradentes',

            // endereço (bairro obrigatório para uber; rua, número e valor_uber opcionais)
            'entrega_retirada.bairro_id' => 'required_if:tipo_entrega_retirada,uber|nullable|integer|exists:bairros,id',
            'entrega_retirada.rua' => 'sometimes|nullable|string|max:255',
            'entrega_retirada.numero' => 'sometimes|nullable|string|max:50',
            'entrega_retirada.valor_uber' => 'sometimes|nullable|numeric|min:0|max:999999.99',

            // entrega
            'entrega_retirada.entregador_id' => 'required_if:tipo_entrega_retirada,entrega|nullable|integer|exists:vendedores,id',

            // origem (obrigatório para uber e entrega)
            'entrega_retirada.origem' => 'required_if:tipo_entrega_retirada,uber,entrega|nullable|string|in:Jacy,Tiradentes',

            'valor_antecipado' => 'sometimes|nullable|numeric|min:0|max:999999.99',
            'valor_total' => 'sometimes|numeric|min:0|max:999999.99',
        ];
    }

    public function messages(): array
    {
        return [
            'pedidoId.exists' => 'O pedido informado não foi encontrado no sistema.',

            'cliente.required_without' => 'É obrigatório informar um cliente para o pedido.',
            'cliente.id.exists' => 'O cliente informado não foi encontrado.',
            'cliente.nome.required' => 'O nome do cliente é obrigatório.',
            'cliente.nome.required_without_all' => 'O nome do cliente é obrigatório.',
            'cliente.nome.max' => 'O nome do cliente não pode ultrapassar 255 caracteres.',
            'cliente.vendedor_id.required_without_all' => 'O vendedor associado ao cliente é obrigatório.',
            'cliente.vendedor_id.exists' => 'O vendedor associado ao cliente não foi encontrado.',

            'pedido.required' => 'Adicione pelo menos um item ao pedido.',
            'pedido.min' => 'Adicione pelo menos um item ao pedido.',
            'pedido.*.produto_id.required' => 'O produto do item é obrigatório.',
            'pedido.*.produto_id.exists' => 'O produto informado não existe no catálogo.',
            'pedido.*.quantidade.required' => 'A quantidade do item é obrigatória.',
            'pedido.*.quantidade.integer' => 'A quantidade deve ser um número inteiro.',
            'pedido.*.quantidade.min' => 'A quantidade informada deve ser pelo menos 1.',
            'pedido.*.valor_unitario.numeric' => 'O valor unitário do item deve ser numérico.',
            'pedido.*.valor_unitario.gt' => 'O valor unitário do item deve ser maior que zero.',
            'pedido.*.valor_unitario.max' => 'O valor unitário do item não pode ultrapassar R$ 999.999,99.',

            'tipo_entrega_retirada.required' => 'Selecione a modalidade de entrega ou retirada (Uber, Retirada ou Entrega).',
            'tipo_entrega_retirada.in' => 'A modalidade de entrega ou retirada selecionada é inválida.',
            'entrega_retirada.required' => 'Informe os dados de entrega ou retirada.',
            'entrega_retirada.data.date' => 'A data informada é inválida.',
            'entrega_retirada.periodo.in' => 'O período deve ser Manhã, Tarde ou Noite.',
            'entrega_retirada.horas.date_format' => 'O horário informado deve estar no formato HH:MM.',

            'entrega_retirada.bairro.required_if' => 'Selecione o bairro da retirada.',
            'entrega_retirada.bairro.in' => 'O local da retirada deve ser Jacy ou Tiradentes.',
            'entrega_retirada.bairro_id.required_if' => 'Selecione o bairro da entrega.',
            'entrega_retirada.bairro_id.exists' => 'O bairro informado não foi encontrado.',
            'entrega_retirada.rua.required_if' => 'Informe a rua da entrega.',
            'entrega_retirada.numero.required_if' => 'Informe o número do endereço da entrega.',
            'entrega_retirada.valor_uber.numeric' => 'O valor do Uber deve ser numérico.',
            'entrega_retirada.valor_uber.min' => 'O valor do Uber não pode ser negativo.',
            'entrega_retirada.entregador_id.required_if' => 'Selecione o entregador responsável.',
            'entrega_retirada.entregador_id.exists' => 'O entregador informado não foi encontrado.',
            'entrega_retirada.origem.required_if' => 'Selecione o local de saída (Jacy ou Tiradentes).',
            'entrega_retirada.origem.in' => 'O local de saída deve ser Jacy ou Tiradentes.',

            'valor_antecipado.numeric' => 'O valor antecipado deve ser numérico.',
            'valor_antecipado.min' => 'O valor antecipado não pode ser negativo.',
        ];
    }

    private function normalizarValorMonetario(mixed $valor): ?float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }

        if (!is_string($valor)) {
            return null;
        }

        $limpo = trim(str_replace(['R$', ' '], '', $valor));
        if ($limpo === '') {
            return null;
        }

        if (str_contains($limpo, ',')) {
            $limpo = str_replace('.', '', $limpo);
            $limpo = str_replace(',', '.', $limpo);
        }

        return is_numeric($limpo) ? (float) $limpo : null;
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function inferirTipoEntregaRetirada(array $dados): ?string
    {
        if (!empty($dados['entregador_id'])) {
            return 'entrega';
        }

        if (!empty($dados['bairro_id']) || !empty($dados['rua']) || !empty($dados['numero']) || isset($dados['valor_uber'])) {
            return 'uber';
        }

        if (!empty($dados['bairro'])) {
            return 'retirada';
        }

        return null;
    }
}
