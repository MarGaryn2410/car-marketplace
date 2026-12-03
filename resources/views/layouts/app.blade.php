<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Car Marketplace</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-canvas font-sans text-ink antialiased">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-full focus:bg-ink focus:px-5 focus:py-3 focus:text-paper">Skip to content</a>
        <div class="flex min-h-screen flex-col">
            @include('layouts.navigation')
            @isset($header)
                <header class="border-b border-line bg-paper">
                    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">{{ $header }}</div>
                </header>
            @endisset
            <main id="main-content" tabindex="-1" class="flex-1">{{ $slot }}</main>
            @include('layouts.footer')
        </div>
        <x-flash-notification />
    </body>
</html>
