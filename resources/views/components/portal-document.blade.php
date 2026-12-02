@props([
    'title' => config('app.name', 'IQAMS'),
    'bodyClass' => 'font-sans antialiased',
    'alpineData' => '{}',
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title }} - {{ config('app.name', 'IQAMS') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <!-- Fonts -->
    <link rel="stylesheet" href="{{ asset('fonts/poppins/fonts.css') }}">

    @auth<script src="{{ asset('offline/iqams-offline-core.js') }}?v=1"></script>@endauth
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body {{ $attributes->class($bodyClass) }} x-data="{{ $alpineData }}">
    {{ $slot }}
    <x-logout-confirmation />
    <x-offline-sync />
    <x-service-worker />
</body>
</html>
