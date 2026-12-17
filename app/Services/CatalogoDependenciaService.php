<?php

namespace App\Services;

use App\Models\Sabor;
use App\Models\Tamanho;
use App\Models\TipoProduto;

class CatalogoDependenciaService
{
    /**
     * Lista as dependências (Tipo de Produto, Sabor, Tamanho) que estejam inativas
     * para a combinação informada, considerando eventuais sobrescritas de status.
     *
     * @param array{
     *     tipo_produto?: array<int, bool>,
     *     sabor?: array<int, bool>,
     *     tamanho?: array<int, bool>
     * } $overrides
     * @return array<int, array{chave: string, rotulo: string, id: int, descricao: string}>
     */
    public function listarDependenciasInativasPorIds(
        int $tipoProdutoId,
        int $saborId,
        int $tamanhoId,
        array $overrides = []
    ): array {
        $inativas = [];

        $tipoProduto = TipoProduto::query()->find($tipoProdutoId);
        if ($tipoProduto !== null) {
            $ativo = $overrides['tipo_produto'][$tipoProdutoId] ?? (bool) $tipoProduto->ativo;
            if (!$ativo) {
                $inativas[] = [
                    'chave' => 'tipo_produto',
                    'rotulo' => 'Tipo de Produto',
                    'id' => (int) $tipoProduto->id,
                    'descricao' => (string) $tipoProduto->descricao,
                ];
            }
        }

        $sabor = Sabor::query()->find($saborId);
        if ($sabor !== null) {
            $ativo = $overrides['sabor'][$saborId] ?? (bool) $sabor->ativo;
            if (!$ativo) {
                $inativas[] = [
                    'chave' => 'sabor',
                    'rotulo' => 'Sabor',
                    'id' => (int) $sabor->id,
                    'descricao' => (string) $sabor->descricao,
                ];
            }
        }

        $tamanho = Tamanho::query()->find($tamanhoId);
        if ($tamanho !== null) {
            $ativo = $overrides['tamanho'][$tamanhoId] ?? (bool) $tamanho->ativo;
            if (!$ativo) {
                $inativas[] = [
                    'chave' => 'tamanho',
                    'rotulo' => 'Tamanho',
                    'id' => (int) $tamanho->id,
                    'descricao' => (string) $tamanho->descricao,
                ];
            }
        }

        return $inativas;
    }

    /**
     * Ativa especificamente as dependências listadas (efeito cascata reversa do produto até as composições).
     *
     * @param array<int, array{chave: string, rotulo: string, id: int, descricao: string}> $dependencias
     * @return array{tipo_produtos: int, sabores: int, tamanhos: int}
     */
    public function ativarDependencias(array $dependencias): array
    {
        $tipoIds = [];
        $saborIds = [];
        $tamanhoIds = [];

        foreach ($dependencias as $dep) {
            $id = (int) $dep['id'];

            if ($dep['chave'] === 'tipo_produto') {
                $tipoIds[] = $id;
            } elseif ($dep['chave'] === 'sabor') {
                $saborIds[] = $id;
            } elseif ($dep['chave'] === 'tamanho') {
                $tamanhoIds[] = $id;
            }
        }

        $tipoIds = array_values(array_unique($tipoIds));
        $saborIds = array_values(array_unique($saborIds));
        $tamanhoIds = array_values(array_unique($tamanhoIds));

        $tiposAtivados = $tipoIds !== []
            ? TipoProduto::query()->whereIn('id', $tipoIds)->where('ativo', false)->update(['ativo' => true])
            : 0;

        $saboresAtivados = $saborIds !== []
            ? Sabor::query()->whereIn('id', $saborIds)->where('ativo', false)->update(['ativo' => true])
            : 0;

        $tamanhosAtivados = $tamanhoIds !== []
            ? Tamanho::query()->whereIn('id', $tamanhoIds)->where('ativo', false)->update(['ativo' => true])
            : 0;

        return [
            'tipo_produtos' => $tiposAtivados,
            'sabores' => $saboresAtivados,
            'tamanhos' => $tamanhosAtivados,
        ];
    }

    /**
     * Monta resumo legível das dependências ativadas em cascata.
     *
     * @param array{tipo_produtos: int, sabores: int, tamanhos: int} $contagem
     */
    public function formatarResumoAtivacao(array $contagem): string
    {
        $partes = [];

        if ($contagem['tipo_produtos'] > 0) {
            $partes[] = $contagem['tipo_produtos'] === 1
                ? '1 tipo de produto'
                : "{$contagem['tipo_produtos']} tipos de produto";
        }

        if ($contagem['sabores'] > 0) {
            $partes[] = $contagem['sabores'] === 1
                ? '1 sabor'
                : "{$contagem['sabores']} sabores";
        }

        if ($contagem['tamanhos'] > 0) {
            $partes[] = $contagem['tamanhos'] === 1
                ? '1 tamanho'
                : "{$contagem['tamanhos']} tamanhos";
        }

        if ($partes === []) {
            return '';
        }

        if (count($partes) === 1) {
            return $partes[0];
        }

        $ultimo = array_pop($partes);

        return implode(', ', $partes) . ' e ' . $ultimo;
    }
}
