@extends('layouts.main')

@section('title', 'Vendas')

@section('content')
    <pedidos inline-template
        rota_pedidos="{{ route('vendas.pedidos.index') }}"
        rota_exportar_pdf="{{ route('vendas.pedidos.exportarPdf') }}"
        rota_criar_cliente="{{ route('vendas.clientes.create') }}"
        rota_store="{{ route('vendas.pedidos.store') }}"
        :vendedores_lista='@json($vendedores ?? [])'>
        @include('pedidos.listagem')
    </pedidos>
@endsection
