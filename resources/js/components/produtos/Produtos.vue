<script>
export default {
    name: "Produtos",
    props: ['rota_produtos', 'rota_dependencias', 'rota_store'],

    data() {
        return {
            produtos: [],
            dependencias: {
                tipoProdutos: [],
                sabores: [],
                tamanhos: []
            },
            carregando: false,
            salvando: false,
            modal: false,
            editando: false,
            produtoIdEditando: null,
            produtoOriginalAtivo: true,
            composicaoBloqueada: false,

            // Filtros e busca
            termoPesquisa: '',
            filtroTipo: '',
            filtroSabor: '',
            filtroStatus: '',

            // Formulário
            form: {
                tipo_produto_id: '',
                sabor_id: '',
                tamanho_id: '',
                todos_tamanhos: false,
                valor_produto: '',
                valores_por_tamanho: {},
                ativo: true
            },

            // Modal de confirmação de dependências inativas
            modalDependencias: {
                aberto: false,
                processando: false,
                tituloProduto: '',
                dependencias: [],
                onConfirmar: null,
                onCancelar: null
            }
        };
    },

    async mounted() {
        await Promise.all([
            this.carregarDependencias(),
            this.buscarProdutos()
        ]);
    },

    computed: {
        hasFiltrosAtivos() {
            return Boolean(this.termoPesquisa || this.filtroTipo || this.filtroSabor || this.filtroStatus);
        },

        tipoProdutosDisponiveis() {
            const lista = Array.isArray(this.dependencias.tipoProdutos) ? this.dependencias.tipoProdutos : [];
            return lista.filter(item => item.ativo !== false || (this.editando && Number(item.id) === Number(this.form.tipo_produto_id)));
        },

        saboresDisponiveis() {
            const lista = Array.isArray(this.dependencias.sabores) ? this.dependencias.sabores : [];
            return lista.filter(item => item.ativo !== false || (this.editando && Number(item.id) === Number(this.form.sabor_id)));
        },

        tamanhosDisponiveis() {
            const lista = Array.isArray(this.dependencias.tamanhos) ? this.dependencias.tamanhos : [];
            return lista.filter(item => item.ativo !== false || (this.editando && Number(item.id) === Number(this.form.tamanho_id)));
        },

        tamanhosPendentesCadastro() {
            return this.tamanhosDisponiveis.filter(tam => !this.tamanhoJaCadastrado(tam.id));
        },

        produtosFiltrados() {
            if (!this.produtos || !Array.isArray(this.produtos)) return [];

            return this.produtos.filter(produto => {
                // 1. Filtro por Termo de Busca (tipo, sabor ou tamanho)
                if (this.termoPesquisa && this.termoPesquisa.trim()) {
                    const normalizar = (texto) => (texto || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                    const termo = normalizar(this.termoPesquisa.trim());

                    const tipo = normalizar(produto.tipo_produto?.descricao);
                    const sabor = normalizar(produto.sabor?.descricao);
                    const tamanho = normalizar(produto.tamanho?.descricao);

                    const match = tipo.includes(termo) || sabor.includes(termo) || tamanho.includes(termo);
                    if (!match) {
                        return false;
                    }
                }

                // 2. Filtro por Tipo de Produto
                if (this.filtroTipo && String(produto.tipo_produto_id) !== String(this.filtroTipo)) {
                    return false;
                }

                // 3. Filtro por Sabor
                if (this.filtroSabor && String(produto.sabor_id) !== String(this.filtroSabor)) {
                    return false;
                }

                // 4. Filtro por Status Ativo/Inativo
                if (this.filtroStatus === 'ativo' && !produto.ativo) {
                    return false;
                }
                if (this.filtroStatus === 'inativo' && produto.ativo) {
                    return false;
                }

                return true;
            });
        }
    },

    watch: {
        'form.todos_tamanhos'(habilitado) {
            if (habilitado) {
                this.form.tamanho_id = '';
                const mapa = {};
                this.tamanhosDisponiveis.forEach(tam => {
                    const existente = this.form.valores_por_tamanho?.[tam.id];
                    mapa[tam.id] = existente !== undefined && existente !== ''
                        ? existente
                        : (this.form.valor_produto || '');
                });
                this.$set(this.form, 'valores_por_tamanho', mapa);
            }
        }
    },

    methods: {
        tamanhoJaCadastrado(tamanhoId) {
            if (!this.form.tipo_produto_id || !this.form.sabor_id) {
                return false;
            }
            return this.produtos.some(p =>
                Number(p.tipo_produto_id) === Number(this.form.tipo_produto_id) &&
                Number(p.sabor_id) === Number(this.form.sabor_id) &&
                Number(p.tamanho_id) === Number(tamanhoId)
            );
        },

        formatarValor(valor) {
            const num = parseFloat(valor) || 0;
            return num.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        limparFiltros() {
            this.termoPesquisa = '';
            this.filtroTipo = '';
            this.filtroSabor = '';
            this.filtroStatus = '';
        },

        async carregarDependencias() {
            try {
                const endpoint = this.rota_dependencias || '/vendas/produtos/dependencias';
                const response = await axios.get(endpoint);
                if (response.data) {
                    this.dependencias = response.data;
                }
            } catch (error) {
                window.Toast.fire({
                    icon: 'error',
                    title: 'Erro ao carregar opções de tipo, sabor e tamanho.'
                });
            }
        },

        async buscarProdutos() {
            this.carregando = true;
            try {
                const endpoint = this.rota_produtos || '/vendas/produtos';
                const response = await axios.get(endpoint);
                this.produtos = response.data || [];
            } catch (error) {
                window.Toast.fire({
                    icon: 'error',
                    title: 'Erro ao carregar lista de produtos.'
                });
            } finally {
                this.carregando = false;
            }
        },

        abrirModalCriar() {
            this.editando = false;
            this.produtoIdEditando = null;
            this.produtoOriginalAtivo = true;
            this.composicaoBloqueada = false;
            this.form = {
                tipo_produto_id: '',
                sabor_id: '',
                tamanho_id: '',
                todos_tamanhos: false,
                valor_produto: '',
                valores_por_tamanho: {},
                ativo: true
            };
            this.modal = true;
        },

        abrirModalEditar(produto) {
            this.editando = true;
            this.produtoIdEditando = produto.id;
            this.produtoOriginalAtivo = Boolean(produto.ativo);
            this.composicaoBloqueada = Number(produto.pedidos_count || 0) > 0 || Number(produto.pronta_entregas_count || 0) > 0;
            this.form = {
                tipo_produto_id: produto.tipo_produto_id,
                sabor_id: produto.sabor_id,
                tamanho_id: produto.tamanho_id,
                todos_tamanhos: false,
                valor_produto: this.formatarValor(produto.valor_produto),
                valores_por_tamanho: {},
                ativo: Boolean(produto.ativo)
            };
            this.modal = true;
        },

        fecharModal() {
            this.modal = false;
            this.salvando = false;
        },

        formatarNomeProduto(produto) {
            const tipo = produto?.tipo_produto?.descricao || '';
            const sabor = produto?.sabor?.descricao || '';
            const tamanho = produto?.tamanho?.descricao || '';
            const base = [tipo, sabor].filter(Boolean).join(' - ');
            return tamanho ? `${base} (${tamanho})` : base;
        },

        formatarNomePorIds(tipoProdutoId, saborId, tamanhoId) {
            const tipo = this.dependencias.tipoProdutos.find(t => Number(t.id) === Number(tipoProdutoId));
            const sabor = this.dependencias.sabores.find(s => Number(s.id) === Number(saborId));
            const tamanho = this.dependencias.tamanhos.find(t => Number(t.id) === Number(tamanhoId));
            const base = [tipo?.descricao, sabor?.descricao].filter(Boolean).join(' - ');
            return tamanho?.descricao ? `${base} (${tamanho.descricao})` : base;
        },

        obterDependenciasInativasLocal(tipoProdutoId, saborId, tamanhoId, produto = null) {
            const inativas = [];

            const tipo = this.dependencias.tipoProdutos.find(t => Number(t.id) === Number(tipoProdutoId)) || produto?.tipo_produto;
            if (tipo && tipo.ativo === false) {
                inativas.push({
                    chave: 'tipo_produto',
                    rotulo: 'Tipo de Produto',
                    id: Number(tipo.id),
                    descricao: tipo.descricao
                });
            }

            const sabor = this.dependencias.sabores.find(s => Number(s.id) === Number(saborId)) || produto?.sabor;
            if (sabor && sabor.ativo === false) {
                inativas.push({
                    chave: 'sabor',
                    rotulo: 'Sabor',
                    id: Number(sabor.id),
                    descricao: sabor.descricao
                });
            }

            const tamanho = this.dependencias.tamanhos.find(t => Number(t.id) === Number(tamanhoId)) || produto?.tamanho;
            if (tamanho && tamanho.ativo === false) {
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

        async salvarProduto(ativarDependencias = false) {
            const forcarAtivacao = ativarDependencias === true;
            const cadastrandoTodosTamanhos = !this.editando && Boolean(this.form.todos_tamanhos);

            if (cadastrandoTodosTamanhos) {
                if (!this.form.tipo_produto_id || !this.form.sabor_id) {
                    window.Toast.fire({
                        icon: 'warning',
                        title: 'Selecione o tipo de produto e o sabor.'
                    });
                    return;
                }

                if (this.tamanhosPendentesCadastro.length === 0) {
                    window.Toast.fire({
                        icon: 'warning',
                        title: 'Todos os tamanhos ativos já estão cadastrados para este tipo e sabor.'
                    });
                    return;
                }

                const valoresEnviar = {};
                for (const tam of this.tamanhosPendentesCadastro) {
                    const valor = this.form.valores_por_tamanho?.[tam.id];
                    if (valor === '' || valor === null || valor === undefined) {
                        window.Toast.fire({
                            icon: 'warning',
                            title: `Informe o valor para o tamanho ${tam.descricao}.`
                        });
                        return;
                    }
                    valoresEnviar[tam.id] = valor;
                }

                this.salvando = true;
                try {
                    const endpoint = this.rota_store || '/vendas/produtos/store';
                    const response = await axios.post(endpoint, {
                        tipo_produto_id: this.form.tipo_produto_id,
                        sabor_id: this.form.sabor_id,
                        todos_tamanhos: true,
                        valores_por_tamanho: valoresEnviar,
                        ativo: this.form.ativo
                    });

                    window.Toast.fire({
                        icon: 'success',
                        title: response.data?.message || 'Produtos cadastrados com sucesso!'
                    });

                    this.fecharModal();
                    await this.buscarProdutos();
                } catch (error) {
                    const erros = error.response?.data?.errors;
                    const primeiroErro = erros ? Object.values(erros).flat()[0] : null;
                    const msg = primeiroErro || error.response?.data?.message || 'Erro ao cadastrar produtos.';
                    window.Toast.fire({
                        icon: 'error',
                        title: msg
                    });
                } finally {
                    this.salvando = false;
                }

                return;
            }

            const valorVazio = this.form.valor_produto === '' || this.form.valor_produto === null || this.form.valor_produto === undefined;
            if (!this.form.tipo_produto_id || !this.form.sabor_id || !this.form.tamanho_id || valorVazio) {
                window.Toast.fire({
                    icon: 'warning',
                    title: 'Preencha todos os campos obrigatórios.'
                });
                return;
            }

            const estaAtivandoNaEdicao = this.editando && !this.produtoOriginalAtivo && Boolean(this.form.ativo);
            if (estaAtivandoNaEdicao && !forcarAtivacao) {
                const inativas = this.obterDependenciasInativasLocal(
                    this.form.tipo_produto_id,
                    this.form.sabor_id,
                    this.form.tamanho_id
                );

                if (inativas.length > 0) {
                    this.abrirModalDependencias({
                        tituloProduto: this.formatarNomePorIds(
                            this.form.tipo_produto_id,
                            this.form.sabor_id,
                            this.form.tamanho_id
                        ),
                        dependencias: inativas,
                        onConfirmar: () => this.salvarProduto(true)
                    });
                    return;
                }
            }

            this.salvando = true;

            try {
                const payload = {
                    tipo_produto_id: this.form.tipo_produto_id,
                    sabor_id: this.form.sabor_id,
                    tamanho_id: this.form.tamanho_id,
                    valor_produto: this.form.valor_produto,
                    ativo: this.form.ativo,
                    ativar_dependencias: forcarAtivacao
                };

                let response;
                if (this.editando && this.produtoIdEditando) {
                    response = await axios.post(`/vendas/produtos/${this.produtoIdEditando}/update`, payload);
                } else {
                    const endpoint = this.rota_store || '/vendas/produtos/store';
                    response = await axios.post(endpoint, payload);
                }

                window.Toast.fire({
                    icon: 'success',
                    title: response.data?.message || 'Produto salvo com sucesso!'
                });

                this.fecharModal();
                if (forcarAtivacao) {
                    await Promise.all([
                        this.buscarProdutos(),
                        this.carregarDependencias()
                    ]);
                } else {
                    await this.buscarProdutos();
                }

            } catch (error) {
                if (error.response?.status === 422 && error.response?.data?.requer_ativacao_dependencias) {
                    this.abrirModalDependencias({
                        tituloProduto: this.formatarNomePorIds(
                            this.form.tipo_produto_id,
                            this.form.sabor_id,
                            this.form.tamanho_id
                        ),
                        dependencias: error.response.data.dependencias_inativas || [],
                        onConfirmar: () => this.salvarProduto(true)
                    });
                    return;
                }

                const erros = error.response?.data?.errors;
                const primeiroErro = erros ? Object.values(erros).flat()[0] : null;
                const msg = primeiroErro || error.response?.data?.message || 'Erro ao salvar produto.';
                window.Toast.fire({
                    icon: 'error',
                    title: msg
                });
            } finally {
                this.salvando = false;
            }
        },

        async toggleAtivo(produto) {
            if (!produto.ativo) {
                const inativas = this.obterDependenciasInativasLocal(
                    produto.tipo_produto_id,
                    produto.sabor_id,
                    produto.tamanho_id,
                    produto
                );

                if (inativas.length > 0) {
                    this.abrirModalDependencias({
                        tituloProduto: this.formatarNomeProduto(produto),
                        dependencias: inativas,
                        onConfirmar: () => this.executarToggleAtivo(produto, true)
                    });
                    return;
                }
            }

            await this.executarToggleAtivo(produto, false);
        },

        async executarToggleAtivo(produto, ativarDependencias = false) {
            try {
                const response = await axios.post(`/vendas/produtos/${produto.id}/toggle-ativo`, {
                    ativar_dependencias: ativarDependencias === true
                });

                produto.ativo = response.data?.ativo ?? !produto.ativo;

                if (ativarDependencias === true) {
                    await Promise.all([
                        this.buscarProdutos(),
                        this.carregarDependencias()
                    ]);
                }

                window.Toast.fire({
                    icon: 'success',
                    title: response.data?.message || 'Status alterado com sucesso!'
                });
            } catch (error) {
                if (error.response?.status === 422 && error.response?.data?.requer_ativacao_dependencias) {
                    this.abrirModalDependencias({
                        tituloProduto: this.formatarNomeProduto(produto),
                        dependencias: error.response.data.dependencias_inativas || [],
                        onConfirmar: () => this.executarToggleAtivo(produto, true)
                    });
                    return;
                }

                window.Toast.fire({
                    icon: 'error',
                    title: error.response?.data?.message || 'Não foi possível alterar o status do produto.'
                });
            }
        },

        async excluirProduto(produto) {
            Swal.fire({
                title: 'Excluir produto?',
                text: `Deseja realmente excluir o produto #${produto.id} (${produto.tipo_produto?.descricao} - ${produto.sabor?.descricao})?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sim, excluir',
                cancelButtonText: 'Cancelar'
            }).then(async (result) => {
                if (result.isConfirmed) {
                    try {
                        const response = await axios.post(`/vendas/produtos/${produto.id}/destroy`);

                        window.Toast.fire({
                            icon: response.data?.action === 'deactivated' ? 'info' : 'success',
                            title: response.data?.message || 'Produto processado com sucesso!'
                        });

                        await this.buscarProdutos();

                    } catch (error) {
                        window.Toast.fire({
                            icon: 'error',
                            title: 'Erro ao excluir produto.',
                            text: error.response?.data?.message || error.message
                        });
                    }
                }
            });
        }
    }
};
</script>
