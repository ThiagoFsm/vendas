<script>
export default {
    name: "criar-pedido",
    props: ['pedidoId', 'clienteId'],
    data() {
        return {
            isEditing: false,
            pedidoAtivo: true,
            pedidoRealizado: false,
            isLoading: false,
            salvando: false,
            cliente: null,
            produtos: [],
            tipoProdutos: [],
            sabores: [],
            tamanhos: [],
            vendedores: [],
            bairros: [],
            prontaEntregaDisponivel: {},
            prontaEntregaOriginalPedido: {},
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
                origem: '',
                bairro_id: '',
                rua: '',
                numero: '',
                data: '',
                periodo: '',
                horas: '',
                valor_uber: '0,00'
            },
            entrega: {
                origem: '',
                entregador_id: '',
                bairro_id: '',
                rua: '',
                numero: '',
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
            valor_antecipado: '0,00',
            valor_total_itens: 0.00,
            valor_total_pedido: 0.00,
            modalEditarPreco: false,
            indiceItemEditandoPreco: null,
            unidadesEditandoPreco: []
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
        nomeCliente: {
            get() {
                return this.cliente ? (this.cliente.nome || '') : '';
            },
            set(valor) {
                if (this.cliente) {
                    this.$set(this.cliente, 'nome', valor);
                }
            }
        },

        itemEditandoPreco() {
            if (this.indiceItemEditandoPreco === null || this.indiceItemEditandoPreco === undefined) {
                return null;
            }
            return this.itens_pedido[this.indiceItemEditandoPreco] || null;
        },

        subtotalModalEditarPreco() {
            return Number(
                this.unidadesEditandoPreco
                    .reduce((acc, u) => acc + this.parseMoeda(u.valor), 0)
                    .toFixed(2)
            );
        },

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
        parseMoeda(valor) {
            if (typeof valor === 'number') {
                return Number.isNaN(valor) ? 0 : valor;
            }
            if (typeof valor !== 'string') {
                return 0;
            }
            const limpo = valor.replace(/R\$/g, '').replace(/\s+/g, '').trim();
            if (!limpo) return 0;

            const normalizado = limpo.includes(',')
                ? limpo.replace(/\./g, '').replace(',', '.')
                : limpo;

            const numero = parseFloat(normalizado);
            return Number.isNaN(numero) ? 0 : numero;
        },

        formatarMoeda(valor) {
            const numero = this.parseMoeda(valor);
            return numero.toLocaleString('pt-BR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        },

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
                    this.prontaEntregaDisponivel = response.data.prontaEntregaDisponivel || {};
                    if (response.data.cliente) {
                        this.cliente = response.data.cliente;
                    }

                    const tipoPadrao = this.tipoProdutoPadrao();
                    if (tipoPadrao !== '') {
                        this.item.tipo_produto_id = tipoPadrao;
                        this.$nextTick(() => {
                            $('#item_produto').val(String(tipoPadrao)).trigger('change.select2');
                        });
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

                this.pedidoAtivo = pedido.ativo !== undefined ? Boolean(pedido.ativo) : true;
                this.pedidoRealizado = Boolean(pedido.entrega_retirada && pedido.entrega_retirada.realizada);

                if (pedido.cliente) {
                    this.cliente = {
                        ...pedido.cliente,
                        vendedor: pedido.cliente.vendedor || this.cliente?.vendedor || null
                    };
                }

                if (Array.isArray(pedido.produtos)) {
                    const mapaOriginalPE = {};
                    this.itens_pedido = pedido.produtos.map(p => {
                        const qtd = p.pivot ? Number(p.pivot.quantidade) : 1;
                        const pivotValorUnitario = p.pivot && p.pivot.valor_unitario !== undefined && p.pivot.valor_unitario !== null
                            ? Number(p.pivot.valor_unitario)
                            : null;
                        const unitVal = pivotValorUnitario !== null && !Number.isNaN(pivotValorUnitario)
                            ? pivotValorUnitario
                            : (Number(p.valor_produto) || 0);
                        const ehProntaEntrega = p.pivot ? Boolean(p.pivot.pronta_entrega) : false;

                        if (ehProntaEntrega) {
                            mapaOriginalPE[p.id] = (mapaOriginalPE[p.id] || 0) + qtd;
                        }

                        return {
                            pivot_id: p.pivot && p.pivot.id ? Number(p.pivot.id) : null,
                            origem_pivot_id: null,
                            produto_id: p.id,
                            produto: p.tipo_produto ? p.tipo_produto.descricao : (p.descricao || ''),
                            sabor: p.sabor ? p.sabor.descricao : '',
                            tamanho: p.tamanho ? p.tamanho.descricao : '',
                            quantidade: qtd,
                            produzido: p.pivot ? !!p.pivot.produzido : false,
                            produzido_original: p.pivot ? (!!p.pivot.produzido && !ehProntaEntrega) : false,
                            pronta_entrega: ehProntaEntrega,
                            valor_unitario: unitVal,
                            valor: Number((qtd * unitVal).toFixed(2))
                        };
                    });
                    this.prontaEntregaOriginalPedido = mapaOriginalPE;
                    this.listar = this.itens_pedido.length > 0;
                    this.valor_total_itens = this.itens_pedido.reduce((acc, item) => acc + Number(item.valor), 0);
                }

                this.valor_antecipado = this.formatarMoeda(pedido.valor_antecipado ?? 0);
                this.valor_total_pedido = this.parseMoeda(pedido.valor_total ?? 0);

                const formatDate = (dateStr) => {
                    if (!dateStr) return '';
                    return dateStr.split('T')[0];
                };

                if (pedido.entrega_retirada) {
                    const er = pedido.entrega_retirada;
                    const tipoModel = pedido.entrega_retirada_type || '';
                    const isRetirada = tipoModel.includes('Retirada') || (!tipoModel && !er.entregador_id && !er.rua && !er.bairro_id && er.valor_uber === undefined);

                    if (isRetirada) {
                        this.entrega_retirada = 'retirada';
                        this.retirada = {
                            bairro: er.bairro || '',
                            data: formatDate(er.data),
                            periodo: er.periodo || '',
                            horas: er.horas ? er.horas.substring(0, 5) : ''
                        };
                    } else if (er.entregador_id) {
                        this.entrega_retirada = 'entrega';
                        this.entrega = {
                            origem: er.origem || '',
                            entregador_id: er.entregador_id || '',
                            bairro_id: er.bairro_id || '',
                            rua: er.rua || '',
                            numero: er.numero || '',
                            data: formatDate(er.data),
                            periodo: er.periodo || '',
                            horas: er.horas ? er.horas.substring(0, 5) : ''
                        };
                    } else {
                        this.entrega_retirada = 'uber';
                        this.uber = {
                            origem: er.origem || '',
                            bairro_id: er.bairro_id || '',
                            rua: er.rua || '',
                            numero: er.numero || '',
                            data: formatDate(er.data),
                            periodo: er.periodo || '',
                            horas: er.horas ? er.horas.substring(0, 5) : '',
                            valor_uber: this.formatarMoeda(er.valor_uber ?? 0)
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
            const valorUber = this.entrega_retirada === 'uber'
                ? this.parseMoeda(this.uber.valor_uber)
                : 0;
            this.valor_total_pedido = Number(((Number(this.valor_total_itens) || 0) + valorUber).toFixed(2));
        },

        quantidadeProntaEntregaRestante(produtoId) {
            const pid = Number(produtoId);
            const estoqueBanco = Number(this.prontaEntregaDisponivel[pid] || 0);
            const originalDoPedido = Number(this.prontaEntregaOriginalPedido[pid] || 0);
            const alocadoNoForm = this.itens_pedido
                .filter(i => Number(i.produto_id) === pid && Boolean(i.pronta_entrega))
                .reduce((acc, i) => acc + Number(i.quantidade || 0), 0);

            return Math.max(0, estoqueBanco + originalDoPedido - alocadoNoForm);
        },

        inserirOuSomarItem(produtoEncontrado, qtd, produzido, prontaEntrega) {
            const unitVal = Number(produtoEncontrado.valor_produto) || 0;
            const valorTotal = Number((qtd * unitVal).toFixed(2));
            const itemExistente = this.itens_pedido.find(
                i => Number(i.produto_id) === Number(produtoEncontrado.id) &&
                    Boolean(i.pronta_entrega) === Boolean(prontaEntrega) &&
                    Boolean(i.produzido) === Boolean(produzido) &&
                    Math.abs((Number(i.valor_unitario) || 0) - unitVal) < 0.001
            );

            if (itemExistente) {
                this.$set(itemExistente, 'quantidade', Number(itemExistente.quantidade) + qtd);
                this.$set(itemExistente, 'valor', Number((Number(itemExistente.valor) + valorTotal).toFixed(2)));
                this.valor_total_itens = Number((this.valor_total_itens + valorTotal).toFixed(2));
                return true;
            }

            this.itens_pedido.push({
                pivot_id: null,
                origem_pivot_id: null,
                produto_id: produtoEncontrado.id,
                produto: produtoEncontrado.tipo_produto ? produtoEncontrado.tipo_produto.descricao : '',
                sabor: produtoEncontrado.sabor ? produtoEncontrado.sabor.descricao : '',
                tamanho: produtoEncontrado.tamanho ? produtoEncontrado.tamanho.descricao : '',
                quantidade: qtd,
                valor_unitario: unitVal,
                valor: valorTotal,
                produzido: Boolean(produzido),
                produzido_original: false,
                pronta_entrega: Boolean(prontaEntrega)
            });
            this.valor_total_itens = Number((this.valor_total_itens + valorTotal).toFixed(2));
            return false;
        },

        async adicionarItem() {
            if (!this.item.tipo_produto_id || !this.item.sabor_id || !this.item.tamanho_id || !this.item.quantidade) {
                window.Toast.fire({ icon: 'warning', title: 'Preencha todos os campos do item.' });
                return;
            }

            const qtd = Number(this.item.quantidade);
            if (!Number.isInteger(qtd) || qtd < 1) {
                window.Toast.fire({ icon: 'warning', title: 'Informe uma quantidade inteira maior ou igual a 1.' });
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

            const disponivelPE = this.pedidoAtivo ? this.quantidadeProntaEntregaRestante(produtoEncontrado.id) : 0;

            if (disponivelPE > 0) {
                const usarTudoPE = disponivelPE >= qtd;
                const qtdPE = usarTudoPE ? qtd : disponivelPE;
                const qtdNormal = qtd - qtdPE;

                const texto = usarTudoPE
                    ? `Há ${disponivelPE} unidade(s) deste produto à pronta entrega. Deseja usar ${qtdPE} unidade(s) da pronta entrega?`
                    : `Há ${disponivelPE} unidade(s) deste produto à pronta entrega. Deseja usar ${qtdPE} da pronta entrega e deixar ${qtdNormal} para produção?`;

                const decisao = await Swal.fire({
                    title: 'Item disponível à pronta entrega',
                    text: texto,
                    icon: 'question',
                    showDenyButton: true,
                    showCancelButton: true,
                    confirmButtonColor: '#0d6efd',
                    denyButtonColor: '#212529',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: usarTudoPE
                        ? `Usar ${qtdPE} da pronta entrega`
                        : `Usar ${qtdPE} pronta entrega + ${qtdNormal} produção`,
                    denyButtonText: 'Produzir tudo normalmente',
                    cancelButtonText: 'Cancelar'
                });

                if (decisao.isDismissed) {
                    return;
                }

                if (decisao.isConfirmed) {
                    this.inserirOuSomarItem(produtoEncontrado, qtdPE, true, true);
                    if (qtdNormal > 0) {
                        this.inserirOuSomarItem(produtoEncontrado, qtdNormal, false, false);
                    }
                    window.Toast.fire({
                        icon: 'success',
                        title: qtdNormal > 0
                            ? `${qtdPE}x à pronta entrega e ${qtdNormal}x para produção adicionados.`
                            : `${qtdPE}x à pronta entrega adicionado ao pedido.`
                    });
                } else {
                    const somado = this.inserirOuSomarItem(produtoEncontrado, qtd, false, false);
                    window.Toast.fire({
                        icon: somado ? 'info' : 'success',
                        title: somado ? 'Quantidade do item somada ao pedido.' : 'Item adicionado ao pedido.'
                    });
                }
            } else {
                const somado = this.inserirOuSomarItem(produtoEncontrado, qtd, false, false);
                window.Toast.fire({
                    icon: somado ? 'info' : 'success',
                    title: somado ? 'Quantidade do item somada ao pedido.' : 'Item adicionado ao pedido.'
                });
            }

            this.listar = true;
            this.limparCamposItem();
        },

        recalcularTotalItens() {
            this.valor_total_itens = Number(
                this.itens_pedido
                    .reduce((acc, item) => acc + (Number(item.valor) || 0), 0)
                    .toFixed(2)
            );
        },

        abrirModalEditarPreco(index) {
            if (!this.isEditing) return;
            const item = this.itens_pedido[index];
            if (!item) return;

            const qtd = Math.max(1, Number(item.quantidade) || 1);
            const valorUnitarioAtual = Number(item.valor_unitario) || (Number(item.valor) / qtd) || 0;
            const valorFormatado = this.formatarMoeda(valorUnitarioAtual);

            this.indiceItemEditandoPreco = index;
            this.unidadesEditandoPreco = Array.from({ length: qtd }, () => ({
                valor: valorFormatado
            }));
            this.modalEditarPreco = true;
        },

        fecharModalEditarPreco() {
            this.modalEditarPreco = false;
            this.indiceItemEditandoPreco = null;
            this.unidadesEditandoPreco = [];
        },

        confirmarEdicaoPreco() {
            const index = this.indiceItemEditandoPreco;
            const item = index !== null ? this.itens_pedido[index] : null;
            if (!item) {
                this.fecharModalEditarPreco();
                return;
            }

            const valoresParseados = [];
            for (let i = 0; i < this.unidadesEditandoPreco.length; i++) {
                const valorNum = Number(this.parseMoeda(this.unidadesEditandoPreco[i].valor).toFixed(2));
                if (!valorNum || valorNum <= 0) {
                    const label = this.unidadesEditandoPreco.length === 1
                        ? 'O valor unitário'
                        : `O valor da Unidade ${i + 1}`;
                    window.Toast?.fire({
                        icon: 'warning',
                        title: `${label} deve ser maior que zero.`
                    });
                    return;
                }
                valoresParseados.push(valorNum);
            }

            // Agrupa unidades que ficaram com o mesmo valor mantendo a ordem de aparição
            const grupos = [];
            valoresParseados.forEach((valorUnitario) => {
                const existente = grupos.find(g => Math.abs(g.valor_unitario - valorUnitario) < 0.001);
                if (existente) {
                    existente.quantidade += 1;
                } else {
                    grupos.push({ valor_unitario: valorUnitario, quantidade: 1 });
                }
            });

            const pivotPrincipal = item.pivot_id ? Number(item.pivot_id) : null;
            const origemCompartilhada = pivotPrincipal || (item.origem_pivot_id ? Number(item.origem_pivot_id) : null);

            const novasLinhas = grupos.map((grupo, idxGrupo) => ({
                ...item,
                pivot_id: idxGrupo === 0 ? pivotPrincipal : null,
                origem_pivot_id: idxGrupo === 0 ? (pivotPrincipal ? null : origemCompartilhada) : origemCompartilhada,
                quantidade: grupo.quantidade,
                valor_unitario: grupo.valor_unitario,
                valor: Number((grupo.quantidade * grupo.valor_unitario).toFixed(2))
            }));

            this.itens_pedido.splice(index, 1, ...novasLinhas);
            this.recalcularTotalItens();
            this.fecharModalEditarPreco();

            window.Toast?.fire({
                icon: 'success',
                title: novasLinhas.length > 1
                    ? 'Valores atualizados e unidades separadas por preço.'
                    : 'Valor unitário atualizado.'
            });
        },

        excluirItem(index) {
            const item = this.itens_pedido[index];
            if (item) {
                if (this.isEditing && item.produzido) {
                    window.Toast?.fire({
                        icon: 'info',
                        title: 'Item já produzido: será enviado para Pronta Entrega ao salvar o pedido.'
                    });
                }
                this.valor_total_itens = Math.max(0, Number((this.valor_total_itens - Number(item.valor)).toFixed(2)));
                this.itens_pedido.splice(index, 1);
            }

            if (this.itens_pedido.length === 0) {
                this.listar = false;
            }
        },

        tipoProdutoPadrao() {
            return Array.isArray(this.tipoProdutos) && this.tipoProdutos.length === 1
                ? this.tipoProdutos[0].id
                : '';
        },

        limparCamposItem() {
            const tipoPadrao = this.tipoProdutoPadrao();
            this.item.tipo_produto_id = tipoPadrao;
            this.item.sabor_id = '';
            this.item.tamanho_id = '';
            this.item.quantidade = '';
            this.$nextTick(() => {
                $('#item_produto').val(tipoPadrao !== '' ? String(tipoPadrao) : '').trigger('change.select2');
                $('#item_sabor').val('').trigger('change.select2');
                $('#item_tamanho').val('').trigger('change.select2');
            });
        },

        limparFormulario() {
            this.limparCamposItem();
            this.itens_pedido = [];
            this.listar = false;
            this.valor_total_itens = 0;
            this.valor_antecipado = '0,00';
            this.entrega_retirada = '';
            this.resetarDadosEntrega('');
            this.recalcularTotal();
        },

        retirada_entrega() {
            if (this.entrega_retirada === 'uber') {
                const valorUber = this.parseMoeda(this.uber.valor_uber);
                return {
                    ...this.uber,
                    valor_uber: valorUber > 0 ? valorUber : null
                };
            }
            if (this.entrega_retirada === 'retirada') return { ...this.retirada };
            if (this.entrega_retirada === 'entrega') return { ...this.entrega };
            return null;
        },

        resetarDadosEntrega(tipoSelecionado) {
            if (this.isLoading) return;
            if (tipoSelecionado !== 'uber') {
                this.uber = { origem: '', bairro_id: '', rua: '', numero: '', data: '', periodo: '', horas: '', valor_uber: '0,00' };
            }
            if (tipoSelecionado !== 'entrega') {
                this.entrega = { origem: '', entregador_id: '', bairro_id: '', rua: '', numero: '', data: '', periodo: '', horas: '' };
            }
            if (tipoSelecionado !== 'retirada') {
                this.retirada = { bairro: '', data: '', periodo: '', horas: '' };
            }
        },

        validarEntregaRetirada() {
            if (!this.entrega_retirada) {
                window.Toast?.fire({ icon: 'warning', title: 'Selecione a modalidade (Uber, Retirada ou Entrega).' });
                return false;
            }

            if (this.entrega_retirada === 'uber') {
                if (!this.uber.origem) {
                    window.Toast?.fire({ icon: 'warning', title: 'Selecione de onde o Uber sairá (Jacy ou Tiradentes).' });
                    return false;
                }
                if (!this.uber.bairro_id) {
                    window.Toast?.fire({ icon: 'warning', title: 'Selecione o bairro para o envio por Uber.' });
                    return false;
                }
            }

            if (this.entrega_retirada === 'retirada') {
                if (!this.retirada.bairro) {
                    window.Toast?.fire({ icon: 'warning', title: 'Selecione o bairro da retirada.' });
                    return false;
                }
            }

            if (this.entrega_retirada === 'entrega') {
                if (!this.entrega.origem) {
                    window.Toast?.fire({ icon: 'warning', title: 'Selecione de onde a entrega sairá (Jacy ou Tiradentes).' });
                    return false;
                }
                if (!this.entrega.entregador_id) {
                    window.Toast?.fire({ icon: 'warning', title: 'Selecione o entregador responsável.' });
                    return false;
                }
            }

            return true;
        },

        async inativarPedido() {
            if (!this.isEditing || !this.pedidoId || this.salvando || this.pedidoRealizado) return;

            const result = await Swal.fire({
                title: 'Inativar pedido?',
                text: `Deseja inativar o pedido #${this.pedidoId}? Itens já produzidos irão para a pronta entrega, os demais sairão da produção e o pedido poderá ser reativado depois pelo filtro de inativos.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sim, inativar',
                cancelButtonText: 'Cancelar'
            });

            if (!result.isConfirmed) return;

            this.salvando = true;
            try {
                const response = await axios.post(`/vendas/pedidos/${this.pedidoId}/inativar`);
                const msgSucesso = response.data?.message || 'Pedido inativado com sucesso!';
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
                    title: 'Erro ao inativar pedido.',
                    text: error.response?.data?.message || error.message
                });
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
                window.Toast?.fire({ icon: 'warning', title: 'Cliente não identificado. Cadastre um cliente antes de salvar o pedido.' });
                return;
            }

            if (this.isEditing && (!this.cliente?.nome || !this.cliente.nome.trim())) {
                window.Toast?.fire({ icon: 'warning', title: 'Informe o nome do cliente.' });
                return;
            }

            if (this.itens_pedido.length === 0) {
                window.Toast?.fire({ icon: 'warning', title: 'Adicione pelo menos um item ao pedido.' });
                return;
            }

            if (!this.validarEntregaRetirada()) {
                return;
            }

            let valorAntecipado = this.parseMoeda(this.valor_antecipado);
            const valorTotal = Number(this.valor_total_pedido) || 0;

            if (valorAntecipado > valorTotal + 0.001) {
                const diferenca = Number((valorAntecipado - valorTotal).toFixed(2));
                const decisao = await Swal.fire({
                    title: 'Valor antecipado maior que o total',
                    text: `O valor antecipado (R$ ${this.formatarMoeda(valorAntecipado)}) é maior que o total do pedido (R$ ${this.formatarMoeda(valorTotal)}) — diferença de R$ ${this.formatarMoeda(diferenca)}. Como deseja salvar?`,
                    icon: 'warning',
                    showDenyButton: true,
                    showCancelButton: true,
                    confirmButtonColor: '#198754',
                    denyButtonColor: '#0d6efd',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: `Ajustar antecipado para R$ ${this.formatarMoeda(valorTotal)}`,
                    denyButtonText: `Manter R$ ${this.formatarMoeda(valorAntecipado)} (troco/crédito)`,
                    cancelButtonText: 'Cancelar'
                });

                if (decisao.isDismissed) {
                    return;
                }

                if (decisao.isConfirmed) {
                    valorAntecipado = valorTotal;
                    this.valor_antecipado = this.formatarMoeda(valorTotal);
                }
            }

            this.salvando = true;

            try {
                const payload = {
                    pedidoId: this.pedidoId || null,
                    cliente: this.cliente,
                    pedido: this.itens_pedido,
                    tipo_entrega_retirada: this.entrega_retirada,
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
                const erros = error.response?.data?.errors;
                const primeiroErro = erros ? Object.values(erros).flat()[0] : null;
                window.Toast?.fire({
                    icon: 'error',
                    title: this.isEditing ? 'Erro ao atualizar pedido.' : 'Erro ao criar pedido.',
                    text: primeiroErro || error.response?.data?.message || error.message
                });
            }
        }
    }
}
</script>
