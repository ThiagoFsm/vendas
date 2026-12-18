@extends('layouts.main')

@section('title', 'Relatórios')

@section('content')
    <relatorios inline-template
        rota_relatorios="{{ route('vendas.relatorios.index') }}">
        @include('relatorios.conteudo')
    </relatorios>
@endsection
