<div v-if="modal" v-cloak class="modal-overlay">
    <div class="modal-content-custom" style="max-width: 660px;">
        <div class="modal-header-custom">
            <h3>
                <i class="bi bi-tag"></i>
                <span>@{{ editando ? 'Editar Sabor' : 'Novo Sabor' }}</span>
            </h3>
            <span class="modal-close-btn" @click.prevent="fecharModal" title="Fechar">
                <i class="bi bi-x-lg"></i>
            </span>
        </div>

        <form @submit.prevent="salvarSabor" class="d-flex flex-column flex-grow-1" style="min-height: 0;">
            <div class="modal-body-custom modal-body-scrollable flex-grow-1 p-4">
                <!-- Descrição do Sabor -->
                <div class="mb-3">
                    <label for="sabor_descricao" class="form-label fw-bold small text-muted text-uppercase">
                        Descrição do Sabor <span class="text-danger">*</span>
                    </label>
                    <input
                        type="text"
                        id="sabor_descricao"
                        class="form-control"
                        placeholder="Ex: Nutella, Ninho com Nutella, Paçoca..."
                        v-model="form.descricao"
                        maxlength="120"
                        required
                        style="border-radius: 8px; border: 1.5px solid #d1d5db; height: 48px;"
                    >
                </div>

                <!-- Status Ativo -->
                <div class="form-check form-switch mt-3">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        role="switch"
                        id="saborAtivoSwitch"
                        v-model="form.ativo"
                        style="cursor: pointer;"
                    >
                    <label class="form-check-label ms-2 fw-semibold" for="saborAtivoSwitch" style="cursor: pointer;">
                        Sabor Ativo
                    </label>
                    <div class="form-text text-muted">
                        Sabores inativos não ficam disponíveis para novos produtos e pedidos. Ao inativar, os produtos deste sabor também são inativados (pedidos já criados permanecem inalterados).
                    </div>
                </div>
            </div>

            <div class="modal-footer-custom">
                <button type="button" class="btn-fechar" @click="fecharModal" :disabled="salvando">
                    Cancelar
                </button>
                <button type="submit" class="btn-confirmar" :disabled="salvando">
                    <span v-if="salvando" class="spinner-border spinner-border-sm me-1" role="status"></span>
                    <span>@{{ salvando ? 'Salvando...' : (editando ? 'Atualizar Sabor' : 'Cadastrar Sabor') }}</span>
                </button>
            </div>
        </form>
    </div>
</div>
