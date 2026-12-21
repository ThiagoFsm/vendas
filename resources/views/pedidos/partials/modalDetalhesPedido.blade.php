<div v-if="modal" v-cloak class="modal-overlay">
    <div class="modal-content-custom" style="width: 95%; max-width: 1200px; max-height: 92vh; display: flex; flex-direction: column;">
        <div class="modal-header-custom">
            <h4 class="m-0 fw-bold">
                <i class="bi bi-cart3 me-2"></i>
                Detalhes do Pedido
                <span v-if="dadosModal.dados && dadosModal.dados.pedido_id" class="badge bg-secondary ms-2" style="font-size: 1.0625rem;">
                    #@{{ dadosModal.dados.pedido_id }}
                </span>
                <span v-if="dadosModal.nome_cliente" class="text-muted fw-normal ms-2" style="font-size: 1.3125rem;">
                    - @{{ dadosModal.nome_cliente }}
                </span>
            </h4>
            <span class="modal-close-btn" @click.prevent="fecharModal" title="Fechar">
                <i class="bi bi-x-lg"></i>
            </span>
        </div>

        <div class="modal-body-scrollable flex-grow-1 p-4" style="overflow-y: auto;">
            <!-- Seção 1: Informações do Pedido e Pagamento -->
            <div class="card mb-4" style="border: 1.5px solid #d1d5db; border-radius: 10px;">
                <div class="card-header bg-white border-bottom fw-bold text-dark py-2 px-3 d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-receipt text-primary me-1"></i> Informações do Pedido</span>
                    <div class="d-flex flex-wrap gap-2">
                        <span v-if="!dadosModal.ativo" class="badge-vendas badge-vendas-sm badge-vendas-neutral">
                            <i class="bi bi-slash-circle"></i> Inativo
                        </span>
                        <span class="badge-vendas badge-vendas-sm" :class="dadosModal.pago ? 'badge-vendas-success' : 'badge-vendas-warning'">
                            @{{ dadosModal.pago ? 'Pago' : 'Pendente' }}
                        </span>
                        <span v-if="modalAguardandoConfirmacao" class="badge-vendas badge-vendas-sm badge-vendas-info">
                            <i class="bi bi-clock"></i> Aguardando confirmação
                        </span>
                        <span v-if="dadosModal.ativo" class="badge-vendas badge-vendas-sm" :class="dadosModal.produzido ? 'badge-vendas-success' : 'badge-vendas-neutral'">
                            @{{ dadosModal.produzido ? 'Produzido' : 'À fazer' }}
                        </span>
                    </div>
                </div>
                <div class="card-body p-3" v-if="dadosModal.dados">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Cliente:</span>
                            <span class="fw-bold text-dark">@{{ dadosModal.nome_cliente || '-' }}</span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Valor Total:</span>
                            <span class="fw-bold text-dark">@{{ formatarValor(dadosModal.dados.valor_total) }}</span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Valor Pago:</span>
                            <span class="text-dark">@{{ formatarValor(dadosModal.dados.valor_antecipado) }}</span>
                        </div>
                        <div class="col-md-3">
                            <template v-if="calcularTroco(dadosModal.dados.valor_total, dadosModal.dados.valor_antecipado) > 0">
                                <span class="text-muted small d-block">Troco:</span>
                                <span class="fw-bold text-primary">
                                    @{{ formatarValor(calcularTroco(dadosModal.dados.valor_total, dadosModal.dados.valor_antecipado)) }}
                                </span>
                            </template>
                            <template v-else>
                                <span class="text-muted small d-block">Valor Restante:</span>
                                <span class="fw-bold" :class="dadosModal.pago ? 'text-success' : 'text-danger'">
                                    @{{ formatarValor(dadosModal.dados.valor_restante) }}
                                </span>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Seção 2: Informações de Entrega ou Retirada -->
            <div class="card mb-4" style="border: 1.5px solid #d1d5db; border-radius: 10px; background-color: #f8fafc;" v-if="dadosModal.entrega_retirada">
                <div class="card-header bg-white border-bottom fw-bold text-dark py-2 px-3 d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-geo-alt-fill text-danger me-1"></i> Informações do Envio / Retirada</span>
                    <!-- Badge do Tipo -->
                    <span v-if="tipoEntregaModal === 'uber'" class="badge bg-dark text-white px-2 py-1">
                        <i class="bi bi-car-front-fill me-1"></i> Uber
                    </span>
                    <span v-else-if="tipoEntregaModal === 'entrega'" class="badge bg-primary text-white px-2 py-1">
                        <i class="bi bi-bicycle me-1"></i> Entrega
                    </span>
                    <span v-else class="badge bg-info text-dark px-2 py-1">
                        <i class="bi bi-shop me-1"></i> Retirada
                    </span>
                </div>
                <div class="card-body p-3">
                    <!-- Detalhes se for Uber -->
                    <div class="row g-3" v-if="tipoEntregaModal === 'uber'">
                        <div class="col-md-4">
                            <span class="text-muted small d-block">Saindo de:</span>
                            <span class="fw-bold text-dark">
                                @{{ dadosModal.entrega_retirada.origem || 'Não informado' }}
                            </span>
                        </div>
                        <div class="col-md-8">
                            <span class="text-muted small d-block">Para (Endereço de Destino):</span>
                            <span class="fw-bold text-dark">
                                @{{ (dadosModal.entrega_retirada.rua || '-') + (dadosModal.entrega_retirada.numero ? ', ' + dadosModal.entrega_retirada.numero : '') + (dadosModal.entrega_retirada.bairro ? ' - ' + dadosModal.entrega_retirada.bairro.descricao : '') }}
                            </span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Data:</span>
                            <span class="fw-bold text-dark">@{{ dadosModal.entrega_retirada.data }}</span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Período / Hora:</span>
                            <span class="fw-bold text-dark">
                                @{{ dadosModal.entrega_retirada.periodo || '-' }}
                                <span v-if="dadosModal.entrega_retirada.horas">(@{{ dadosModal.entrega_retirada.horas.substring(0, 5) }})</span>
                            </span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Valor do Uber:</span>
                            <span v-if="dadosModal.entrega_retirada.valor_uber && Number(dadosModal.entrega_retirada.valor_uber) > 0" class="fw-bold text-success">
                                @{{ formatarValor(dadosModal.entrega_retirada.valor_uber) }}
                            </span>
                            <span v-else class="fw-bold text-muted">A definir</span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Entrega:</span>
                            <div v-if="dadosModal.entrega_retirada.realizada" class="d-flex align-items-center">
                                <a class="btn-marcar-feito" title="Entregue">
                                    <i class="bi bi-check-all" style="font-size: 30px"></i>
                                </a>
                            </div>
                            <div v-else-if="!dadosModal.ativo" class="mt-1">
                                <span class="text-muted">Pedido inativo</span>
                            </div>
                            <div v-else class="mt-1">
                                <button class="btn btn-sm btn-outline-success"
                                        @click.prevent="marcarEntregaRetiradaComoRealizada(dadosModal.dados.pedido_id, false)">
                                    <i class="bi bi-check2 me-1"></i> Marcar como entregue
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Detalhes se for Entrega com Entregador -->
                    <div class="row g-3" v-else-if="tipoEntregaModal === 'entrega'">
                        <div class="col-md-4">
                            <span class="text-muted small d-block">Saindo de:</span>
                            <span class="fw-bold text-dark">
                                @{{ dadosModal.entrega_retirada.origem || 'Não informado' }}
                            </span>
                        </div>
                        <div class="col-md-4">
                            <span class="text-muted small d-block">Entregador(a):</span>
                            <span class="fw-bold text-dark">
                                @{{ dadosModal.entrega_retirada.entregador ? dadosModal.entrega_retirada.entregador.nome : 'Não informado' }}
                            </span>
                        </div>
                        <div class="col-md-4">
                            <span class="text-muted small d-block">Data:</span>
                            <span class="fw-bold text-dark">@{{ dadosModal.entrega_retirada.data }}</span>
                        </div>
                        <div class="col-12" v-if="dadosModal.entrega_retirada.rua || dadosModal.entrega_retirada.bairro">
                            <span class="text-muted small d-block">Endereço de Destino:</span>
                            <span class="fw-bold text-dark">
                                @{{ (dadosModal.entrega_retirada.rua || '-') + (dadosModal.entrega_retirada.numero ? ', ' + dadosModal.entrega_retirada.numero : '') + (dadosModal.entrega_retirada.bairro ? ' - ' + dadosModal.entrega_retirada.bairro.descricao : '') }}
                            </span>
                        </div>
                        <div class="col-md-6">
                            <span class="text-muted small d-block">Período / Hora:</span>
                            <span class="fw-bold text-dark">
                                @{{ dadosModal.entrega_retirada.periodo || '-' }}
                                <span v-if="dadosModal.entrega_retirada.horas">(@{{ dadosModal.entrega_retirada.horas.substring(0, 5) }})</span>
                            </span>
                        </div>
                        <div class="col-md-6">
                            <span class="text-muted small d-block">Entrega:</span>
                            <div v-if="dadosModal.entrega_retirada.realizada" class="d-flex align-items-center">
                                <a class="btn-marcar-feito" title="Entregue">
                                    <i class="bi bi-check-all" style="font-size: 30px"></i>
                                </a>
                            </div>
                            <div v-else-if="!dadosModal.ativo" class="mt-1">
                                <span class="text-muted">Pedido inativo</span>
                            </div>
                            <div v-else class="mt-1">
                                <button class="btn btn-sm btn-outline-success"
                                        @click.prevent="marcarEntregaRetiradaComoRealizada(dadosModal.dados.pedido_id, false)">
                                    <i class="bi bi-check2 me-1"></i> Marcar como entregue
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Detalhes se for Retirada -->
                    <div class="row g-3" v-else>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Bairro / Local de Retirada:</span>
                            <span class="fw-bold text-dark">@{{ dadosModal.entrega_retirada.bairro }}</span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Data:</span>
                            <span class="fw-bold text-dark">@{{ dadosModal.entrega_retirada.data }}</span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Período / Hora:</span>
                            <span class="fw-bold text-dark">
                                @{{ dadosModal.entrega_retirada.periodo || '-' }}
                                <span v-if="dadosModal.entrega_retirada.horas">(@{{ dadosModal.entrega_retirada.horas.substring(0, 5) }})</span>
                            </span>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small d-block">Retirada:</span>
                            <div v-if="dadosModal.entrega_retirada.realizada" class="d-flex align-items-center">
                                <a class="btn-marcar-feito" title="Retirado">
                                    <i class="bi bi-check-all" style="font-size: 30px"></i>
                                </a>
                            </div>
                            <div v-else-if="!dadosModal.ativo" class="mt-1">
                                <span class="text-muted">Pedido inativo</span>
                            </div>
                            <div v-else class="mt-1">
                                <button class="btn btn-sm btn-outline-success"
                                        @click.prevent="marcarEntregaRetiradaComoRealizada(dadosModal.dados.pedido_id, true)">
                                    <i class="bi bi-check2 me-1"></i> Marcar como retirado
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Seção 3: Itens do Pedido -->
            <div class="card" style="border: 1.5px solid #d1d5db; border-radius: 10px;">
                <div class="card-header bg-white border-bottom fw-bold text-dark py-2 px-3 d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-box-seam text-secondary me-1"></i> Itens do Pedido</span>
                    <span class="badge bg-secondary" v-if="dadosModal.produtos">
                        @{{ dadosModal.produtos.length }} produto(s)
                    </span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0 text-center">
                            <thead class="bg-light">
                            <tr>
                                <th style="width: 100px;">Qtd</th>
                                <th class="text-start">Produto</th>
                                <th>Sabor</th>
                                <th>Tamanho</th>
                                <th style="width: 240px;">Produção</th>
                            </tr>
                            </thead>
                            <tbody>
                            <tr v-if="!dadosModal.produtos || dadosModal.produtos.length === 0">
                                <td colspan="5" class="py-3 text-muted">Nenhum item encontrado.</td>
                            </tr>
                            <tr v-else v-for="(produto, idx) in dadosModal.produtos" :key="produto.pivot && produto.pivot.id ? produto.pivot.id : (produto.id + '-' + idx)">
                                <td class="fw-bold">@{{ produto.pivot.quantidade }}</td>
                                <td class="text-start">
                                    <span>@{{ produto.tipo_produto ? produto.tipo_produto.descricao : '-' }}</span>
                                    <span v-if="produto.pivot && produto.pivot.pronta_entrega" class="badge-vendas badge-vendas-primary badge-vendas-sm ms-2">
                                        <i class="bi bi-lightning-charge-fill"></i> Pronta entrega
                                    </span>
                                </td>
                                <td>@{{ produto.sabor ? produto.sabor.descricao : '-' }}</td>
                                <td>@{{ produto.tamanho ? produto.tamanho.descricao : '-' }}</td>
                                <td>
                                    <div v-if="!dadosModal.ativo" class="d-flex align-items-center justify-content-center">
                                        <span class="text-muted">-</span>
                                    </div>
                                    <div v-else-if="produto.pivot.produzido" class="d-flex align-items-center justify-content-center">
                                        <span class="text-success fw-bold" title="Produto feito">
                                            <i class="bi bi-check-all" style="font-size: 1.7125rem;"></i>
                                        </span>
                                    </div>
                                    <div v-else class="d-flex align-items-center justify-content-center">
                                        <button class="btn btn-sm btn-outline-success"
                                                @click.prevent="marcarProdutoComoFeito(dadosModal.dados.pedido_id, produto.id, produto.pivot ? produto.pivot.id : null)">
                                            <i class="bi bi-check2 me-1"></i> Produto feito
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal-footer-custom d-flex justify-content-between align-items-center flex-wrap gap-2 p-3 border-top">
            <div class="d-flex flex-wrap gap-2">
                <template v-if="dadosModal.ativo">
                    <button v-if="!dadosModal.produzido" class="btn btn-primary"
                            @click.prevent="marcarPedidoComoFeito(dadosModal.dados.pedido_id)">
                        <i class="bi bi-check2-circle me-1"></i> Marcar como feito
                    </button>
                    <button v-if="!dadosModal.pago" class="btn btn-success"
                            @click.prevent="marcarPedidoComoPago(dadosModal.dados.pedido_id)">
                        <i class="bi bi-cash-coin me-1"></i> Marcar como pago
                    </button>
                </template>
                <button v-else class="btn btn-success"
                        @click.prevent="ativarPedido(dadosModal.dados.pedido_id)">
                    <i class="bi bi-check-circle me-1"></i> Ativar pedido
                </button>
            </div>
            <div>
                <button type="button" class="btn btn-fechar" @click="fecharModal">
                    Fechar
                </button>
            </div>
        </div>
    </div>
</div>
