@extends('layouts.base')
{{-- Palco do Mapa Digital: tela cheia, sem a navegação de baixo, para o mapa ocupar o espaço. --}}
@section('body-class', 'stage-body')

@section('body')
@php($homeUrl = $me ? ($me->isStaff() ? route('teacher.dashboard') : route('student.home')) : route('activities'))
<header class="stage-top">
  <a class="stage-logo" href="{{ $homeUrl }}" aria-label="AmeriMapa — voltar ao início"><img src="{{ asset('images/Amerimapa.png') }}" alt="AmeriMapa"></a>
  <div class="stage-title">@yield('stage-title')</div>
  <div class="grow"></div>
  <div class="stage-actions">@yield('stage-actions')</div>
  <a class="btn btn-outline btn-sm stage-exit" href="@yield('exit-url', route('activities'))"><x-icon name="logout" /> <span>Sair</span></a>
</header>
<main class="stage-main" id="conteudo">
  @if (!$me)<div class="alert info stage-alert"><x-icon name="help" /> Você está jogando como visitante: seu progresso não será salvo. <a href="{{ route('register') }}">Criar conta</a></div>@endif
  @yield('content')
</main>
@endsection

@push('scripts')
<script src="{{ asset('js/mapa-digital.js') }}?v=1"></script>
@endpush
