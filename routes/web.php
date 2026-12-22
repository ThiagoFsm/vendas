<?php

use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ConfiguracaoController;
use App\Http\Controllers\EntregaController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\ProducaoController;
use App\Http\Controllers\ProdutoController;
use App\Http\Controllers\ProntaEntregaController;
use App\Http\Controllers\RelatorioController;
use App\Http\Controllers\RetiradaController;
use App\Http\Controllers\SaborController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/welcome', function () {
    return view('welcome');
});

Route::get('/', function () {
    return redirect()->route('vendas.pedidos.index');
});

Route::prefix('vendas')->name('vendas.')->group(function () {
    Route::prefix('pedidos')->name('pedidos.')->group(function () {
        Route::get('/', [PedidoController::class, 'index'])->name('index');
        Route::get('/exportar-pdf', [PedidoController::class, 'exportarPdf'])->name('exportarPdf');
        Route::get('/dependencias', [PedidoController::class, 'dependencias'])->name('dependencias');
        Route::get('/{cliente_id}/dependencias', [PedidoController::class, 'dependencias'])->name('dependencias.cliente');
        Route::get('/create', [PedidoController::class, 'create'])->name('create');
        Route::get('/{cliente_id}/create', [PedidoController::class, 'create'])->name('create.cliente');
        Route::get('/{pedido_id}/edit', [PedidoController::class, 'edit'])->name('edit');
        Route::get('/{pedido}', [PedidoController::class, 'show'])->name('show');
        Route::post('/store', [PedidoController::class, 'store'])->name('store');
        Route::post('/cancelar-criacao', [PedidoController::class, 'cancelarCriacao'])->name('cancelarCriacao');
        Route::post('/{pedidoId}/store', [PedidoController::class, 'store'])->name('update');
        Route::post('/{pedido}/pagar', [PedidoController::class, 'pagar'])->name('pagar');
        Route::post('/{pedido}/produzir', [PedidoController::class, 'produzir'])->name('produzir');
        Route::post('/{pedido}/entregar-retirar', [PedidoController::class, 'entregarRetirar'])->name('entregarRetirar');
        Route::post('/{pedido}/inativar', [PedidoController::class, 'inativar'])->name('inativar');
        Route::post('/{pedido}/ativar', [PedidoController::class, 'ativar'])->name('ativar');
        Route::post('/{pedido}/destroy', [PedidoController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('clientes')->name('clientes.')->group(function () {
        Route::get('/', [ClienteController::class, 'index'])->name('index');
        Route::get('create', [ClienteController::class, 'create'])->name('create');
        Route::post('/store', [ClienteController::class, 'store'])->name('store');
    });

    Route::prefix('producao')->name('producao.')->group(function () {
        Route::get('/', [ProducaoController::class, 'index'])->name('index');
        Route::post('/{produto}/{pedido}', [ProducaoController::class, 'store'])->name('marcarProdutoFeito');
    });

    Route::prefix('pronta-entrega')->name('pronta_entrega.')->group(function () {
        Route::get('/', [ProntaEntregaController::class, 'index'])->name('index');
        Route::get('/dependencias', [ProntaEntregaController::class, 'dependencias'])->name('dependencias');
        Route::post('/store', [ProntaEntregaController::class, 'store'])->name('store');
        Route::post('/{prontaEntrega}/update', [ProntaEntregaController::class, 'update'])->name('update');
        Route::post('/{prontaEntrega}/destroy', [ProntaEntregaController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('produtos')->name('produtos.')->group(function () {
        Route::get('/', [ProdutoController::class, 'index'])->name('index');
        Route::get('/dependencias', [ProdutoController::class, 'dependencias'])->name('dependencias');
        Route::post('/store', [ProdutoController::class, 'store'])->name('store');
        Route::get('/{produto}', [ProdutoController::class, 'show'])->name('show');
        Route::post('/{produto}/update', [ProdutoController::class, 'update'])->name('update');
        Route::post('/{produto}/toggle-ativo', [ProdutoController::class, 'toggleAtivo'])->name('toggleAtivo');
        Route::post('/{produto}/destroy', [ProdutoController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('sabores')->name('sabores.')->group(function () {
        Route::get('/', [SaborController::class, 'index'])->name('index');
        Route::post('/store', [SaborController::class, 'store'])->name('store');
        Route::get('/{sabor}', [SaborController::class, 'show'])->name('show');
        Route::post('/{sabor}/update', [SaborController::class, 'update'])->name('update');
        Route::post('/{sabor}/toggle-ativo', [SaborController::class, 'toggleAtivo'])->name('toggleAtivo');
        Route::post('/{sabor}/destroy', [SaborController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('entregas')->name('entregas.')->group(function () {
        Route::get('/', [EntregaController::class, 'index'])->name('index');
        Route::get('/dependencias', [EntregaController::class, 'dependencias'])->name('dependencias');
        Route::post('/store', [EntregaController::class, 'store'])->name('store');
        Route::get('/{entrega}', [EntregaController::class, 'show'])->name('show');
        Route::post('/{entrega}/update', [EntregaController::class, 'update'])->name('update');
        Route::post('/{entrega}/destroy', [EntregaController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('retiradas')->name('retiradas.')->group(function () {
        Route::get('/', [RetiradaController::class, 'index'])->name('index');
        Route::get('/dependencias', [RetiradaController::class, 'dependencias'])->name('dependencias');
        Route::post('/store', [RetiradaController::class, 'store'])->name('store');
        Route::get('/{retirada}', [RetiradaController::class, 'show'])->name('show');
        Route::post('/{retirada}/update', [RetiradaController::class, 'update'])->name('update');
        Route::post('/{retirada}/destroy', [RetiradaController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('relatorios')->name('relatorios.')->group(function () {
        Route::get('/', [RelatorioController::class, 'index'])->name('index');
        Route::get('/exportar-pdf', [RelatorioController::class, 'exportarPdf'])->name('exportarPdf');
    });

    Route::prefix('configuracoes')->name('configuracoes.')->group(function () {
        Route::get('/', [ConfiguracaoController::class, 'index'])->name('index');
        Route::post('/salvar', [ConfiguracaoController::class, 'salvar'])->name('salvar');
        Route::post('/novo-item', [ConfiguracaoController::class, 'storeItem'])->name('novoItem');
    });
});
