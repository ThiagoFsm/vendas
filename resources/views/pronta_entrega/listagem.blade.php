<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Pronta Entrega</h3>
            <h5 class="text-muted">Itens já produzidos disponíveis para venda imediata</h5>
        </div>
        <button class="btn btn-confirmar" style="border-radius: 8px;" @click.prevent="abrirModalCriar">
            <i class="bi bi-plus-lg me-1"></i> Novo Item
        </button>
    </div>

    <div class="card card-custom">
        <!-- Barra de Filtros e Busca -->
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <div class="position-relative" style="width: 360px; max-width: 100%; flex-shrink: 0;">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input
                        type="text"
                        class="form-control ps-5 pe-5"
                        placeholder="Buscar por tipo, sabor, tamanho ou pedido..."
                        v-model="termoPesquisa"
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px;"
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

                <div style="width: 230px; max-width: 100%; flex-shrink: 0;">
                    <select
                        class="form-select"
                        v-model="filtroTipo"
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px;"
                    >
                        <option value="">Todos os Tipos</option>
                        <option v-for="tipo in tiposDisponiveisFiltro" :key="tipo.id" :value="tipo.id">
                            @{{ tipo.descricao }}
                        </option>
                    </select>
                </div>

                <div style="width: 210px; max-width: 100%; flex-shrink: 0;">
                    <select
                        class="form-select"
                        v-model="filtroOrigem"
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px;"
                    >
                        <option value="">Todas as Origens</option>
                        <option value="pedido">De Pedido</option>
                        <option value="manual">Manual</option>
                    </select>
                </div>

                <button
                    v-if="hasFiltrosAtivos"
                    type="button"
                    class="btn btn-outline-secondary d-flex align-items-center gap-1 text-nowrap"
                    style="border-radius: 8px; border: 1.5px solid #d1d5db; min-height: 48px; flex-shrink: 0;"
                    @click="limparFiltros"
                    title="Limpar todos os filtros"
                >
                    <i class="bi bi-x-circle"></i>
                    <span>Limpar</span>
                </button>
            </div>

            <div class="text-muted small d-flex align-items-center gap-3">
                <span>Registros: <strong>@{{ itensFiltrados.length }}</strong></span>
                <span>Unidades disponíveis: <strong class="text-dark">@{{ totalUnidadesFiltradas }}</strong></span>
            </div>
        </div>

        <!-- Tabela de Itens à Pronta Entrega -->
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle table-bordered-custom mb-0">
                    <thead>
                    <tr class="text-center">
                        <th>Tipo</th>
                        <th class="text-start">Sabor</th>
                        <th>Tamanho</th>
                        <th>Valor Unit.</th>
                        <th style="width: 110px;">Qtd</th>
                        <th>Origem</th>
                        <th style="width: 220px;">Ações</th>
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
                            <span>Nenhum item encontrado com os filtros selecionados.</span>
                        </td>
                    </tr>
                    <template v-else>
                        <tr v-for="item in itensFiltrados" :key="item.id" class="text-center">
                            <td class="fw-semibold text-dark">
                                @{{ item.produto && item.produto.tipo_produto ? item.produto.tipo_produto.descricao : '-' }}
                            </td>
                            <td class="text-start">
                                @{{ item.produto && item.produto.sabor ? item.produto.sabor.descricao : '-' }}
                            </td>
                            <td>
                                <span class="badge bg-secondary text-white px-2 py-1">
                                    @{{ item.produto && item.produto.tamanho ? item.produto.tamanho.descricao : '-' }}
                                </span>
                            </td>
                            <td class="fw-bold text-success">
                                @{{ item.produto ? formatarValor(item.produto.valor_produto) : '-' }}
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border px-3 py-1 fw-bold fs-6">
                                    @{{ item.quantidade }}x
                                </span>
                            </td>
                            <td>
                                <span v-if="item.pedido_origem_id" class="badge bg-info text-dark px-2 py-1">
                                    <i class="bi bi-receipt me-1"></i> Pedido #@{{ item.pedido_origem_id }}
                                </span>
                                <span v-else class="badge bg-light text-secondary border px-2 py-1">
                                    <i class="bi bi-pencil me-1"></i> Manual
                                </span>
                            </td>
                            <td>
                                <div class="d-flex justify-content-center gap-1">
                                    <button
                                        class="btn-action btn-view"
                                        style="color: #0d6efd; border-color: #0d6efd; --btn-hover-bg: #E7F1FFFF;"
                                        @click.prevent="abrirModalEditar(item)"
                                        title="Editar item à pronta entrega"
                                    >
                                        <i class="bi bi-pencil-square me-1"></i> Editar
                                    </button>
                                    <button
                                        class="btn-action btn-view text-danger"
                                        style="border-color: #fdcece; --btn-hover-bg: #FDCECEFF;"
                                        @click.prevent="excluirItem(item)"
                                        title="Excluir item da pronta entrega"
                                    >
                                        <i class="bi bi-trash3 me-1"></i> Excluir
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
