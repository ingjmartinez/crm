<!DOCTYPE html>
<html lang="es" data-layout="vertical" data-topbar="dark" data-sidebar="light" data-sidebar-size="lg" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>CRM · V2</title>
    <link rel="stylesheet" href="{{ asset('css/icons.min.css') }}">
    @vite('resources/js/v2/app.js')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
