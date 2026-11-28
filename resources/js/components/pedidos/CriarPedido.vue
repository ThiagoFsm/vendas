<script>
export default {
    name: "criar-pedido",
    props: ['pedidoId', 'clienteId'],
    data() {
        return {
            isEditing: false,
            isLoading: false,
            salvando: false,
            cliente: null,
            produtos: [],
            tipoProdutos: [],
            sabores: [],
            tamanhos: [],
            vendedores: [],
            bairros: [],
            item: {
                tipo_produto_id: '',
                sabor_id: '',
                tamanho_id: '',
                quantidade: ''
            },
            itens_pedido: [],
            listar: false,
            entrega_retirada: '',
            uber: {
                bairro_id: '',
                rua: '',
                numero: '',
                data: '',
                periodo: '',
                horas: '',
                valor_uber: '0,00'
            },
            entrega: {
                entregador_id: '',
                data: '',
                periodo: '',
                horas: ''
            },
            retirada: {
                bairro: '',
                data: '',
                periodo: '',
                horas: ''
            },
            valor_antecipado: 0.00,
            valor_total_itens: 0.00,
            valor_total_pedido: 0.00
        }
    },

    async mounted() {
        await this.carregarDependencias();

        if (this.pedidoId) {
            this.isEditing = true;
            await this.carregarPedidoParaEdicao(this.pedidoId);
        }
    },

    computed: {
        saboresFiltrados() {
            if (!this.item.tipo_produto_id) {
                return [];
            }

            const tipoIdSelecionado = Number(this.item.tipo_produto_id);
            const produtosDoTipo = this.produtos.filter(p => {
                const tipoId = p.tipo_produto_id || p.tipo_produto?.id;
                return Number(tipoId) === tipoIdSelecionado;
            });

            const saborIdsVinculados = new Set(
                produtosDoTipo
                    .map(p => Number(p.sabor_id || p.sabor?.id))
                    .filter(Boolean)
            );

            if (this.sabores && this.sabores.length > 0) {
                return this.sabores.filter(s => saborIdsVinculados.has(Number(s.id)));
            }

            const saboresMap = new Map();
            produtosDoTipo.forEach(p => {
                if (p.sabor && !saboresMap.has(p.sabor.id)) {
                    saboresMap.set(p.sabor.id, p.sabor);
                }
            });

            return Array.from(saboresMap.values());
        },

        tamanhosFiltrados() {
            if (!this.item.tipo_produto_id) {
                return [];
            }

            const tipoIdSelecionado = Number(this.item.tipo_produto_id);
            const saborIdSelecionado = this.item.sabor_id ? Number(this.item.sabor_id) : null;

            const produtosDoTipo = this.produtos.filter(p => {
                const tipoId = Number(p.tipo_produto_id || p.tipo_produto?.id);
                const saborId = Number(p.sabor_id || p.sabor?.id);

                if (tipoId !== tipoIdSelecionado) {
                    return false;
                }

                if (saborIdSelecionado && saborId !== saborIdSelecionado) {
                    return false;
                }

                return true;
            });

            const tamanhoIdsVinculados = new Set(
                produtosDoTipo
                    .map(p => Number(p.tamanho_id || p.tamanho?.id))
                    .filter(Boolean)
            );

            if (this.tamanhos && this.tamanhos.length > 0) {
                return this.tamanhos.filter(t => tamanhoIdsVinculados.has(Number(t.id)));
            }

            const tamanhosMap = new Map();
            produtosDoTipo.forEach(p => {
                if (p.tamanho && !tamanhosMap.has(p.tamanho.id)) {
                    tamanhosMap.set(p.tamanho.id, p.tamanho);
                }
            });

            return Array.from(tamanhosMap.values());
        }
    },

    watch: {
        'item.tipo_produto_id'(novoTipo, antigoTipo) {
            if (novoTipo !== antigoTipo) {
                const saborAindaValido = this.saboresFiltrados.some(
                    s => Number(s.id) === Number(this.item.sabor_id)
                );
                if (!saborAindaValido) {
                    this.item.sabor_id = '';
                }

                const tamanhoAindaValido = this.tamanhosFiltrados.some(
                    t => Number(t.id) === Number(this.item.tamanho_id)
                );
                if (!tamanhoAindaValido) {
                    this.item.tamanho_id = '';
                }

                this.$nextTick(() => {
                    $('#item_sabor').val(this.item.sabor_id).trigger('change.select2');
                    $('#item_tamanho').val(this.item.tamanho_id).trigger('change.select2');
                });
            }
        },

        'item.sabor_id'(novoSabor, antigoSabor) {
            if (novoSabor !== antigoSabor) {
                const tamanhoAindaValido = this.tamanhosFiltrados.some(
                    t => Number(t.id) === Number(this.item.tamanho_id)
                );
                if (!tamanhoAindaValido) {
                    this.item.tamanho_id = '';
                }

                this.$nextTick(() => {
                    $('#item_tamanho').val(this.item.tamanho_id).trigger('change.select2');
                });
            }
        },

        valor_total_itens() {
            this.recalcularTotal();
        },

        'uber.valor_uber'() {
            this.recalcularTotal();
        },

        entrega_retirada(novoValor) {
            this.resetarDadosEntrega(novoValor);
            this.recalcularTotal();
        },
    },

    methods: {
        async carregarDependencias() {
            try {
                const endpoint = this.clienteId
                    ? `/vendas/pedidos/${this.clienteId}/dependencias`
                    : '/vendas/pedidos/dependencias';
                const response = await axios.get(endpoint);
                if (response.data) {
                    this.produtos = response.data.produtos || [];
                    this.tipoProdutos = response.data.tipoProdutos || [];
                    this.sabores = response.data.sabores || [];
                    this.tamanhos = response.data.tamanhos || [];
                    this.vendedores = response.data.vendedores || [];
                    this.bairros = response.data.bairros || [];
                    if (response.data.cliente) {
                        this.cliente = response.data.cliente;
                    }
                }
            } catch (error) {
                window.Toast.fire({ icon: 'error', title: 'Erro ao carregar dados do formulário.' });
            }
        },

        async carregarPedidoParaEdicao(id) {
            this.isLoading = true;
            try {
                const response = await axios.get(`/vendas/pedidos/${id}`);
                const pedido = response.data;
                if (!pedido) return;

                this.cliente = pedido.cliente;

                if (Array.isArray(pedido.produtos)) {
                    this.itens_pedido = pedido.produtos.map(p => {
                        const qtd = p.pivot ? Number(p.pivot.quantidade) : 1;
                        const unitVal = Number(p.valor_produto) || 0;
                        return {
                            produto_id: p.id,
                            produto: p.tipo_produto ? p.tipo_produto.descricao : (p.descricao || ''),
                            sabor: p.sabor ? p.sabor.descricao : '',
                            tamanho: p.tamanho ? p.tamanho.descricao : '',
                            quantidade: qtd,
                            produzido: p.pivot ? !!p.pivot.produzido : false,
                            valor: qtd * unitVal
                        };
                    });
                    this.listar = this.itens_pedido.length > 0;
                    this.valor_total_itens = this.itens_pedido.reduce((acc, item) => acc + Number(item.valor), 0);
                }

                this.valor_antecipado = pedido.valor_antecipado ?? 0;
                this.valor_total_pedido = pedido.valor_total ?? 0;

                const formatDate = (dateStr) => {
                    if (!dateStr) return '';
                    return dateStr.split('T')[0];
                };

                if (pedido.entrega_retirada) {
                    const er = pedido.entrega_retirada;
                    if (er.valor_uber > 0 || (er.bairro_id && er.rua)) {
                        this.entrega_retirada = 'uber';
                        this.uber = {
                            bairro_id: er.bairro_id || '',
                            rua: er.rua || '',
                            numero: er.numero || '',
                            data: formatDate(er.data),
                            periodo: er.periodo || '',
                            horas: er.horas ? er.horas.substring(0, 5) : '',
                            valor_uber: er.valor_uber || '0,00'
                        };
                    } else if (er.entregador_id) {
                        this.entrega_retirada = 'entrega';
                        this.entrega = {
                            entregador_id: er.entregador_id || '',
                            data: formatDate(er.data),
                            periodo: er.periodo || '',
                            horas: er.horas ? er.horas.substring(0, 5) : ''
                        };
                    } else {
                        this.entrega_retirada = 'retirada';
                        this.retirada = {
                            bairro: er.bairro || '',
                            data: formatDate(er.data),
                            periodo: er.periodo || '',
                            horas: er.horas ? er.horas.substring(0, 5) : ''
                        };
                    }
                }
            } catch (error) {
                window.Toast.fire({ icon: 'error', title: 'Erro ao carregar dados do pedido.' });
            } finally {
                this.$nextTick(() => {
                    this.isLoading = false;
                    this.recalcularTotal();
                });
            }
        },

        recalcularTotal() {
            let valorUber = 0;
            if (this.entrega_retirada === 'uber' && this.uber.valor_uber) {
                if (typeof this.uber.valor_uber === 'number') {
                    valorUber = this.uber.valor_uber;
                } else {
                    const valorString = String(this.uber.valor_uber);
                    valorUber = parseFloat(valorString.replace(/\./g, '').replace(',', '.')) || 0;
                }
            }
            this.valor_total_pedido = (Number(this.valor_total_itens) || 0) + valorUber;
        },

        adicionarItem() {
            if (!this.item.tipo_produto_id || !this.item.sabor_id || !this.item.tamanho_id || !this.item.quantidade) {
                window.Toast.fire({ icon: 'warning', title: 'Preencha todos os campos do item.' });
                return;
            }

            const produtoEncontrado = this.produtos.find(p =>
                Number(p.tipo_produto_id || p.tipo_produto?.id) === Number(this.item.tipo_produto_id) &&
                Number(p.sabor_id || p.sabor?.id) === Number(this.item.sabor_id) &&
                Number(p.tamanho_id || p.tamanho?.id) === Number(this.item.tamanho_id)
            );

            if (!produtoEncontrado) {
                window.Toast.fire({ icon: 'error', title: 'Produto com esta combinação não encontrado no catálogo.' });
                return;
            }

            const qtd = Number(this.item.quantidade);
            const valorTotal = qtd * Number(produtoEncontrado.valor_produto);

            // Se o item (produto, sabor e tamanho) já estiver na lista, soma a quantidade e o valor
            const itemExistente = this.itens_pedido.find(
                i => Number(i.produto_id) === Number(produtoEncontrado.id)
            );

            if (itemExistente) {
                this.$set(itemExistente, 'quantidade', Number(itemExistente.quantidade) + qtd);
                this.$set(itemExistente, 'valor', Number(itemExistente.valor) + valorTotal);
                this.valor_total_itens += valorTotal;
                window.Toast.fire({ icon: 'info', title: 'Quantidade do item somada ao pedido.' });
            } else {
                const item = {
                    produto_id: produtoEncontrado.id,
                    produto: produtoEncontrado.tipo_produto ? produtoEncontrado.tipo_produto.descricao : '',
                    sabor: produtoEncontrado.sabor ? produtoEncontrado.sabor.descricao : '',
                    tamanho: produtoEncontrado.tamanho ? produtoEncontrado.tamanho.descricao : '',
                    quantidade: qtd,
                    valor: valorTotal,
                    produzido: false
                };

                this.itens_pedido.push(item);
                this.valor_total_itens += valorTotal;
                window.Toast.fire({ icon: 'success', title: 'Item adicionado ao pedido.' });
            }

            this.listar = true;
            this.limparCamposItem();
        },

        excluirItem(index) {
            const item = this.itens_pedido[index];
            if (item) {
                this.valor_total_itens -= Number(item.valor);
                this.itens_pedido.splice(index, 1);
            }

            if (this.itens_pedido.length === 0) {
                this.listar = false;
            }
        },

        limparCamposItem() {
            this.item.tipo_produto_id = '';
            this.item.sabor_id = '';
            this.item.tamanho_id = '';
            this.item.quantidade = '';
            this.$nextTick(() => {
                $('#item_produto').val('').trigger('change.select2');
                $('#item_sabor').val('').trigger('change.select2');
                $('#item_tamanho').val('').trigger('change.select2');
            });
        },

        retirada_entrega() {
            if (this.entrega_retirada === 'uber') return this.uber;
            if (this.entrega_retirada === 'retirada') return this.retirada;
            if (this.entrega_retirada === 'entrega') return this.entrega;
            return null;
        },

        resetarDadosEntrega(tipoSelecionado) {
            if (this.isLoading) return;
            if (tipoSelecionado !== 'uber') {
                this.uber = { bairro_id: '', rua: '', numero: '', data: '', periodo: '', horas: '', valor_uber: '0,00' };
            }
            if (tipoSelecionado !== 'entrega') {
                this.entrega = { entregador_id: '', data: '', periodo: '', horas: '' };
            }
            if (tipoSelecionado !== 'retirada') {
                this.retirada = { bairro: '', data: '', periodo: '', horas: '' };
            }
        },

        async cancelarPedido() {
            if (this.salvando) return;

            const result = await Swal.fire({
                title: this.isEditing ? 'Cancelar edição?' : 'Cancelar pedido?',
                text: this.isEditing
                    ? 'As alterações não salvas serão descartadas.'
                    : 'Os dados do cliente e do pedido não serão salvos.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sim, cancelar',
                cancelButtonText: 'Continuar editando'
            });

            if (!result.isConfirmed) return;

            try {
                await axios.post('/vendas/pedidos/cancelar-criacao');
            } catch (error) {
                // Mesmo em caso de falha na limpeza da sessão, redireciona para a listagem
            }

            window.location.assign('/vendas/pedidos');
        },

        async salvarPedido() {
            if (this.salvando) return;

            const temClienteValido = Boolean(
                this.cliente && (this.cliente.id || (this.cliente.nome && this.cliente.vendedor_id))
            );

            if (!temClienteValido) {
                window.Toast?.fire({ icon: 'warning', title: 'Cliente não identificado.' });
                return;
            }

            if (this.itens_pedido.length === 0) {
                window.Toast?.fire({ icon: 'warning', title: 'Adicione pelo menos um item ao pedido.' });
                return;
            }

            let valorAntecipado = this.valor_antecipado;
            if (typeof valorAntecipado === 'string') {
                valorAntecipado = parseFloat(valorAntecipado.replace(/\./g, '').replace(',', '.')) || 0;
            }

            this.salvando = true;

            try {
                const payload = {
                    pedidoId: this.pedidoId || null,
                    cliente: this.cliente,
                    pedido: this.itens_pedido,
                    entrega_retirada: this.retirada_entrega(),
                    valor_antecipado: valorAntecipado,
                    valor_total: this.valor_total_pedido
                };

                const url = this.isEditing && this.pedidoId
                    ? `/vendas/pedidos/${this.pedidoId}/store`
                    : '/vendas/pedidos/store';

                const response = await axios.post(url, payload);

                const msgSucesso = response.data?.message || (this.isEditing
                    ? 'Pedido atualizado com sucesso!'
                    : 'Pedido criado com sucesso!');

                const redirectUrl = response.data?.redirect || '/vendas/pedidos';

                try {
                    sessionStorage.setItem('toast_success', msgSucesso);
                } catch (e) {
                    // Ignora erro caso sessionStorage esteja indisponível
                }

                window.location.assign(redirectUrl);

            } catch (error) {
                this.salvando = false;
                window.Toast?.fire({
                    icon: 'error',
                    title: this.isEditing ? 'Erro ao atualizar pedido.' : 'Erro ao criar pedido.',
                    text: error.response?.data?.message || error.message
                });
            }
        }
    }
}
</script>
