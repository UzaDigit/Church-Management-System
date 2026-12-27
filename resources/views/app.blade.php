<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1C3D47">
    <meta name="description" content="Kingdom Discipleship Training Centre: uanafunzi unaobadilisha maisha.">
    <title>{{ $share['title'] ?? 'KDTC' }}</title>
    @isset($share)<meta property="og:title" content="{{ $share['title'] }}"><meta property="og:description" content="{{ $share['text'] }}"><meta property="og:type" content="article"><meta property="og:site_name" content="Kingdom Discipleship Training Centre">@if ($share['picture'])<meta property="og:image" content="{{ $share['picture'] }}"><meta name="twitter:card" content="summary_large_image">@endif @endisset
    <link rel="icon" href="/favicon.png">
    <link rel="apple-touch-icon" href="/icons/apple-touch.png">
    <script src="/theme.js?v=1"></script>
    <link rel="manifest" href="/manifest.webmanifest">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="app"></div>
    <noscript>KDTC inahitaji JavaScript.</noscript>
</body>
</html>
