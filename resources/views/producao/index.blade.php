@extends('layouts.main')

@section('title', 'Produção')

@section('content')
    <producao inline-template
        :sabores="{{ json_encode($sabores ?? []) }}"
        rota_producao="{{ route('vendas.producao.index') }}">
        @include('producao.listagem')
    </producao>
@endsection
