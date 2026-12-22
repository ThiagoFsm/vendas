<div v-if="modalEditarPreco" v-cloak class="modal-overlay">
    <div class="modal-content-custom" style="width: 95%; max-width: 560px; max-height: 88vh; display: flex; flex-direction: column;">
        <div class="modal-header-custom d-flex justify-content-between align-items-center">
            <h5 class="m-0 fw-bold">
                <i class="bi bi-pencil-square me-2 text-primary"></i>
                Editar Valor da Unidade
            </h5>
            <span class="modal-close-btn" @click.prevent="fecharModalEditarPreco" title="Fechar">
                <i class="bi bi-x-lg"></i>
            </span>
        </div>

        <form @submit.prevent="confirmarEdicaoPreco" class="d-flex flex-column flex-grow-1" style="min-height: 0;">
            <div class="modal-body-scrollable flex-grow-1 p-4" style="overflow-y: auto;">
                <div v-if="itemEditandoPreco" class="alert alert-light border mb-3 py-2 px-3" style="border-radius: 8px;">
                    <div class="fw-bold text-dark">
                        @{{ itemEditandoPreco.produto }}
                        <span v-if="itemEditandoPreco.sabor"> - @{{ itemEditandoPreco.sabor }}</span>
                        <span v-if="itemEditandoPreco.tamanho"> (@{{ itemEditandoPreco.tamanho }})</span>
                    </div>
                    <small class="text-muted">
                        Alteração válida apenas para este pedido. O valor deve ser maior que R$ 0,00.
                    </small>
                </div>

                <div class="d-flex flex-column gap-3">
                    <div
                        v-for="(unidade, idx) in unidadesEditandoPreco"
                        :key="'unidade-preco-' + idx"
                        class="d-flex align-items-center justify-content-between gap-3 p-2 px-3 border bg-white"
                        style="border-radius: 8px;"
                    >
                        <label :for="'preco_unidade_' + idx" class="form-label fw-bold text-dark mb-0">
                            @{{ unidadesEditandoPreco.length === 1 ? 'Valor unitário' : ('Unidade ' + (idx + 1)) }}
                        </label>
                        <div class="input-group" style="width: 190px; flex-shrink: 0;">
                            <span class="input-group-text fw-bold text-muted" style="border-radius: 8px 0 0 8px;">R$</span>
                            <input
                                :id="'preco_unidade_' + idx"
                                type="text"
                                class="form-control border-2 text-end fw-bold"
                                v-model.lazy="unidade.valor"
                                v-money="$dinheiro"
                                style="height: 44px; border-radius: 0 8px 8px 0;"
                            >
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer-custom d-flex justify-content-between align-items-center gap-2 p-3 border-top">
                <div class="text-muted small">
                    Novo subtotal:
                    <strong class="text-success fs-6 ms-1">R$ @{{ formatarMoeda(subtotalModalEditarPreco) }}</strong>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-fechar" @click.prevent="fecharModalEditarPreco">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-confirmar">
                        <i class="bi bi-check-lg me-1"></i> Aplicar
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
