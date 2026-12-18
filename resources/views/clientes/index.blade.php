@extends('layouts.main')

@section('title', 'Clientes')

@section('content')
    <clientes inline-template
        rota_clientes="{{ route('vendas.clientes.index') }}"
        :vendedores_lista='@json($vendedores ?? [])'>
        @include('clientes.listagem')
    </clientes>
@endsection
