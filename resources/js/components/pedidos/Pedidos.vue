<script>
    import { marcarComoFeito } from '../../funcoes/pedidos';
    export default {
        name: "Pedidos",
        props: ['rota_pedidos', 'rota_criar_cliente', 'rota_store', 'vendedores_lista'],
        data() {
            return {
                pedidos: [],
                termoPesquisa: '',
                filtroVendedor: '',
                filtroProducao: '',
                carregando: false,
                modal: false,
                dadosModal: {}
            }
        },

        async mounted() {
            await this.buscarPedidos();
        },

        computed: {
            vendedores() {
                const mapa = new Map();
                if (Array.isArray(this.vendedores_lista)) {
                    this.vendedores_lista.forEach(v => {
                        if (v && v.id) {
                            mapa.set(v.id, v.nome);
                        }
                    });
                }
                if (Array.isArray(this.pedidos)) {
                    this.pedidos.forEach(p => {
                        if (p.cliente && p.cliente.vendedor && p.cliente.vendedor.id && !mapa.has(p.cliente.vendedor.id)) {
                            mapa.set(p.cliente.vendedor.id, p.cliente.vendedor.nome);
                        }
                    });
                }
                return Array.from(mapa, ([id, nome]) => ({ id, nome })).sort((a, b) => a.nome.localeCompare(b.nome));
            },

            hasFiltrosAtivos() {
                return Boolean(this.termoPesquisa || this.filtroVendedor || this.filtroProducao);
            },

            tipoEntregaModal() {
                const er = this.dadosModal?.entrega_retirada;
                const tipoModel = this.dadosModal?.entrega_retirada_type || '';
                if (!er) return null;
                if (tipoModel.includes('Retirada')) return 'retirada';
                if (er.entregador_id) return 'entrega';
                if (tipoModel.includes('Entrega') || er.rua || er.bairro_id || er.valor_uber !== null && er.valor_uber !== undefined) {
                    return 'uber';
                }
                return 'retirada';
            },

            pedidosFiltrados() {
                return this.pedidos.filter(pedido => {
                    // Filtro por Nome do Cliente
                    if (this.termoPesquisa && this.termoPesquisa.trim()) {
                        const normalizar = (texto) => {
                            return (texto || '')
                                .toLowerCase()
                                .normalize('NFD')
                                .replace(/[\u0300-\u036f]/g, '');
                        };

                        const termo = normalizar(this.termoPesquisa.trim());
                        const nomeCliente = normalizar(pedido.cliente?.nome);
                        if (!nomeCliente.includes(termo)) {
                            return false;
                        }
                    }

                    // Filtro por Vendedor
                    if (this.filtroVendedor) {
                        const vendedorId = pedido.cliente?.vendedor?.id;
                        if (String(vendedorId) !== String(this.filtroVendedor)) {
                            return false;
                        }
                    }

                    // Filtro por Produção / Pronta Entrega
                    if (this.filtroProducao === 'feito' && !pedido.produzido) {
                        return false;
                    }
                    if (this.filtroProducao === 'a_fazer' && pedido.produzido) {
                        return false;
                    }
                    if (this.filtroProducao === 'pronta_entrega' && !this.temProntaEntrega(pedido)) {
                        return false;
                    }

                    return true;
                });
            }
        },

        methods: {
            temProntaEntrega(pedido) {
                return Array.isArray(pedido?.produtos) && pedido.produtos.some(p => Boolean(p.pivot && p.pivot.pronta_entrega));
            },

            calcularEstorno(valorTotal, valorAntecipado) {
                const total = parseFloat(valorTotal) || 0;
                const antecipado = parseFloat(valorAntecipado) || 0;
                const diff = Number((antecipado - total).toFixed(2));
                return diff > 0 ? diff : 0;
            },

            formatarValor(valor) {
                if (valor === null || valor === undefined || valor === '') return 'R$ 0,00';
                const num = parseFloat(valor);
                if (Number.isNaN(num)) return 'R$ 0,00';
                return num.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
            },

            formatarData(dataStr) {
                if (!dataStr) return '-';
                if (typeof dataStr === 'string' && dataStr.includes('-')) {
                    const partes = dataStr.split('T')[0].split('-');
                    if (partes.length === 3) {
                        return `${partes[2]}/${partes[1]}/${partes[0]}`;
                    }
                }
                return dataStr;
            },

            limparFiltros() {
                this.termoPesquisa = '';
                this.filtroVendedor = '';
                this.filtroProducao = '';
            },

            async buscarPedidos() {
                this.carregando = true;
                try {
                    const endpoint = this.rota_pedidos || '/vendas/pedidos';
                    const response = await axios.get(endpoint);
                    this.pedidos = response.data || [];
                } catch (error) {
                    window.Toast.fire({
                        icon: 'error',
                        title: 'Erro ao carregar lista de pedidos.'
                    });
                } finally {
                    this.carregando = false;
                }
            },

            criarPedido() {
                window.location.href = `${this.rota_criar_cliente}`;
            },

            async detalhesPedido(pedido_id) {
                try {
                    const endpoint = this.rota_pedidos ? `${this.rota_pedidos}/${pedido_id}` : `/vendas/pedidos/${pedido_id}`;
                    const response = await axios.get(endpoint);

                    const produtos = response?.data?.produtos || [];
                    const todosProdutosProduzidos = produtos.length > 0 &&
                        produtos.every(p => Boolean(p.pivot && p.pivot.produzido));

                    const entregaRetirada = response?.data?.entrega_retirada
                        ? {
                            ...response.data.entrega_retirada,
                            data: this.formatarData(response.data.entrega_retirada.data)
                        }
                        : null;

                    this.dadosModal = {
                        dados: {
                            valor_total: response?.data.valor_total,
                            valor_antecipado: response?.data.valor_antecipado,
                            valor_restante: response?.data.valor_restante,
                            pedido_id: response?.data.id
                        },
                        pago: Boolean(response?.data.pago),
                        produzido: Boolean(response?.data.produzido || todosProdutosProduzidos),
                        nome_cliente: response?.data.cliente?.nome,
                        entrega_retirada_type: response?.data.entrega_retirada_type || '',
                        entrega_retirada: entregaRetirada,
                        produtos: produtos
                    };
                    this.modal = true;

                } catch (error) {
                    window.Toast.fire({ icon: 'error', title: 'Erro ao buscar dados' });
                }
            },

            fecharModal() {
                this.modal = false;
            },

            marcarPedidoComoPago(pedido_id) {
                Swal.fire({
                    title: 'Confirmar pagamento?',
                    text: "Confirmar o pagamento total deste pedido?",
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: 'lightgreen',
                    cancelButtonColor: '#1f2937',
                    confirmButtonText: '<span style="color: black">Confirmar</span>',
                    cancelButtonText: 'Cancelar'
                }).then(async (result) => {
                    if (result.isConfirmed) {
                        try {
                            Swal.showLoading();

                            const endpoint = this.rota_pedidos ? `${this.rota_pedidos}/${pedido_id}/pagar` : `/vendas/pedidos/${pedido_id}/pagar`;
                            const response = await axios.post(endpoint);

                            window.Toast.fire({
                                icon: 'success',
                                title: response?.data?.message || 'Pedido pago com sucesso!'
                            });

                            await this.detalhesPedido(pedido_id);
                            await this.buscarPedidos();

                        } catch (error) {
                            window.Toast.fire({
                                icon: 'error',
                                title: 'Erro ao atualizar pedido.',
                                text: error?.response?.data?.message || 'Erro interno no servidor.'
                            });
                        }
                    }
                });
            },

            async marcarPedidoComoFeito(pedido_id) {
                Swal.fire({
                    title: 'Marcar pedido como feito?',
                    text: "Confirmar a produção de todos os itens deste pedido?",
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: 'lightgreen',
                    cancelButtonColor: '#1f2937',
                    confirmButtonText: '<span style="color: black">Confirmar</span>',
                    cancelButtonText: 'Cancelar'
                }).then(async (result) => {
                    if (result.isConfirmed) {
                        try {
                            Swal.showLoading();

                            const endpoint = this.rota_pedidos ? `${this.rota_pedidos}/${pedido_id}/produzir` : `/vendas/pedidos/${pedido_id}/produzir`;
                            const response = await axios.post(endpoint);

                            window.Toast.fire({
                                icon: 'success',
                                title: response?.data?.message || 'Pedido marcado como feito com sucesso!'
                            });

                            await this.detalhesPedido(pedido_id);
                            await this.buscarPedidos();

                        } catch (error) {
                            window.Toast.fire({
                                icon: 'error',
                                title: 'Erro ao atualizar pedido.',
                                text: error?.response?.data?.message || 'Erro interno no servidor.'
                            });
                        }
                    }
                });
            },

            async marcarProdutoComoFeito(pedido_id, produto_id) {
                Swal.fire({
                    title: 'Marcar produto como feito?',
                    text: "Confirmar a produção deste produto?",
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: 'lightgreen',
                    cancelButtonColor: '#1f2937',
                    confirmButtonText: '<span style="color: black">Confirmar</span>',
                    cancelButtonText: 'Cancelar'
                }).then(async (result) => {
                    if (result.isConfirmed) {
                        const ok = await marcarComoFeito(pedido_id, produto_id);
                        if (ok) {
                            await this.detalhesPedido(pedido_id);
                            await this.buscarPedidos();
                        }
                    }
                });
            },

            async marcarEntregaRetiradaComoRealizada(pedido_id, isRetirada = false) {
                const produtos = Array.isArray(this.dadosModal?.produtos) ? this.dadosModal.produtos : [];
                const todosItensProntos = produtos.length > 0
                    ? produtos.every(p => Boolean(p.pivot && p.pivot.produzido))
                    : Boolean(this.dadosModal?.produzido);
                const pedidoProduzido = Boolean(this.dadosModal?.produzido) && todosItensProntos;

                if (!pedidoProduzido) {
                    const acao = isRetirada ? 'marcar como retirado' : 'marcar como entregue';
                    window.Toast.fire({
                        icon: 'warning',
                        title: `Não é possível ${acao}: todos os itens do pedido precisam estar produzidos primeiro.`
                    });
                    return;
                }

                const titulo = isRetirada ? 'Marcar como retirado?' : 'Marcar como entregue?';
                const texto = isRetirada
                    ? 'Confirmar que este pedido foi retirado?'
                    : 'Confirmar que este pedido foi entregue?';

                Swal.fire({
                    title: titulo,
                    text: texto,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: 'lightgreen',
                    cancelButtonColor: '#1f2937',
                    confirmButtonText: '<span style="color: black">Confirmar</span>',
                    cancelButtonText: 'Cancelar'
                }).then(async (result) => {
                    if (result.isConfirmed) {
                        try {
                            Swal.showLoading();

                            const endpoint = this.rota_pedidos
                                ? `${this.rota_pedidos}/${pedido_id}/entregar-retirar`
                                : `/vendas/pedidos/${pedido_id}/entregar-retirar`;
                            const response = await axios.post(endpoint);

                            window.Toast.fire({
                                icon: 'success',
                                title: response?.data?.message || (isRetirada ? 'Pedido marcado como retirado com sucesso!' : 'Pedido marcado como entregue com sucesso!')
                            });

                            await this.detalhesPedido(pedido_id);
                            await this.buscarPedidos();

                        } catch (error) {
                            window.Toast.fire({
                                icon: 'error',
                                title: 'Erro ao atualizar pedido.',
                                text: error?.response?.data?.message || 'Erro interno no servidor.'
                            });
                        }
                    }
                });
            },

            editarPedido(pedidoId) {
                const endpoint = this.rota_pedidos ? `${this.rota_pedidos}/${pedidoId}/edit` : `/vendas/pedidos/${pedidoId}/edit`;
                window.location.href = endpoint;
            },

            excluirPedido(pedido_id) {
                Swal.fire({
                    title: 'Excluir pedido?',
                    text: `Deseja realmente excluir o pedido #${pedido_id}? Esta ação não pode ser desfeita.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Sim, excluir',
                    cancelButtonText: 'Cancelar'
                }).then(async (result) => {
                    if (!result.isConfirmed) return;

                    try {
                        const endpoint = this.rota_pedidos ? `${this.rota_pedidos}/${pedido_id}/destroy` : `/vendas/pedidos/${pedido_id}/destroy`;
                        await axios.post(endpoint);

                        window.Toast.fire({
                            icon: 'success',
                            title: 'Pedido excluído com sucesso!'
                        });

                        await this.buscarPedidos();
                    } catch (error) {
                        window.Toast.fire({
                            icon: 'error',
                            title: 'Não foi possível excluir o pedido.',
                            text: error.response?.data?.message || 'Erro interno no servidor.'
                        });
                    }
                });
            }
        }
    }
</script>
