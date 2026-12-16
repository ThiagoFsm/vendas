<div v-if="modal" v-cloak class="modal-overlay">
    <div class="modal-content-custom" style="width: 95%; max-width: 640px;">
        <div class="modal-header-custom">
            <h4 class="m-0 fw-bold">
                <i class="bi bi-lightning-charge me-2 text-warning"></i>
                @{{ isEditing ? 'Editar Item à Pronta Entrega' : 'Novo Item à Pronta Entrega' }}
            </h4>
            <span @click.prevent="fecharModal" style="cursor: pointer; font-size: 1.5625rem;" title="Fechar">
                <i class="bi bi-x-lg"></i>
            </span>
        </div>

        <form @submit.prevent="salvarItem">
            <div class="modal-body-custom">
                <div class="mb-3">
                    <label for="pe_tipo_produto_id" class="form-label fw-bold small text-muted text-uppercase">
                        Tipo de Produto <span class="text-danger">*</span>
                    </label>
                    <select id="pe_tipo_produto_id" class="form-select" v-model="form.tipo_produto_id" required>
                        <option value="">Selecione o tipo...</option>
                        <option v-for="tipo in tiposModal" :key="tipo.id" :value="tipo.id">
                            @{{ tipo.descricao }}
                        </option>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="pe_sabor_id" class="form-label fw-bold small text-muted text-uppercase">
                        Sabor <span class="text-danger">*</span>
                    </label>
                    <select id="pe_sabor_id" class="form-select" v-model="form.sabor_id" :disabled="!form.tipo_produto_id" required>
                        <option value="">@{{ form.tipo_produto_id ? 'Selecione o sabor...' : 'Selecione o tipo primeiro' }}</option>
                        <option v-for="sabor in saboresModalFiltrados" :key="sabor.id" :value="sabor.id">
                            @{{ sabor.descricao }}
                        </option>
                    </select>
                </div>

                <div class="row g-3">
                    <div class="col-md-7">
                        <label for="pe_tamanho_id" class="form-label fw-bold small text-muted text-uppercase">
                            Tamanho <span class="text-danger">*</span>
                        </label>
                        <select id="pe_tamanho_id" class="form-select" v-model="form.tamanho_id" :disabled="!form.sabor_id" required>
                            <option value="">@{{ form.sabor_id ? 'Selecione o tamanho...' : 'Selecione o sabor primeiro' }}</option>
                            <option v-for="tamanho in tamanhosModalFiltrados" :key="tamanho.id" :value="tamanho.id">
                                @{{ tamanho.descricao }}
                            </option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="pe_quantidade" class="form-label fw-bold small text-muted text-uppercase">
                            Quantidade <span class="text-danger">*</span>
                        </label>
                        <input
                            type="number"
                            id="pe_quantidade"
                            class="form-control text-center"
                            v-model.number="form.quantidade"
                            min="1"
                            step="1"
                            required
                        >
                    </div>
                </div>

                <div v-if="produtoSelecionadoModal" class="alert alert-light border mt-3 mb-0 py-2 px-3 d-flex justify-content-between align-items-center" style="border-radius: 8px;">
                    <span class="text-muted small">Valor unitário no catálogo:</span>
                    <strong class="text-success">@{{ formatarValor(produtoSelecionadoModal.valor_produto) }}</strong>
                </div>
            </div>

            <div class="modal-footer-custom p-3 border-top">
                <button type="button" class="btn btn-fechar" @click.prevent="fecharModal">
                    Cancelar
                </button>
                <button type="submit" class="btn btn-confirmar d-flex align-items-center gap-1" :disabled="salvando">
                    <span v-if="salvando" class="spinner-border spinner-border-sm me-1" role="status"></span>
                    <span>@{{ salvando ? 'Salvando...' : (isEditing ? 'Salvar Alterações' : 'Adicionar') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>
