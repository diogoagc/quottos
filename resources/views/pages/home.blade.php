@extends('layouts.app')

@section('title', 'Home')

@section('header')
    <h1 class="text-3xl font-bold">Welcome</h1>
    <p class="mt-2 text-slate-400">
        A simple modern Laravel page using your base layout.
    </p>
@endsection

@section('content')
    <div class="rounded-2xl border border-white/10 bg-white/5 p-8 shadow-xl">
        <h2 class="text-2xl font-semibold">Hello from Laravel</h2>

        <p class="mt-4 text-slate-300">
            This page uses a layout with separated navbar and footer partials.
        </p>
    </div>
@endsection