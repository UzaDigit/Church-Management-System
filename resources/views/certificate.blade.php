<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="theme-color" content="#1C3D47">
    <title>Cheti cha KDTC</title><link rel="icon" href="/favicon.png">@vite(['resources/css/app.css'])
</head>
<body>
    <main class="container py-4" style="max-width:560px"><div class="card"><div class="card-body text-center p-4">
        <img src="/logo.png" alt="KDTC" width="96"><h1 class="h3 mt-3">Kingdom Discipleship Training Centre</h1>
        @if ($c->revoked_at)
            <p class="mb-0 mt-3">Cheti hiki hakitumiki kwa sasa. Wasiliana na KDTC.<br><span class="text-secondary">This certificate is not valid now. Please contact KDTC.</span></p>
        @else
            <p class="mt-3 mb-1">@if ($c->token === 'mfano')<span class="badge b-wait">Mfano tu, si cheti halisi / Example only</span>@else<span class="badge b-ok">Cheti halali / Valid certificate</span>@endif</p>
            <p class="fs-3 fw-bold mb-1" style="overflow-wrap:anywhere">{{ $c->name }}</p>
            <p class="mb-1">{{ $c->courses()[1] }}</p>
            <p class="text-secondary">{{ $c->number }} · {{ \Illuminate\Support\Carbon::parse($c->awarded_on)->format('d/m/Y') }}</p>
            <a class="btn btn-primary" href="/cheti/{{ $c->token }}/pdf{{ $c->token === 'mfano' ? '?d='.$c->design : '' }}">Fungua au pakua cheti (PDF)</a>
            @if ($c->token === 'mfano')<p class="small text-secondary mt-3 mb-0">Cheti halisi kinakuwa na sahihi za Askofu Mkuu na Mkufunzi.</p>@endif
        @endif
    </div></div></main>
</body>
</html>
