<div v-if="modal" v-cloak class="modal-overlay">
    <div class="modal-content-custom" style="max-width: 700px;">
        <div class="modal-header-custom">
            <h3>
                <i class="bi bi-box-seam"></i>
                <span>@{{ editando ? 'Editar Produto' : 'Novo Produto' }}</span>
            </h3>
            <span class="modal-close-btn" @click.prevent="fecharModal" title="Fechar">
                <i class="bi bi-x-lg"></i>
            </span>
        </div>

        <form @submit.prevent="salvarProduto" class="d-flex flex-column flex-grow-1" style="min-height: 0;">
            <div class="modal-body-custom modal-body-scrollable flex-grow-1 p-4">
                <div v-if="editando && composicaoBloqueada" class="alert alert-warning py-2 px-3 small mb-3">
                    <i class="bi bi-lock-fill me-1"></i>
                    Este produto já possui pedidos ou itens à pronta entrega vinculados. Tipo, sabor e tamanho não podem ser alterados (apenas valor e status).
                </div>
                <!-- Tipo de Produto -->
                <div class="mb-3">
                    <label for="tipo_produto_id" class="form-label fw-bold small text-muted text-uppercase">
                        Tipo de Produto <span class="text-danger">*</span>
                    </label>
                    <select
                        id="tipo_produto_id"
                        class="form-select"
                        v-model="form.tipo_produto_id"
                        :disabled="editando && composicaoBloqueada"
                        required
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; height: 48px;"
                    >
                        <option value="">Selecione o tipo de produto...</option>
                        <option v-for="tipo in tipoProdutosDisponiveis" :key="tipo.id" :value="tipo.id">
                            @{{ tipo.descricao }}@{{ tipo.ativo === false ? ' (Inativo)' : '' }}
                        </option>
                    </select>
                </div>

                <!-- Sabor -->
                <div class="mb-3">
                    <label for="sabor_id" class="form-label fw-bold small text-muted text-uppercase">
                        Sabor <span class="text-danger">*</span>
                    </label>
                    <select
                        id="sabor_id"
                        class="form-select"
                        v-model="form.sabor_id"
                        :disabled="editando && composicaoBloqueada"
                        required
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; height: 48px;"
                    >
                        <option value="">Selecione o sabor...</option>
                        <option v-for="sabor in saboresDisponiveis" :key="sabor.id" :value="sabor.id">
                            @{{ sabor.descricao }}@{{ sabor.ativo === false ? ' (Inativo)' : '' }}
                        </option>
                    </select>
                </div>

                <!-- Tamanho -->
                <div class="mb-3">
                    <label for="tamanho_id" class="form-label fw-bold small text-muted text-uppercase">
                        Tamanho <span class="text-danger">*</span>
                    </label>
                    <select
                        id="tamanho_id"
                        class="form-select"
                        v-model="form.tamanho_id"
                        :disabled="editando && composicaoBloqueada"
                        required
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; height: 48px;"
                    >
                        <option value="">Selecione o tamanho...</option>
                        <option v-for="tam in tamanhosDisponiveis" :key="tam.id" :value="tam.id">
                            @{{ tam.descricao }}@{{ tam.ativo === false ? ' (Inativo)' : '' }}
                        </option>
                    </select>
                </div>

                <!-- Valor do Produto -->
                <div class="mb-3">
                    <label for="valor_produto" class="form-label fw-bold small text-muted text-uppercase">
                        Valor (R$) <span class="text-danger">*</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text" style="border-radius: 8px 0 0 8px; border: 1.5px solid #d1d5db; border-right: none;">R$</span>
                        <input
                            type="text"
                            id="valor_produto"
                            class="form-control"
                            v-model.lazy="form.valor_produto"
                            placeholder="0,00"
                            v-money="$dinheiro"
                            required
                            style="border-radius: 0 8px 8px 0; border: 1.5px solid #d1d5db; height: 48px;"
                        >
                    </div>
                </div>

                <!-- Status Ativo -->
                <div class="form-check form-switch mt-3">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                        id="ativoSwitch"
                        v-model="form.ativo"
                        style="cursor: pointer;"
                    >
                    <label class="form-check-label ms-2 fw-semibold" for="ativoSwitch" style="cursor: pointer;">
                        Produto Ativo
                    </label>
                    <div class="form-text text-muted">
                        Produtos inativos não ficam disponíveis para novos pedidos.
                    </div>
                </div>
            </div>

            <div class="modal-footer-custom">
                <button type="button" class="btn-fechar" @click="fecharModal" :disabled="salvando">
                    Cancelar
                </button>
                <button type="submit" class="btn-confirmar" :disabled="salvando">
                    <span v-if="salvando" class="spinner-border spinner-border-sm me-1" role="status"></span>
                    <span>@{{ salvando ? 'Salvando...' : (editando ? 'Atualizar Produto' : 'Cadastrar Produto') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>
