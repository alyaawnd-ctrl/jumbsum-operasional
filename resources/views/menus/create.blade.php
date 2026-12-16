@extends('layouts.app')

@section('title', strtoupper(auth()->user()->role).' - Tambah Menu')
@section('page-title', strtoupper(auth()->user()->role).' - Tambah Menu')

@section('content')
    @include('menus._form')
@endsection
