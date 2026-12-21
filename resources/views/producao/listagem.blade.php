<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">Produção</h2>
            <p class="page-subtitle">Acompanhe e gerencie a produção de todos os itens dos pedidos ativos</p>
        </div>
    </div>

    <div class="card card-custom producao-card">
        <div class="vendas-filter-bar">
            <div class="vendas-filter-group">
                <!-- Barra de Pesquisa por Cliente -->
                <div class="position-relative producao-filtro-busca">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input
                        type="text"
                        class="form-control vendas-input ps-5 pe-5"
                        placeholder="Buscar pelo nome do cliente..."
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

                <!-- Filtro Tipo de Produto -->
                <div class="producao-filtro-select">
                    <select class="form-select vendas-select" v-model="filtroTipoProduto">
                        <option value="">Todos os Tipos</option>
                        <option v-for="tipo in tiposProdutos" :key="tipo.id" :value="tipo.id">
                            @{{ tipo.descricao }}
                        </option>
                    </select>
                </div>

                <!-- Filtro Sabor -->
                <div class="producao-filtro-select">
                    <select class="form-select vendas-select" v-model="filtroSabor">
                        <option value="">Sabores</option>
                        <option v-for="sabor in sabores" :key="sabor.id" :value="sabor.id">
                            @{{ sabor.descricao }}
                        </option>
                    </select>
                </div>

                <!-- Filtro Tamanho -->
                <div class="producao-filtro-select producao-filtro-select-sm">
                    <select class="form-select vendas-select" v-model="filtroTamanho">
                        <option value="">Tamanhos</option>
                        <option v-for="tamanho in tamanhos" :key="tamanho.id" :value="tamanho.id">
                            @{{ tamanho.descricao }}
                        </option>
                    </select>
                </div>

                <!-- Filtro Data -->
                <div class="producao-filtro-select producao-filtro-select-sm">
                    <input
                        type="date"
                        class="form-control vendas-input"
                        v-model="filtroData"
                        title="Filtrar por data"
                    >
                </div>

                <!-- Filtro Período -->
                <div class="producao-filtro-select producao-filtro-select-sm">
                    <select class="form-select vendas-select" v-model="filtroPeriodo">
                        <option value="">Períodos</option>
                        <option value="Manhã">Manhã</option>
                        <option value="Tarde">Tarde</option>
                        <option value="Noite">Noite</option>
                    </select>
                </div>

                <!-- Filtro Status de Produção -->
                <div class="producao-filtro-select producao-filtro-select-sm">
                    <select class="form-select vendas-select" v-model="filtroProducao">
                        <option value="">Toda Produção</option>
                        <option value="a_fazer">À fazer</option>
                        <option value="feito">Feito</option>
                        <option value="pronta_entrega">Pronta entrega</option>
                    </select>
                </div>

                <!-- Botão Limpar Filtros -->
                <button
                    v-if="hasFiltrosAtivos"
                    type="button"
                    class="vendas-btn-limpar"
                    @click="limparFiltros"
                    title="Limpar todos os filtros"
                >
                    <i class="bi bi-x-circle"></i>
                </button>
            </div>

            <div class="text-muted small">
                <span>Total: <strong>@{{ itensFiltrados.length }}</strong> de <strong>@{{ itens.length }}</strong> item(ns)</span>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="producao-listagem-scroll">
                <table class="table table-hover align-middle table-sticky table-bordered-custom vendas-table-fixed producao-table-fixed mb-0">
                    <thead>
                    <tr class="text-center">
                        <th class="text-start" style="width: 20%;">Sabor</th>
                        <th style="width: 9%;">Quantidade</th>
                        <th style="width: 10%;">Tamanho</th>
                        <th class="text-start" style="width: 22%;">Cliente</th>
                        <th style="width: 11%;">Data</th>
                        <th style="width: 11%;">Período</th>
                        <th style="width: 17%;">Produção</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr v-if="carregando">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                            <span>Carregando itens de produção...</span>
                        </td>
                    </tr>
                    <tr v-else-if="!itens || itens.length === 0">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span>Nenhum item de produção encontrado.</span>
                        </td>
                    </tr>
                    <tr v-else-if="itensFiltrados.length === 0">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span v-if="termoPesquisa">Nenhum item encontrado para o cliente "<strong>@{{ termoPesquisa }}</strong>".</span>
                            <span v-else>Nenhum item encontrado com os filtros selecionados.</span>
                        </td>
                    </tr>
                    <template v-else>
                        <tr v-for="item in itensFiltrados" :key="item.chave" class="text-center">
                            <td class="text-start fw-semibold text-dark">
                                @{{ item.sabor_descricao }}
                            </td>
                            <td class="fw-bold">@{{ item.quantidade }}</td>
                            <td>@{{ item.tamanho_descricao }}</td>
                            <td class="text-start">
                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    <span class="text-dark">@{{ item.cliente_nome }}</span>
                                    <span class="text-muted small">#@{{ item.pedido_id }}</span>
                                    <span v-if="item.pronta_entrega" class="badge-vendas badge-vendas-primary badge-vendas-sm">
                                        <i class="bi bi-lightning-charge-fill"></i> Pronta entrega
                                    </span>
                                </div>
                            </td>
                            <td>
                                <span v-if="item.data" class="badge-vendas badge-vendas-info badge-vendas-sm">
                                    <i class="bi bi-calendar-event"></i> @{{ formatarData(item.data) }}
                                </span>
                                <span v-else class="text-muted">-</span>
                            </td>
                            <td>
                                <div v-if="item.periodo || item.horas" class="d-flex flex-column align-items-center gap-1">
                                    <span
                                        v-if="item.periodo"
                                        class="badge-vendas badge-vendas-sm"
                                        :class="classePeriodo(item.periodo)"
                                    >
                                        <i class="bi" :class="iconePeriodo(item.periodo)"></i> @{{ item.periodo }}
                                    </span>
                                    <span v-if="item.horas" class="badge-vendas badge-vendas-neutral badge-vendas-sm">
                                        <i class="bi bi-clock"></i> @{{ formatarHora(item.horas) }}
                                    </span>
                                </div>
                                <span v-else class="text-muted">-</span>
                            </td>
                            <td>
                                <div class="d-flex gap-1 justify-content-center">
                                    <button
                                        v-if="!item.produzido"
                                        type="button"
                                        class="btn-action btn-view"
                                        :disabled="Boolean(marcandoChaves[item.chave])"
                                        style="color: green; --btn-hover-bg: #C4FDC4FF; border-color: green"
                                        @click.prevent="marcarProdutoComoFeito(item)"
                                    >
                                        <span
                                            v-if="marcandoChaves[item.chave]"
                                            class="spinner-border spinner-border-sm"
                                            role="status"
                                            aria-hidden="true"
                                        ></span>
                                        <span>Marcar como feito</span>
                                    </button>
                                    <a v-else class="btn-marcar-feito" title="Produzido">
                                        <i class="bi bi-check-all" style="font-size: 30px"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="producao-detalhes-footer">
            <div class="d-flex align-items-center flex-wrap gap-3 fw-bold">
                <div>
                    <span class="text-white fw-normal">Total de itens: </span>
                    <span class="badge bg-secondary fs-6">@{{ totalItens }}</span>
                </div>
                <div>
                    <span class="text-white fw-normal">Total de itens feitos: </span>
                    <span class="badge bg-success fs-6">@{{ totalItensFeitos }}</span>
                </div>
                <div>
                    <span class="text-white fw-normal">Total de itens à fazer: </span>
                    <span class="badge bg-warning text-dark fs-6">@{{ totalItensAFazer }}</span>
                </div>
            </div>
        </div>
    </div>
</div>
