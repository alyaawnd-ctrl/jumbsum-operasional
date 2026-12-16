@extends('layouts.app')

@section('title', 'ADMIN - Edit Akun')
@section('page-title', 'ADMIN - Edit Akun')

@section('content')
    @include('accounts._form', ['account' => $account])
@endsection
