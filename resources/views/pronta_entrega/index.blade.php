@extends('layouts.main')

@section('title', 'Pronta Entrega')

@section('content')
    <pronta-entrega inline-template
        rota_pronta_entrega="{{ route('vendas.pronta_entrega.index') }}"
        rota_dependencias="{{ route('vendas.pronta_entrega.dependencias') }}">
        @include('pronta_entrega.listagem')
    </pronta-entrega>
@endsection
