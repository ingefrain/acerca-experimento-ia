@extends('layouts.public')
@php
    $seoTitle = $title.' | ACERCA';
    $seoDescription = $message;
@endphp
@section('styles')
    @include('public._status-styles')
@endsection
@section('content')
    @include('public._status-card')
@endsection
