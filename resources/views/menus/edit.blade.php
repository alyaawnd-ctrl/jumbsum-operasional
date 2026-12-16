@extends('layouts.app')

@section('title', strtoupper(auth()->user()->role).' - Edit Menu')
@section('page-title', strtoupper(auth()->user()->role).' - Edit Menu')

@section('content')
    @include('menus._form', ['menu' => $menu])
@endsection
