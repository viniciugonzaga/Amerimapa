<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  @if (!empty($apiToken))<meta name="api-token" content="{{ $apiToken }}">@endif
  <meta name="api-base" content="{{ url('/api/v1') }}">
  <meta name="a11y-audio" content="{{ $prefs->audio_instructions ? '1' : '0' }}">
  @if ($me)<meta name="player-id" content="{{ $me->id }}">@endif
  <title>@yield('title', 'AmeriMapa') · AmeriMapa</title>
  <link rel="icon" href="{{ asset('images/Amerimapa-icone.png') }}" type="image/png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@600;700;800&family=Caveat:wght@600&family=Nunito:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/amerimapa.css') }}?v=4">
  @stack('head')
</head>
<body class="{{ $prefs->bodyClasses() }} @yield('body-class')">
  @include('partials.icons')
  <div class="sky" aria-hidden="true">
    <span class="cloud c1"></span><span class="cloud c2"></span><span class="cloud c3"></span>
    <svg class="plane" viewBox="0 0 90 72"><path d="M0 40 90 0 60 70 42 48z" fill="#2f6fec"/><path d="M0 40 42 48 90 0z" fill="#5d93f2"/><path d="M42 48 48 72 60 70z" fill="#1e4fb5"/></svg>
    <span class="star" style="left:8%;top:30%"></span><span class="star" style="right:12%;top:62%;animation-delay:-1.2s"></span><span class="star" style="left:48%;top:12%;animation-delay:-2.1s"></span>
  </div>
  <a href="#conteudo" class="sr-only">Pular para o conteúdo</a>
  @yield('body')
  <div class="toasts" id="toasts" aria-live="polite"></div>
  <script src="{{ asset('js/amerimapa.js') }}?v=4"></script>
  @stack('scripts')
</body>
</html>
