@extends('layouts.main')

@section('title', 'Relatórios')

@section('content')
    <relatorios inline-template
        rota_relatorios="{{ route('vendas.relatorios.index') }}"
        rota_exportar_pdf="{{ route('vendas.relatorios.exportarPdf') }}">
        @include('relatorios.conteudo')
    </relatorios>
@endsection
