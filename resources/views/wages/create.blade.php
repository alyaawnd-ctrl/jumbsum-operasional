@extends('layouts.app')

@section('title', strtoupper(auth()->user()->role).' - Tambah Upah')
@section('page-title', strtoupper(auth()->user()->role).' - Tambah Upah')

@section('content')
    @include('wages._form')
@endsection
