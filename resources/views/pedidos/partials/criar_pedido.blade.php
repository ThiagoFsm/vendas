<div class="container-fluid py-3">
    <div class="page-header">
        <div>
            <h2 class="page-title">@{{ isEditing ? ('Editar Pedido #' + pedidoId) : 'Novo Pedido' }}</h2>
            <p class="page-subtitle">@{{ isEditing ? 'Altere os dados do pedido' : 'Preencha os dados para registrar um novo pedido' }}</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button
                v-if="isEditing && pedidoAtivo && !pedidoRealizado"
                type="button"
                @click.prevent="inativarPedido"
                :disabled="salvando"
                class="btn btn-outline-danger px-4"
                style="border-radius: 8px;"
            >
                <i class="bi bi-slash-circle"></i> Inativar pedido
            </button>
            <a href="/vendas/pedidos" class="btn btn-outline-secondary px-4 text-black" style="border-radius: 8px;">
                <i class="bi bi-arrow-left"></i> Voltar
            </a>
        </div>
    </div>

    <div class="card border-10 shadow-sm" style="border-radius: 8px;">
        <div class="card-body p-4">
            <form @submit.prevent novalidate>
                <div class="row g-4">
                    <div class="col-md-6 text-center">
                        <h5 class="fw-bold mb-2" style="color: #495057;">Cliente</h5>
                        <input type="text" id="cliente_id" name="cliente_id" class="form-control border-2 mt-1"
                               :class="{ 'bg-light': !isEditing }"
                               v-model="nomeCliente"
                               :readonly="!isEditing"
                               :required="isEditing"
                               maxlength="255"
                               style="height: 48px; border-radius: 8px;">
                    </div>

                    <div class="col-md-6 text-center">
                        <h5 class="fw-bold mb-2" style="color: #495057;">Vendedor(a)</h5>
                        <input id="vendedor" name="vendedor" class="form-control border-2 bg-light mt-1"
                               :value="cliente && cliente.vendedor ? cliente.vendedor.nome : ''"
                               style="height: 48px; border-radius: 8px;" readonly>
                    </div>

                    <div class="col-12">
                        <hr class="text-muted opacity-25">
                    </div>

                    <div class="col-12">
                        <h5 class="fw-bold mb-3" style="color: #495057;">Itens do Pedido</h5>
                        <div class="row g-3 align-items-end p-3 mb-3"
                             style="background-color: #f8f9fa; border-radius: 8px;">
                            <div class="col-lg-3 col-md-6 text-center">
                                <label for="item_produto" class="form-label small fw-bold text-muted">Produto</label>
                                <select id="item_produto" name="item_produto" class="form-select select-input border-2"
                                        v-model="item.tipo_produto_id" style="height: 48px;" v-select>
                                    <option value="">Selecione</option>
                                    <option v-for="tipoProduto in tipoProdutos" :key="tipoProduto.id" :value="tipoProduto.id">
                                        @{{ tipoProduto.descricao }}
                                    </option>
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-6 text-center">
                                <label for="item_sabor" class="form-label small fw-bold text-muted">Sabor</label>
                                <select id="item_sabor" name="item_sabor" class="form-select select-input border-2"
                                        v-model="item.sabor_id" style="height: 48px;" v-select>
                                    <option value="">@{{ item.tipo_produto_id ? 'Selecione' : 'Selecione o produto' }}</option>
                                    <option v-for="sabor in saboresFiltrados" :key="sabor.id" :value="sabor.id">
                                        @{{ sabor.descricao }}
                                    </option>
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-5 text-center">
                                <label for="item_tamanho" class="form-label small fw-bold text-muted">Tamanho</label>
                                <select id="item_tamanho" name="item_tamanho" class="form-select select-input border-2"
                                        v-model="item.tamanho_id" style="height: 48px; border-radius: 8px;" v-select>
                                    <option value="">@{{ item.tipo_produto_id ? 'Selecione' : 'Selecione o produto' }}</option>
                                    <option v-for="tamanho in tamanhosFiltrados" :key="tamanho.id" :value="tamanho.id">
                                        @{{ tamanho.descricao }}
                                    </option>
                                </select>
                            </div>
                            <div class="col-lg-2 col-md-4 text-center">
                                <label for="item_quantidade"
                                       class="form-label small fw-bold text-muted">Quantidade</label>
                                <input id="item_quantidade" name="item_quantidade" type="number"
                                       class="form-control border-2" v-model="item.quantidade" min="1" placeholder="Qtd"
                                       style="height: 48px; border-radius: 8px;">
                            </div>
                            <div class="col-lg-1 col-md-3 text-center">
                                <label class="form-label small fw-bold text-muted d-none d-md-block">&nbsp;</label>
                                <button type="button" @click.prevent="adicionarItem"
                                        class="btn btn-dark w-100 d-flex align-items-center justify-content-center"
                                        style="height: 48px; border-radius: 8px;"
                                        title="Adicionar item ao pedido">
                                    <i class="bi bi-plus-lg fs-5"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Listagem dos Itens Selecionados -->
                        <div class="mt-2">
                            @include('pedidos.partials.pedido_itens')
                        </div>
                    </div>

                    <div class="col-12">
                        <hr class="text-muted opacity-25">
                    </div>

                    <div class="col-md-6 text-md-center">
                        <h5 class="fw-bold mb-3" style="color: #495057;">Entrega / Retirada</h5>
                        <div class="d-flex gap-3 mt-2 justify-content-center">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="tipo_entrega" id="uber"
                                       v-model="entrega_retirada" value="uber">
                                <label class="form-check-label" for="uber">Uber</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="tipo_entrega" id="retirada"
                                       v-model="entrega_retirada" value="retirada">
                                <label class="form-check-label" for="retirada">Retirada</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="tipo_entrega" id="entrega"
                                       v-model="entrega_retirada" value="entrega">
                                <label class="form-check-label" for="entrega">Entrega</label>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6 text-md-center mb-3">
                        <h5 class="fw-bold mb-2" style="color: #495057;">Valor Pago na Hora</h5>
                        <div class="d-flex align-items-center justify-content-center gap-2 mt-1" role="group">
                            <label class="form-label fw-bold text-muted mb-0"
                                   for="valor_antecipado" style="font-size: 21px">R$</label>
                            <div style="width: 180px; max-width: 100%;">
                                <input type="text" class="form-control border-2 text-center" name="valor_antecipado"
                                       id="valor_antecipado" v-model.lazy="valor_antecipado" v-money="$dinheiro"
                                       style="height: 48px; font-size: 21px; border-radius: 8px;">
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="entrega_retirada === 'uber'" :key="'secao_uber'" class="col-md-12">
                    <div class="col-12">
                        <hr class="text-muted opacity-25">
                    </div>
                    @include('pedidos.partials.uber')
                </div>

                <div v-if="entrega_retirada === 'retirada'" :key="'secao_retirada'" class="col-md-12">
                    <div class="col-12">
                        <hr class="text-muted opacity-25">
                    </div>
                    @include('pedidos.partials.retirada')
                </div>

                <div v-if="entrega_retirada === 'entrega'" :key="'secao_entrega'" class="col-md-12">
                    <div class="col-12">
                        <hr class="text-muted opacity-25">
                    </div>
                    @include('pedidos.partials.entrega')
                </div>

                <div
                    class="mt-5 pt-4 border-top d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
                    <div class="p-3 bg-light" style="border-radius: 8px; border-left: 5px solid #212529;">
                        <span class="text-muted small d-block">Total do Pedido</span>
                        <strong class="fs-4 text-dark">
                            R$ @{{ formatarMoeda(valor_total_itens) }} + R$ @{{ formatarMoeda(entrega_retirada === 'uber' ? uber.valor_uber : 0) }} (Uber) =
                        </strong>
                        <strong class="fs-4 text-dark">
                            R$ @{{ formatarMoeda(valor_total_pedido) }}
                        </strong>
                    </div>
                    <div class="d-flex gap-2">
                        <button @click.prevent="cancelarPedido" type="button" :disabled="salvando"
                                class="btn btn-outline-danger px-4"
                                style="border-radius: 8px;">
                            <i class="bi bi-x-circle"></i> Cancelar
                        </button>
                        <button v-if="!isEditing" @click.prevent="limparFormulario" type="button" :disabled="salvando" class="btn btn-outline-secondary px-4 text-black"
                                style="border-radius: 8px;">Limpar
                        </button>
                        <button @click.prevent="salvarPedido" type="button" :disabled="salvando" class="btn btn-dark px-3 py-2 fw-bold"
                                style="border-radius: 8px; letter-spacing: 0.5px;">
                            <i class="bi bi-check-circle"></i> @{{ salvando ? 'SALVANDO...' : (isEditing ? 'ATUALIZAR PEDIDO' : 'SALVAR PEDIDO') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @include('pedidos.partials.modalEditarPrecoItem')
</div>

