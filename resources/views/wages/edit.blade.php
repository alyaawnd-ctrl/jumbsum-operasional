@extends('layouts.app')

@section('title', strtoupper(auth()->user()->role).' - Edit Upah')
@section('page-title', strtoupper(auth()->user()->role).' - Edit Upah')

@section('content')
    @include('wages._form', ['wage' => $wage])
@endsection
