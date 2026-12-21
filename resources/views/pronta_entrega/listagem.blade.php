<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">Pronta Entrega</h2>
            <p class="page-subtitle">Itens já produzidos disponíveis para venda imediata</p>
        </div>
        <button type="button" class="btn-confirmar" @click.prevent="abrirModalCriar">
            <i class="bi bi-plus-lg"></i> Novo Item
        </button>
    </div>

    <div class="card card-custom">
        <!-- Barra de Filtros e Busca -->
        <div class="vendas-filter-bar">
            <div class="vendas-filter-group">
                <div class="position-relative" style="width: 360px; max-width: 100%; flex-shrink: 0;">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input
                        type="text"
                        class="form-control vendas-input ps-5 pe-5"
                        placeholder="Buscar por tipo, sabor, tamanho ou pedido..."
                        v-model="termoPesquisa"
                    >
                    <button
                        v-if="termoPesquisa"
                        type="button"
                        class="btn btn-sm btn-link position-absolute top-50 end-0 translate-middle-y text-muted text-decoration-none me-2"
                        @click="termoPesquisa = ''"
                        title="Limpar busca"
                    >
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <div style="width: 225px; max-width: 100%; flex-shrink: 0;">
                    <select class="form-select vendas-select" v-model="filtroTipo">
                        <option value="">Todos os Tipos</option>
                        <option v-for="tipo in tiposDisponiveisFiltro" :key="tipo.id" :value="tipo.id">
                            @{{ tipo.descricao }}
                        </option>
                    </select>
                </div>

                <div style="width: 210px; max-width: 100%; flex-shrink: 0;">
                    <select class="form-select vendas-select" v-model="filtroOrigem">
                        <option value="">Todas as Origens</option>
                        <option value="pedido">De Pedido</option>
                        <option value="manual">Manual</option>
                    </select>
                </div>

                <button
                    v-if="hasFiltrosAtivos"
                    type="button"
                    class="vendas-btn-limpar"
                    @click="limparFiltros"
                    title="Limpar todos os filtros"
                >
                    <i class="bi bi-x-circle"></i>
                    <span>Limpar</span>
                </button>
            </div>

            <div class="text-muted small d-flex align-items-center gap-3">
                <span>Total: <strong>@{{ itensFiltrados.length }}</strong> de <strong>@{{ itens.length }}</strong> registro(s)</span>
                <span>Unidades: <strong class="text-dark">@{{ totalUnidadesFiltradas }}</strong></span>
            </div>
        </div>

        <!-- Tabela de Itens à Pronta Entrega -->
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle table-bordered-custom vendas-table-fixed pronta-entrega-table-fixed mb-0">
                    <thead>
                    <tr class="text-center">
                        <th style="width: 15%;">Tipo de Produto</th>
                        <th class="text-start" style="width: 23%;">Sabor</th>
                        <th style="width: 10%;">Tamanho</th>
                        <th style="width: 11%;">Valor Unit.</th>
                        <th style="width: 7%;">Qtd</th>
                        <th style="width: 13%;">Origem</th>
                        <th style="width: 21%;">Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr v-if="carregando">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span>
                            <span>Carregando itens à pronta entrega...</span>
                        </td>
                    </tr>
                    <tr v-else-if="!itens || itens.length === 0">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span>Nenhum item à pronta entrega no momento.</span>
                        </td>
                    </tr>
                    <tr v-else-if="itensFiltrados.length === 0">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span v-if="termoPesquisa">Nenhum item encontrado para "<strong>@{{ termoPesquisa }}</strong>".</span>
                            <span v-else>Nenhum item encontrado com os filtros selecionados.</span>
                        </td>
                    </tr>
                    <template v-else>
                        <tr v-for="item in itensFiltrados" :key="item.id" class="text-center">
                            <td>
                                @{{ item.produto && item.produto.tipo_produto ? item.produto.tipo_produto.descricao : '-' }}
                            </td>
                            <td class="text-start">
                                <span>@{{ item.produto && item.produto.sabor ? item.produto.sabor.descricao : '-' }}</span>
                                <span
                                    v-if="item.produto && item.produto.ativo === false"
                                    class="badge-vendas badge-vendas-neutral badge-vendas-sm ms-2"
                                    title="Este produto está inativo no catálogo e não aparecerá em Novo Pedido"
                                >
                                    Produto inativo
                                </span>
                            </td>
                            <td>
                                @{{ item.produto && item.produto.tamanho ? item.produto.tamanho.descricao : '-' }}
                            </td>
                            <td class="fw-bold text-success">
                                @{{ item.produto ? formatarValor(item.produto.valor_produto) : '-' }}
                            </td>
                            <td class="fw-bold text-dark">
                                @{{ item.quantidade }}
                            </td>
                            <td>
                                <span v-if="item.pedido_origem_id" class="badge-vendas badge-vendas-info">
                                    <i class="bi bi-receipt"></i> Pedido #@{{ item.pedido_origem_id }}
                                </span>
                                <span v-else class="badge-vendas badge-vendas-neutral">
                                    <i class="bi bi-pencil"></i> Manual
                                </span>
                            </td>
                            <td>
                                <div class="d-flex justify-content-center gap-2">
                                    <button
                                        type="button"
                                        class="btn-action btn-action-edit"
                                        @click.prevent="abrirModalEditar(item)"
                                        title="Editar item à pronta entrega"
                                    >
                                        <i class="bi bi-pencil-square"></i> Editar
                                    </button>
                                    <button
                                        type="button"
                                        class="btn-action btn-action-delete"
                                        @click.prevent="excluirItem(item)"
                                        title="Excluir item da pronta entrega"
                                    >
                                        <i class="bi bi-trash3"></i> Excluir
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @include('pronta_entrega.partials.modalProntaEntrega')
</div>
