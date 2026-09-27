@extends('layouts.app')
@section('title','Настройки маркетинга — MVPs Retail')
@section('content')
@include('marketing.nav')
<h1 class="text-3xl font-semibold mb-7">Настройки: {{ $record->name }}</h1>
@include('marketing.form')
@endsection
