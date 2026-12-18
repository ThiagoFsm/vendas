<script>
export default {
    name: "Configuracoes",
    props: ['rota_configuracoes', 'rota_salvar', 'rota_novo_item'],

    data() {
        return {
            abaAtiva: 'tipos',
            abas: [
                {
                    id: 'tipos',
                    titulo: 'Tipos de Produtos',
                    descricao: 'Gerencie quais categorias aparecem no cardápio.'
                },
                {
                    id: 'produtos',
                    titulo: 'Produtos',
                    descricao: 'Ative ou inative os produtos disponíveis para venda.'
                },
                {
                    id: 'sabores',
                    titulo: 'Sabores',
                    descricao: 'Gerencie quais sabores ficam ativos no catálogo.'
                },
                {
                    id: 'tamanhos',
                    titulo: 'Tamanhos',
                    descricao: 'Gerencie os tamanhos disponíveis para os produtos.'
                },
                {
                    id: 'valores',
                    titulo: 'Valores',
                    descricao: 'Atualize os valores de venda dos produtos cadastrados.'
                },
                {
                    id: 'bairros',
                    titulo: 'Bairros',
                    descricao: 'Cadastre e visualize os bairros disponíveis para entregas por Uber.'
                }
            ],

            carregando: false,
            salvando: false,
            criandoItem: false,
            modalNovoItem: false,

            termoBusca: '',
            filtroTipoProduto: '',

            tipoProdutos: [],
            produtos: [],
            sabores: [],
            tamanhos: [],
            bairros: [],

            snapshotOriginal: {
                tipoProdutos: {},
                produtos: {},
                sabores: {},
                tamanhos: {}
            },

            novoItem: {
                tipo_item: 'tipo_produto',
                descricao: '',
                tipo_produto_id: '',
                sabor_id: '',
                tamanho_id: '',
                valor_produto: '',
                ativo: true
            },

            tiposAtivadosPorDependencia: [],

            modalDependencias: {
                aberto: false,
                processando: false,
                tituloProduto: '',
                dependencias: [],
                onConfirmar: null,
                onCancelar: null
            },

            permitirSaidaSemConfirmacao: false,

            modalConfirmarValores: {
                aberto: false,
                salvando: false,
                tipo: null,
                destinoUrl: null,
                destinoAba: null
            }
        };
    },

    async mounted() {
        document.addEventListener('click', this.aoClicarLinkNavegacao, true);
        window.addEventListener('beforeunload', this.aoAntesDeSairDaPagina);
        await this.carregarDados();
    },

    beforeDestroy() {
        document.removeEventListener('click', this.aoClicarLinkNavegacao, true);
        window.removeEventListener('beforeunload', this.aoAntesDeSairDaPagina);
    },

    computed: {
        abaAtual() {
            return this.abas.find(aba => aba.id === this.abaAtiva) || this.abas[0];
        },

        placeholderNovoItem() {
            if (this.novoItem.tipo_item === 'tipo_produto') return 'Ex.: Bolos Caseiros';
            if (this.novoItem.tipo_item === 'sabor') return 'Ex.: Torta de Morango';
            if (this.novoItem.tipo_item === 'tamanho') return 'Ex.: Travessa M';
            if (this.novoItem.tipo_item === 'bairro') return 'Ex.: Jardim dos Estados';
            return '';
        },

        tipoProdutosAtivosNovoItem() {
            return this.tipoProdutos.filter(tipo => Boolean(this.snapshotOriginal.tipoProdutos[tipo.id]));
        },

        saboresAtivosNovoItem() {
            return this.sabores.filter(sabor => Boolean(this.snapshotOriginal.sabores[sabor.id]));
        },

        tamanhosAtivosNovoItem() {
            return this.tamanhos.filter(tamanho => Boolean(this.snapshotOriginal.tamanhos[tamanho.id]));
        },

        produtosFiltrados() {
            return this.produtos.filter(produto => {
                if (this.filtroTipoProduto && String(produto.tipo_produto_id) !== String(this.filtroTipoProduto)) {
                    return false;
                }

                if (this.termoBusca && this.termoBusca.trim()) {
                    const termo = this.normalizarTexto(this.termoBusca);
                    const tipo = this.normalizarTexto(produto.tipo_produto?.descricao);
                    const sabor = this.normalizarTexto(produto.sabor?.descricao);
                    const tamanho = this.normalizarTexto(produto.tamanho?.descricao);

                    if (!tipo.includes(termo) && !sabor.includes(termo) && !tamanho.includes(termo)) {
                        return false;
                    }
                }

                return true;
            });
        },

        saboresFiltrados() {
            if (!this.termoBusca || !this.termoBusca.trim()) {
                return this.sabores;
            }

            const termo = this.normalizarTexto(this.termoBusca);
            return this.sabores.filter(sabor => this.normalizarTexto(sabor.descricao).includes(termo));
        },

        bairrosFiltrados() {
            if (!this.termoBusca || !this.termoBusca.trim()) {
                return this.bairros;
            }

            const termo = this.normalizarTexto(this.termoBusca);
            return this.bairros.filter(bairro => this.normalizarTexto(bairro.descricao).includes(termo));
        },

        alteracoesPendentes() {
            const tipoProdutos = this.tipoProdutos
                .filter(item => Boolean(item.ativo) !== Boolean(this.snapshotOriginal.tipoProdutos[item.id]))
                .map(item => ({ id: item.id, ativo: Boolean(item.ativo) }));

            const sabores = this.sabores
                .filter(item => Boolean(item.ativo) !== Boolean(this.snapshotOriginal.sabores[item.id]))
                .map(item => ({ id: item.id, ativo: Boolean(item.ativo) }));

            const tamanhos = this.tamanhos
                .filter(item => Boolean(item.ativo) !== Boolean(this.snapshotOriginal.tamanhos[item.id]))
                .map(item => ({ id: item.id, ativo: Boolean(item.ativo) }));

            const produtos = [];
            this.produtos.forEach(item => {
                const original = this.snapshotOriginal.produtos[item.id];
                if (!original) return;

                const ativoAtual = Boolean(item.ativo);
                const valorAtual = this.parseValor(item.valor_editavel);
                const ativoMudou = ativoAtual !== Boolean(original.ativo);
                const valorMudou = valorAtual !== null && Math.abs(valorAtual - original.valor) > 0.001;

                if (ativoMudou || valorMudou) {
                    const payload = { id: item.id };
                    if (ativoMudou) payload.ativo = ativoAtual;
                    if (valorMudou) payload.valor_produto = item.valor_editavel;
                    produtos.push(payload);
                }
            });

            return { tipoProdutos, sabores, tamanhos, produtos };
        },

        totalAlteracoesPendentes() {
            const p = this.alteracoesPendentes;
            return p.tipoProdutos.length + p.sabores.length + p.tamanhos.length + p.produtos.length;
        },

        valoresAlterados() {
            const alterados = [];

            this.produtos.forEach(item => {
                const original = this.snapshotOriginal.produtos[item.id];
                if (!original) return;

                const valorAtual = this.parseValor(item.valor_editavel);
                if (valorAtual !== null && Math.abs(valorAtual - original.valor) > 0.001) {
                    alterados.push({
                        id: item.id,
                        sabor: item.sabor?.descricao || 'Sem sabor',
                        tamanho: item.tamanho?.descricao || '',
                        tipo: item.tipo_produto?.descricao || '',
                        valorOriginal: original.valor,
                        valorOriginalFormatado: this.formatarValor(original.valor),
                        valorNovo: valorAtual,
                        valorNovoFormatado: this.formatarValor(valorAtual)
                    });
                }
            });

            return alterados;
        },

        resumoAlteracoesPendentes() {
            const lista = [];

            this.tipoProdutos.forEach(item => {
                const eraAtivo = Boolean(this.snapshotOriginal.tipoProdutos[item.id]);
                const ativoAtual = Boolean(item.ativo);
                if (ativoAtual !== eraAtivo) {
                    lista.push({
                        chave: `tipo-${item.id}`,
                        categoria: 'Tipo de Produto',
                        titulo: item.descricao,
                        subtitulo: '',
                        tipoAlteracao: 'status',
                        de: eraAtivo ? 'Ativo' : 'Inativo',
                        para: ativoAtual ? 'Ativo' : 'Inativo',
                        paraAtivo: ativoAtual
                    });
                }
            });

            this.sabores.forEach(item => {
                const eraAtivo = Boolean(this.snapshotOriginal.sabores[item.id]);
                const ativoAtual = Boolean(item.ativo);
                if (ativoAtual !== eraAtivo) {
                    lista.push({
                        chave: `sabor-${item.id}`,
                        categoria: 'Sabor',
                        titulo: item.descricao,
                        subtitulo: '',
                        tipoAlteracao: 'status',
                        de: eraAtivo ? 'Ativo' : 'Inativo',
                        para: ativoAtual ? 'Ativo' : 'Inativo',
                        paraAtivo: ativoAtual
                    });
                }
            });

            this.tamanhos.forEach(item => {
                const eraAtivo = Boolean(this.snapshotOriginal.tamanhos[item.id]);
                const ativoAtual = Boolean(item.ativo);
                if (ativoAtual !== eraAtivo) {
                    lista.push({
                        chave: `tamanho-${item.id}`,
                        categoria: 'Tamanho',
                        titulo: item.descricao,
                        subtitulo: '',
                        tipoAlteracao: 'status',
                        de: eraAtivo ? 'Ativo' : 'Inativo',
                        para: ativoAtual ? 'Ativo' : 'Inativo',
                        paraAtivo: ativoAtual
                    });
                }
            });

            this.produtos.forEach(item => {
                const original = this.snapshotOriginal.produtos[item.id];
                if (!original) return;

                const sabor = item.sabor?.descricao || 'Sem sabor';
                const tamanho = item.tamanho?.descricao ? ` (${item.tamanho.descricao})` : '';
                const tipo = item.tipo_produto?.descricao || '';
                const titulo = `${sabor}${tamanho}`;

                const eraAtivo = Boolean(original.ativo);
                const ativoAtual = Boolean(item.ativo);
                if (ativoAtual !== eraAtivo) {
                    lista.push({
                        chave: `produto-status-${item.id}`,
                        categoria: 'Produto',
                        titulo,
                        subtitulo: tipo,
                        tipoAlteracao: 'status',
                        de: eraAtivo ? 'Ativo' : 'Inativo',
                        para: ativoAtual ? 'Ativo' : 'Inativo',
                        paraAtivo: ativoAtual
                    });
                }

                const valorAtual = this.parseValor(item.valor_editavel);
                if (valorAtual !== null && Math.abs(valorAtual - original.valor) > 0.001) {
                    lista.push({
                        chave: `produto-valor-${item.id}`,
                        categoria: 'Valor',
                        titulo,
                        subtitulo: tipo,
                        tipoAlteracao: 'valor',
                        de: this.formatarValor(original.valor),
                        para: this.formatarValor(valorAtual),
                        paraAtivo: false
                    });
                }
            });

            return lista;
        }
    },

    methods: {
        normalizarTexto(texto) {
            return (texto || '')
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .trim();
        },

        formatarValor(valor) {
            const num = parseFloat(valor);
            if (Number.isNaN(num)) return '0,00';
            return num.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        parseValor(valor) {
            if (typeof valor === 'number') return valor;
            if (typeof valor !== 'string') return null;

            const limpo = valor.replace(/R\$/g, '').replace(/\s+/g, '').trim();
            if (!limpo) return null;

            const normalizado = limpo.includes(',')
                ? limpo.replace(/\./g, '').replace(',', '.')
                : limpo;

            const numero = parseFloat(normalizado);
            return Number.isNaN(numero) ? null : numero;
        },

        valorProdutoFoiAlterado(produto) {
            const original = this.snapshotOriginal.produtos[produto.id];
            if (!original) return false;

            const valorAtual = this.parseValor(produto.valor_editavel);
            return valorAtual !== null && Math.abs(valorAtual - original.valor) > 0.001;
        },

        aplicarTrocaAba(abaId) {
            this.abaAtiva = abaId;
            this.termoBusca = '';
            this.filtroTipoProduto = '';
        },

        selecionarAba(abaId) {
            if (abaId === this.abaAtiva) return;

            if (this.totalAlteracoesPendentes > 0) {
                this.abrirModalConfirmarValores({
                    tipo: 'aba',
                    destinoAba: abaId
                });
                return;
            }

            this.aplicarTrocaAba(abaId);
        },

        cancelarAlteracoes(silencioso = false) {
            this.tipoProdutos.forEach(item => {
                if (Object.prototype.hasOwnProperty.call(this.snapshotOriginal.tipoProdutos, item.id)) {
                    this.$set(item, 'ativo', Boolean(this.snapshotOriginal.tipoProdutos[item.id]));
                }
            });

            this.sabores.forEach(item => {
                if (Object.prototype.hasOwnProperty.call(this.snapshotOriginal.sabores, item.id)) {
                    this.$set(item, 'ativo', Boolean(this.snapshotOriginal.sabores[item.id]));
                }
            });

            this.tamanhos.forEach(item => {
                if (Object.prototype.hasOwnProperty.call(this.snapshotOriginal.tamanhos, item.id)) {
                    this.$set(item, 'ativo', Boolean(this.snapshotOriginal.tamanhos[item.id]));
                }
            });

            this.produtos.forEach(item => {
                const original = this.snapshotOriginal.produtos[item.id];
                if (!original) return;

                this.$set(item, 'ativo', Boolean(original.ativo));
                this.$set(item, 'valor_editavel', this.formatarValor(original.valor));
            });

            this.tiposAtivadosPorDependencia = [];

            if (silencioso !== true) {
                window.Toast.fire({
                    icon: 'info',
                    title: 'Alterações descartadas.'
                });
            }
        },

        abrirModalConfirmarValores({ tipo, destinoUrl = null, destinoAba = null }) {
            this.modalConfirmarValores = {
                aberto: true,
                salvando: false,
                tipo,
                destinoUrl,
                destinoAba
            };
        },

        fecharModalConfirmarValores() {
            if (this.modalConfirmarValores.salvando) return;

            this.modalConfirmarValores = {
                aberto: false,
                salvando: false,
                tipo: null,
                destinoUrl: null,
                destinoAba: null
            };
        },

        confirmarDescartarValoresESair() {
            if (this.modalConfirmarValores.salvando) return;

            const { tipo, destinoUrl, destinoAba } = this.modalConfirmarValores;
            this.cancelarAlteracoes(true);
            this.fecharModalConfirmarValores();

            if (tipo === 'aba' && destinoAba) {
                this.aplicarTrocaAba(destinoAba);
            } else if (tipo === 'pagina' && destinoUrl) {
                this.permitirSaidaSemConfirmacao = true;
                window.location.href = destinoUrl;
            } else if (tipo === 'novo_item') {
                this.executarAberturaModalNovoItem();
            }
        },

        async confirmarSalvarValoresESair() {
            if (this.modalConfirmarValores.salvando) return;

            const { tipo, destinoUrl, destinoAba } = this.modalConfirmarValores;
            this.modalConfirmarValores.salvando = true;

            const salvo = await this.salvarAlteracoes();

            this.modalConfirmarValores.salvando = false;
            this.fecharModalConfirmarValores();

            if (!salvo) {
                return;
            }

            if (tipo === 'aba' && destinoAba) {
                this.aplicarTrocaAba(destinoAba);
            } else if (tipo === 'pagina' && destinoUrl) {
                this.permitirSaidaSemConfirmacao = true;
                window.location.href = destinoUrl;
            } else if (tipo === 'novo_item') {
                this.executarAberturaModalNovoItem();
            }
        },

        aoClicarLinkNavegacao(event) {
            if (this.permitirSaidaSemConfirmacao || this.totalAlteracoesPendentes === 0 || this.modalConfirmarValores.aberto) {
                return;
            }

            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            const link = event.target?.closest ? event.target.closest('a[href]') : null;
            if (!link) return;

            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
            if (link.target && link.target !== '_self') return;
            if (link.hasAttribute('download')) return;

            const destino = new URL(link.href, window.location.href);
            if (destino.href === window.location.href) return;

            event.preventDefault();
            event.stopPropagation();

            this.abrirModalConfirmarValores({
                tipo: 'pagina',
                destinoUrl: destino.href
            });
        },

        aoAntesDeSairDaPagina(event) {
            if (this.permitirSaidaSemConfirmacao || this.totalAlteracoesPendentes === 0) {
                return;
            }

            event.preventDefault();
            event.returnValue = '';
        },

        tipoSeraInativado(tipo) {
            const eraAtivo = Boolean(this.snapshotOriginal.tipoProdutos[tipo.id]);
            return eraAtivo && !Boolean(tipo.ativo);
        },

        tipoSeraAtivado(tipo) {
            const eraAtivo = Boolean(this.snapshotOriginal.tipoProdutos[tipo.id]);
            return !eraAtivo && Boolean(tipo.ativo) && !this.tiposAtivadosPorDependencia.includes(Number(tipo.id));
        },

        tipoAtivadoPorDependencia(tipo) {
            const eraAtivo = Boolean(this.snapshotOriginal.tipoProdutos[tipo.id]);
            return !eraAtivo && Boolean(tipo.ativo) && this.tiposAtivadosPorDependencia.includes(Number(tipo.id));
        },

        aoAlterarAtivoTipo(tipo) {
            const idNum = Number(tipo.id);
            this.tiposAtivadosPorDependencia = this.tiposAtivadosPorDependencia.filter(id => id !== idNum);
        },

        formatarNomeProduto(produto) {
            const tipo = produto?.tipo_produto?.descricao || '';
            const sabor = produto?.sabor?.descricao || '';
            const tamanho = produto?.tamanho?.descricao || '';
            const base = [tipo, sabor].filter(Boolean).join(' - ');
            return tamanho ? `${base} (${tamanho})` : base;
        },

        obterDependenciasInativasLocal(tipoProdutoId, saborId, tamanhoId) {
            const inativas = [];

            const tipo = this.tipoProdutos.find(t => Number(t.id) === Number(tipoProdutoId));
            if (tipo && !Boolean(tipo.ativo)) {
                inativas.push({
                    chave: 'tipo_produto',
                    rotulo: 'Tipo de Produto',
                    id: Number(tipo.id),
                    descricao: tipo.descricao
                });
            }

            const sabor = this.sabores.find(s => Number(s.id) === Number(saborId));
            if (sabor && !Boolean(sabor.ativo)) {
                inativas.push({
                    chave: 'sabor',
                    rotulo: 'Sabor',
                    id: Number(sabor.id),
                    descricao: sabor.descricao
                });
            }

            const tamanho = this.tamanhos.find(t => Number(t.id) === Number(tamanhoId));
            if (tamanho && !Boolean(tamanho.ativo)) {
                inativas.push({
                    chave: 'tamanho',
                    rotulo: 'Tamanho',
                    id: Number(tamanho.id),
                    descricao: tamanho.descricao
                });
            }

            return inativas;
        },

        abrirModalDependencias({ tituloProduto = '', dependencias = [], onConfirmar = null, onCancelar = null }) {
            this.modalDependencias = {
                aberto: true,
                processando: false,
                tituloProduto,
                dependencias,
                onConfirmar,
                onCancelar
            };
        },

        fecharModalDependencias() {
            this.modalDependencias = {
                aberto: false,
                processando: false,
                tituloProduto: '',
                dependencias: [],
                onConfirmar: null,
                onCancelar: null
            };
        },

        cancelarAtivacaoDependencias() {
            if (this.modalDependencias.processando) return;
            const onCancelar = this.modalDependencias.onCancelar;
            this.fecharModalDependencias();
            if (typeof onCancelar === 'function') {
                onCancelar();
            }
        },

        async confirmarAtivacaoDependencias() {
            if (this.modalDependencias.processando) return;
            const onConfirmar = this.modalDependencias.onConfirmar;
            this.modalDependencias.processando = true;
            try {
                if (typeof onConfirmar === 'function') {
                    await onConfirmar();
                }
            } finally {
                this.fecharModalDependencias();
            }
        },

        aoAlterarAtivoProduto(produto) {
            if (!produto.ativo) {
                return;
            }

            const inativas = this.obterDependenciasInativasLocal(
                produto.tipo_produto_id,
                produto.sabor_id,
                produto.tamanho_id
            );

            if (inativas.length === 0) {
                return;
            }

            this.abrirModalDependencias({
                tituloProduto: this.formatarNomeProduto(produto),
                dependencias: inativas,
                onConfirmar: () => {
                    inativas.forEach(dep => {
                        if (dep.chave === 'tipo_produto') {
                            const tipo = this.tipoProdutos.find(t => Number(t.id) === dep.id);
                            if (tipo) {
                                tipo.ativo = true;
                                if (!Boolean(this.snapshotOriginal.tipoProdutos[tipo.id]) && !this.tiposAtivadosPorDependencia.includes(dep.id)) {
                                    this.tiposAtivadosPorDependencia.push(dep.id);
                                }
                            }
                        } else if (dep.chave === 'sabor') {
                            const sabor = this.sabores.find(s => Number(s.id) === dep.id);
                            if (sabor) {
                                sabor.ativo = true;
                            }
                        } else if (dep.chave === 'tamanho') {
                            const tamanho = this.tamanhos.find(t => Number(t.id) === dep.id);
                            if (tamanho) {
                                tamanho.ativo = true;
                            }
                        }
                    });

                    window.Toast.fire({
                        icon: 'info',
                        title: 'Dependências marcadas como ativas. Clique em "Salvar Alterações" para confirmar.'
                    });
                },
                onCancelar: () => {
                    produto.ativo = false;
                }
            });
        },

        resumoInativacaoTipo(tipoId) {
            const tipoIdNum = Number(tipoId);
            const tiposAtivosRestantes = new Set(
                this.tipoProdutos
                    .filter(t => Boolean(t.ativo))
                    .map(t => Number(t.id))
            );

            const produtosDoTipo = this.produtos.filter(p => Number(p.tipo_produto_id) === tipoIdNum);
            const produtosAtivosDoTipo = produtosDoTipo.filter(p => Boolean(p.ativo)).length;
            const saboresDoTipo = new Set(produtosDoTipo.map(p => Number(p.sabor_id)).filter(Boolean));
            const tamanhosDoTipo = new Set(produtosDoTipo.map(p => Number(p.tamanho_id)).filter(Boolean));

            const produtosEmOutrosTiposAtivos = this.produtos.filter(
                p => tiposAtivosRestantes.has(Number(p.tipo_produto_id))
            );
            const saboresEmOutroTipoAtivo = new Set(
                produtosEmOutrosTiposAtivos.map(p => Number(p.sabor_id)).filter(Boolean)
            );
            const tamanhosEmOutroTipoAtivo = new Set(
                produtosEmOutrosTiposAtivos.map(p => Number(p.tamanho_id)).filter(Boolean)
            );

            let saboresInativar = 0;
            let saboresMantidos = 0;
            saboresDoTipo.forEach(id => {
                const sabor = this.sabores.find(s => Number(s.id) === id);
                if (!sabor || !Boolean(sabor.ativo)) return;

                if (saboresEmOutroTipoAtivo.has(id)) {
                    saboresMantidos += 1;
                } else {
                    saboresInativar += 1;
                }
            });

            let tamanhosInativar = 0;
            tamanhosDoTipo.forEach(id => {
                const tamanho = this.tamanhos.find(t => Number(t.id) === id);
                if (!tamanho || !Boolean(tamanho.ativo)) return;

                if (!tamanhosEmOutroTipoAtivo.has(id)) {
                    tamanhosInativar += 1;
                }
            });

            return {
                produtos: produtosAtivosDoTipo,
                sabores: saboresInativar,
                saboresMantidos,
                tamanhos: tamanhosInativar
            };
        },

        resumoAtivacaoTipo(tipoId) {
            const produtosDoTipo = this.produtos.filter(p => Number(p.tipo_produto_id) === Number(tipoId));
            const saborIdsDoTipo = new Set(produtosDoTipo.map(p => Number(p.sabor_id)).filter(Boolean));
            const tamanhoIdsDoTipo = new Set(produtosDoTipo.map(p => Number(p.tamanho_id)).filter(Boolean));

            const produtosParaAtivar = produtosDoTipo.filter(p => {
                const eraAtivo = Boolean(this.snapshotOriginal.produtos[p.id]?.ativo);
                const sendoInativadoAgora = eraAtivo && !Boolean(p.ativo);
                return !Boolean(p.ativo) && !sendoInativadoAgora;
            }).length;

            const saboresParaAtivar = this.sabores.filter(s => {
                if (!saborIdsDoTipo.has(Number(s.id))) return false;
                const eraAtivo = Boolean(this.snapshotOriginal.sabores[s.id]);
                const sendoInativadoAgora = eraAtivo && !Boolean(s.ativo);
                return !Boolean(s.ativo) && !sendoInativadoAgora;
            }).length;

            const tamanhosParaAtivar = this.tamanhos.filter(t => {
                if (!tamanhoIdsDoTipo.has(Number(t.id))) return false;
                const eraAtivo = Boolean(this.snapshotOriginal.tamanhos[t.id]);
                const sendoInativadoAgora = eraAtivo && !Boolean(t.ativo);
                return !Boolean(t.ativo) && !sendoInativadoAgora;
            }).length;

            return {
                produtos: produtosParaAtivar,
                sabores: saboresParaAtivar,
                tamanhos: tamanhosParaAtivar
            };
        },

        aplicarDados(dados) {
            this.tipoProdutos = (dados.tipoProdutos || []).map(item => ({
                ...item,
                ativo: Boolean(item.ativo)
            }));

            this.sabores = (dados.sabores || []).map(item => ({
                ...item,
                ativo: Boolean(item.ativo)
            }));

            this.tamanhos = (dados.tamanhos || []).map(item => ({
                ...item,
                ativo: Boolean(item.ativo)
            }));

            this.produtos = (dados.produtos || []).map(item => ({
                ...item,
                ativo: Boolean(item.ativo),
                valor_editavel: this.formatarValor(item.valor_produto)
            }));

            this.bairros = (dados.bairros || []).map(item => ({ ...item }));

            const snap = {
                tipoProdutos: {},
                produtos: {},
                sabores: {},
                tamanhos: {}
            };

            this.tipoProdutos.forEach(item => {
                snap.tipoProdutos[item.id] = Boolean(item.ativo);
            });
            this.sabores.forEach(item => {
                snap.sabores[item.id] = Boolean(item.ativo);
            });
            this.tamanhos.forEach(item => {
                snap.tamanhos[item.id] = Boolean(item.ativo);
            });
            this.produtos.forEach(item => {
                snap.produtos[item.id] = {
                    ativo: Boolean(item.ativo),
                    valor: parseFloat(item.valor_produto) || 0
                };
            });

            this.snapshotOriginal = snap;
            this.tiposAtivadosPorDependencia = [];
        },

        async carregarDados() {
            this.carregando = true;
            try {
                const endpoint = this.rota_configuracoes || '/vendas/configuracoes';
                const response = await axios.get(endpoint);
                if (response.data) {
                    this.aplicarDados(response.data);
                }
            } catch (error) {
                window.Toast.fire({
                    icon: 'error',
                    title: 'Erro ao carregar as configurações do catálogo.'
                });
            } finally {
                this.carregando = false;
            }
        },

        async salvarAlteracoes(ativarDependencias = false) {
            const forcarAtivacao = ativarDependencias === true;

            if (this.totalAlteracoesPendentes === 0) {
                window.Toast.fire({
                    icon: 'info',
                    title: 'Nenhuma alteração pendente para salvar.'
                });
                return false;
            }

            const valorInvalido = this.valoresAlterados.find(item => item.valorNovo < 0 || item.valorNovo > 999999.99);
            if (valorInvalido) {
                window.Toast.fire({
                    icon: 'warning',
                    title: valorInvalido.valorNovo < 0
                        ? `O valor de "${valorInvalido.sabor}" não pode ser negativo.`
                        : `O valor de "${valorInvalido.sabor}" não pode ultrapassar R$ 999.999,99.`
                });
                return false;
            }

            if (!forcarAtivacao) {
                const mapaInativas = {};
                const produtosAtivando = this.alteracoesPendentes.produtos.filter(p => p.ativo === true);

                produtosAtivando.forEach(item => {
                    const produto = this.produtos.find(p => Number(p.id) === Number(item.id));
                    if (!produto) return;

                    const inativas = this.obterDependenciasInativasLocal(
                        produto.tipo_produto_id,
                        produto.sabor_id,
                        produto.tamanho_id
                    );

                    inativas.forEach(dep => {
                        mapaInativas[`${dep.chave}:${dep.id}`] = dep;
                    });
                });

                const listaInativas = Object.values(mapaInativas);
                if (listaInativas.length > 0) {
                    const tituloProduto = produtosAtivando.length === 1
                        ? this.formatarNomeProduto(this.produtos.find(p => Number(p.id) === Number(produtosAtivando[0].id)))
                        : '';

                    this.abrirModalDependencias({
                        tituloProduto,
                        dependencias: listaInativas,
                        onConfirmar: () => this.salvarAlteracoes(true)
                    });
                    return false;
                }
            }

            this.salvando = true;
            try {
                const endpoint = this.rota_salvar || '/vendas/configuracoes/salvar';
                const payload = {
                    ...this.alteracoesPendentes,
                    ativar_dependencias: forcarAtivacao,
                    tipos_sem_cascata: this.tiposAtivadosPorDependencia
                };
                const response = await axios.post(endpoint, payload);

                if (response.data?.dados) {
                    this.aplicarDados(response.data.dados);
                }

                window.Toast.fire({
                    icon: 'success',
                    title: response.data?.message || 'Alterações salvas com sucesso!'
                });
                return true;
            } catch (error) {
                if (error.response?.status === 422 && error.response?.data?.requer_ativacao_dependencias) {
                    this.abrirModalDependencias({
                        tituloProduto: '',
                        dependencias: error.response.data.dependencias_inativas || [],
                        onConfirmar: () => this.salvarAlteracoes(true)
                    });
                    return false;
                }

                const msg = error.response?.data?.message || 'Erro ao salvar as alterações.';
                window.Toast.fire({
                    icon: 'error',
                    title: msg
                });
                return false;
            } finally {
                this.salvando = false;
            }
        },

        abrirModalNovoItem() {
            if (this.totalAlteracoesPendentes > 0) {
                this.abrirModalConfirmarValores({ tipo: 'novo_item' });
                return;
            }

            this.executarAberturaModalNovoItem();
        },

        executarAberturaModalNovoItem() {
            const mapaAbaParaTipo = {
                tipos: 'tipo_produto',
                produtos: 'produto',
                sabores: 'sabor',
                tamanhos: 'tamanho',
                valores: 'produto',
                bairros: 'bairro'
            };

            this.novoItem = {
                tipo_item: mapaAbaParaTipo[this.abaAtiva] || 'tipo_produto',
                descricao: '',
                tipo_produto_id: '',
                sabor_id: '',
                tamanho_id: '',
                valor_produto: '',
                ativo: true
            };
            this.modalNovoItem = true;
        },

        fecharModalNovoItem() {
            this.modalNovoItem = false;
            this.criandoItem = false;
        },

        async salvarNovoItem() {
            if (this.novoItem.tipo_item === 'produto') {
                const valorVazio = this.novoItem.valor_produto === '' || this.novoItem.valor_produto === null || this.novoItem.valor_produto === undefined;
                if (!this.novoItem.tipo_produto_id || !this.novoItem.sabor_id || !this.novoItem.tamanho_id || valorVazio) {
                    window.Toast.fire({
                        icon: 'warning',
                        title: 'Preencha todos os campos obrigatórios do produto.'
                    });
                    return;
                }
            } else if (!this.novoItem.descricao || !this.novoItem.descricao.trim()) {
                window.Toast.fire({
                    icon: 'warning',
                    title: 'Informe a descrição do item.'
                });
                return;
            }

            this.criandoItem = true;
            try {
                const endpoint = this.rota_novo_item || '/vendas/configuracoes/novo-item';
                const response = await axios.post(endpoint, this.novoItem);

                if (response.data?.dados) {
                    this.aplicarDados(response.data.dados);
                }

                window.Toast.fire({
                    icon: 'success',
                    title: response.data?.message || 'Item cadastrado com sucesso!'
                });

                this.fecharModalNovoItem();
            } catch (error) {
                const erros = error.response?.data?.errors;
                const primeiroErro = erros ? Object.values(erros).flat()[0] : null;
                const msg = primeiroErro || error.response?.data?.message || 'Erro ao cadastrar item.';
                window.Toast.fire({
                    icon: 'error',
                    title: msg
                });
            } finally {
                this.criandoItem = false;
            }
        }
    }
};
</script>
