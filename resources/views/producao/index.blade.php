@extends('layouts.main')

@section('title', 'Produção')

@section('content')
    <producao inline-template
        rota_producao="{{ route('vendas.producao.index') }}"
        :sabores_lista='@json($sabores ?? [])'
        :tamanhos_lista='@json($tamanhos ?? [])'
        :tipos_produtos_lista='@json($tiposProdutos ?? [])'>
        @include('producao.listagem')
    </producao>
@endsection
