{{-- Shared layout for friendly error pages that can still render the site chrome. --}}
@extends('layouts.public')
@section('title', $heading)

@section('content')
    <div class="mx-auto flex max-w-lg flex-col items-center px-4 py-24 text-center">
        <span class="grid size-16 place-items-center rounded-full bg-amber-100 text-amber-600">
            <svg class="size-8" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/></svg>
        </span>
        <p class="mt-6 text-sm font-semibold text-amber-600">Lỗi {{ $code }}</p>
        <h1 class="mt-2 text-3xl font-bold text-slate-900">{{ $heading }}</h1>
        <p class="mt-3 text-slate-600">{{ $text }}</p>
        <div class="mt-8 flex gap-3">
            @if ($code === 419)
                <a href="{{ url()->previous() }}" class="btn-primary">Quay lại và thử lại</a>
            @else
                @auth
                    <a href="{{ auth()->user()->homeUrl() }}" class="btn-primary">Về trang của tôi</a>
                @endauth
            @endif
            <a href="{{ route('home') }}" class="btn-secondary">Trang chủ</a>
        </div>
    </div>
@endsection
