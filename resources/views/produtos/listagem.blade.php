<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">Produtos</h2>
            <p class="page-subtitle">Gerencie o catálogo de produtos e valores</p>
        </div>
        <button type="button" class="btn-confirmar" @click.prevent="abrirModalCriar">
            <i class="bi bi-plus-lg"></i> Novo Produto
        </button>
    </div>

    <div class="card card-custom">
        <!-- Barra de Filtros e Busca -->
        <div class="vendas-filter-bar">
            <div class="vendas-filter-group">
                <!-- Pesquisa de Texto -->
                <div class="position-relative" style="width: 360px; max-width: 100%; flex-shrink: 0;">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input
                        type="text"
                        class="form-control vendas-input ps-5 pe-5"
                        placeholder="Buscar por tipo, sabor ou tamanho..."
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
                <div style="width: 225px; max-width: 100%; flex-shrink: 0;">
                    <select class="form-select vendas-select" v-model="filtroTipo">
                        <option value="">Todos os Tipos</option>
                        <option v-for="tipo in dependencias.tipoProdutos" :key="tipo.id" :value="tipo.id">
                            @{{ tipo.descricao }}
                        </option>
                    </select>
                </div>

                <!-- Filtro Sabor -->
                <div style="width: 250px; max-width: 100%; flex-shrink: 0;">
                    <select class="form-select vendas-select" v-model="filtroSabor">
                        <option value="">Todos os Sabores</option>
                        <option v-for="sabor in dependencias.sabores" :key="sabor.id" :value="sabor.id">
                            @{{ sabor.descricao }}
                        </option>
                    </select>
                </div>

                <!-- Filtro Status -->
                <div style="width: 200px; max-width: 100%; flex-shrink: 0;">
                    <select class="form-select vendas-select" v-model="filtroStatus">
                        <option value="">Todos Status</option>
                        <option value="ativo">Ativos</option>
                        <option value="inativo">Inativos</option>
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
                    <span>Limpar</span>
                </button>
            </div>

            <div class="text-muted small">
                <span>Total: <strong>@{{ produtosFiltrados.length }}</strong> de <strong>@{{ produtos.length }}</strong> produto(s)</span>
            </div>
        </div>

        <!-- Tabela de Produtos -->
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle table-bordered-custom mb-0">
                    <thead>
                    <tr class="text-center">
                        <th style="width: 80px;">ID</th>
                        <th>Tipo de Produto</th>
                        <th class="text-start">Sabor</th>
                        <th>Tamanho</th>
                        <th>Valor</th>
                        <th>Status</th>
                        <th style="width: 240px;">Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr v-if="carregando">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span class="spinner-border spinner-border-sm me-2" role="status"></span>
                            <span>Carregando produtos...</span>
                        </td>
                    </tr>
                    <tr v-else-if="!produtos || produtos.length === 0">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span>Nenhum produto cadastrado no catálogo.</span>
                        </td>
                    </tr>
                    <tr v-else-if="produtosFiltrados.length === 0">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <span v-if="termoPesquisa">Nenhum produto encontrado para "<strong>@{{ termoPesquisa }}</strong>".</span>
                            <span v-else>Nenhum produto encontrado com os filtros selecionados.</span>
                        </td>
                    </tr>
                    <template v-else>
                        <tr v-for="produto in produtosFiltrados" :key="produto.id" class="text-center">
                            <td>@{{ produto.id }}</td>
                            <td>
                                @{{ produto.tipo_produto ? produto.tipo_produto.descricao : '-' }}
                            </td>
                            <td class="text-start">
                                @{{ produto.sabor ? produto.sabor.descricao : '-' }}
                            </td>
                            <td>
                                <span>
                                    @{{ produto.tamanho ? produto.tamanho.descricao : '-' }}
                                </span>
                            </td>
                            <td class="fw-bold text-success">
                                R$ @{{ formatarValor(produto.valor_produto) }}
                            </td>
                            <td>
                                <span
                                    class="badge-vendas is-clickable"
                                    :class="produto.ativo ? 'badge-vendas-success' : 'badge-vendas-neutral'"
                                    @click="toggleAtivo(produto)"
                                    :title="produto.ativo ? 'Clique para desativar' : 'Clique para ativar'"
                                >
                                    @{{ produto.ativo ? 'Ativo' : 'Inativo' }}
                                </span>
                            </td>
                            <td>
                                <div class="d-flex justify-content-center gap-2">
                                    <button
                                        type="button"
                                        class="btn-action btn-action-edit"
                                        @click="abrirModalEditar(produto)"
                                        title="Editar produto"
                                    >
                                        <i class="bi bi-pencil-square"></i> Editar
                                    </button>
                                    <button
                                        type="button"
                                        class="btn-action btn-action-delete"
                                        @click="excluirProduto(produto)"
                                        title="Excluir produto"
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

    <!-- Modal de Cadastro / Edição -->
    @include('produtos.partials.modalProduto')

    <!-- Modal de Confirmação de Dependências Inativas -->
    @include('partials.modalAtivarDependencias')
</div>
