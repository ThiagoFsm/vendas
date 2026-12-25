<script>
    import { marcarComoFeito } from '../../funcoes/pedidos';
    export default {
        name: "Pedidos",
        props: ['rota_pedidos', 'rota_exportar_pdf', 'rota_criar_cliente', 'rota_store', 'vendedores_lista'],
        data() {
            return {
                pedidos: [],
                termoPesquisa: '',
                filtroVendedor: '',
                filtroStatus: 'ativo',
                filtroProducao: '',
                carregando: false,
                exportandoPdf: false,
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
                return Boolean(
                    this.termoPesquisa ||
                    this.filtroVendedor ||
                    this.filtroProducao ||
                    this.filtroStatus !== 'ativo'
                );
            },

            modalAguardandoConfirmacao() {
                if (!this.dadosModal || !this.dadosModal.dados) return false;
                return this.aguardandoConfirmacao({
                    ativo: this.dadosModal.ativo,
                    pago: this.dadosModal.pago,
                    valor_antecipado: this.dadosModal.dados.valor_antecipado
                });
            },

            tipoEntregaModal() {
                return this.tipoEntregaRetirada(this.dadosModal);
            },

            pedidosFiltrados() {
                return this.pedidos.filter(pedido => {
                    // Filtro por Status (Ativos / Inativos / Todos)
                    if (this.filtroStatus === 'ativo' && !pedido.ativo) {
                        return false;
                    }
                    if (this.filtroStatus === 'inativo' && pedido.ativo) {
                        return false;
                    }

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
            },

            resumoPedidosFiltrados() {
                return this.pedidosFiltrados.reduce((acc, pedido) => {
                    acc.total_pedidos += 1;
                    acc.total_qtd += Number(pedido.quantidade_itens) || 0;
                    acc.total_valor = Number((acc.total_valor + (parseFloat(pedido.valor_total) || 0)).toFixed(2));
                    acc.total_pago = Number((acc.total_pago + (parseFloat(pedido.valor_antecipado) || 0)).toFixed(2));
                    acc.total_restante = Number((acc.total_restante + (parseFloat(pedido.valor_restante) || 0)).toFixed(2));
                    return acc;
                }, {
                    total_pedidos: 0,
                    total_qtd: 0,
                    total_valor: 0,
                    total_pago: 0,
                    total_restante: 0
                });
            }
        },

        methods: {
            tipoEntregaRetirada(pedido) {
                const er = pedido?.entrega_retirada;
                const tipoModel = pedido?.entrega_retirada_type || '';
                if (!er) return null;
                if (tipoModel.includes('Retirada')) return 'retirada';
                if (er.entregador_id) return 'entrega';
                if (tipoModel.includes('Entrega') || er.rua || er.bairro_id || (er.valor_uber !== null && er.valor_uber !== undefined)) {
                    return 'uber';
                }
                return 'retirada';
            },

            labelEntregaRetirada(pedido) {
                const tipo = this.tipoEntregaRetirada(pedido);
                if (tipo === 'retirada') return 'À retirar';
                if (tipo === 'uber') return 'Uber';
                if (tipo === 'entrega') return 'À entregar';
                return '-';
            },

            temProntaEntrega(pedido) {
                return Array.isArray(pedido?.produtos) && pedido.produtos.some(p => Boolean(p.pivot && p.pivot.pronta_entrega));
            },

            pedidoRealizado(pedido) {
                return Boolean(pedido?.entrega_retirada && pedido.entrega_retirada.realizada);
            },

            aguardandoConfirmacao(pedido) {
                if (!pedido) return false;
                const ativo = pedido.ativo !== undefined ? Boolean(pedido.ativo) : true;
                if (!ativo || Boolean(pedido.pago)) return false;
                return (parseFloat(pedido.valor_antecipado) || 0) <= 0;
            },

            calcularTroco(valorTotal, valorAntecipado) {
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
                this.filtroStatus = 'ativo';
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

            async exportarPdf() {
                if (this.exportandoPdf || this.pedidosFiltrados.length === 0) {
                    return;
                }

                this.exportandoPdf = true;
                try {
                    const endpoint = this.rota_exportar_pdf || '/vendas/pedidos/exportar-pdf';
                    const response = await axios.get(endpoint, {
                        params: {
                            termo: this.termoPesquisa || undefined,
                            vendedor_id: this.filtroVendedor || undefined,
                            status: this.filtroStatus || 'ativo',
                            producao: this.filtroProducao || undefined,
                        },
                        responseType: 'blob',
                    });

                    const disposition = response.headers?.['content-disposition'] || '';
                    const matchNome = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/i);
                    const nomeArquivo = matchNome && matchNome[1]
                        ? matchNome[1].replace(/['"]/g, '')
                        : 'pedidos.pdf';

                    const blob = new Blob([response.data], { type: 'application/pdf' });
                    const url = window.URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = url;
                    link.setAttribute('download', nomeArquivo);
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.URL.revokeObjectURL(url);
                } catch (error) {
                    window.Toast.fire({
                        icon: 'error',
                        title: 'Erro ao gerar o PDF de pedidos.'
                    });
                } finally {
                    this.exportandoPdf = false;
                }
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

                    const ativo = response?.data.ativo !== undefined ? Boolean(response?.data.ativo) : true;

                    this.dadosModal = {
                        dados: {
                            valor_total: response?.data.valor_total,
                            valor_antecipado: response?.data.valor_antecipado,
                            valor_restante: response?.data.valor_restante,
                            pedido_id: response?.data.id
                        },
                        ativo: ativo,
                        pago: Boolean(response?.data.pago),
                        produzido: ativo && Boolean(response?.data.produzido || todosProdutosProduzidos),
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

            ativarPedido(pedido_id) {
                Swal.fire({
                    title: 'Ativar pedido?',
                    text: `Deseja ativar o pedido #${pedido_id}? Ele voltará a aparecer nas listagens de pedidos ativos, produção, entregas e retiradas.`,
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
                                ? `${this.rota_pedidos}/${pedido_id}/ativar`
                                : `/vendas/pedidos/${pedido_id}/ativar`;
                            const response = await axios.post(endpoint);

                            window.Toast.fire({
                                icon: 'success',
                                title: response?.data?.message || 'Pedido ativado com sucesso!'
                            });

                            await this.detalhesPedido(pedido_id);
                            await this.buscarPedidos();

                        } catch (error) {
                            window.Toast.fire({
                                icon: 'error',
                                title: 'Erro ao ativar pedido.',
                                text: error?.response?.data?.message || 'Erro interno no servidor.'
                            });
                        }
                    }
                });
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

            async marcarProdutoComoFeito(pedido_id, produto_id, pedido_produto_id = null) {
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
                        const ok = await marcarComoFeito(pedido_id, produto_id, pedido_produto_id);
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

            excluirPedido(pedidoOuId) {
                const pedidoObj = typeof pedidoOuId === 'object' && pedidoOuId !== null ? pedidoOuId : null;
                const pedido_id = pedidoObj ? pedidoObj.id : pedidoOuId;

                if (pedidoObj && this.pedidoRealizado(pedidoObj)) {
                    const acao = pedidoObj.entrega_retirada_type && pedidoObj.entrega_retirada_type.includes('Retirada')
                        ? 'retirado'
                        : 'entregue';
                    window.Toast.fire({
                        icon: 'warning',
                        title: `Não é possível excluir um pedido que já foi ${acao}.`
                    });
                    return;
                }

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
                        const response = await axios.post(endpoint);

                        window.Toast.fire({
                            icon: response?.data?.action === 'deactivated' ? 'info' : 'success',
                            title: response?.data?.message || 'Pedido excluído com sucesso!'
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
