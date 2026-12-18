@extends('layouts.main')

@section('title', 'Produção')

@section('content')
    <producao inline-template
        :tipos_produtos="{{ json_encode($tiposProdutos ?? []) }}"
        rota_producao="{{ route('vendas.producao.index') }}">
        @include('producao.listagem')
    </producao>
@endsection
