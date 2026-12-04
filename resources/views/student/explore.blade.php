@extends('layouts.student')
@section('title', 'Modo Curiosidades')

@section('content')
@php($exploreCfg = ['explored' => $explored, 'defaultDevice' => $defaultDevice, 'after' => config('amerimapa.mode_texts.EXPLORATION.Mensagem após uma curiosidade')])
<div data-explore='@json($exploreCfg)'>
  <a href="{{ route('activities') }}" class="small bold"><x-icon name="arrow-left" /> Voltar aos modos</a>
  <div class="mode-head mode-cur" style="margin:10px 0 18px">
    <x-icon name="bulb" />
    <div class="grow"><h1>Modo Curiosidades</h1><p style="margin:0;font-weight:700;opacity:.95">{{ $mode?->description }}</p></div>
    <span class="handwrite" style="color:#fff">Cada país é uma nova descoberta!</span>
  </div>

  <div class="grid g-main" style="align-items:start">
    <section class="card">
      <div class="card-title">
        <h3><x-icon name="map" style="color:var(--green)" /> Toque no mapa</h3>
        <span class="chip green"><x-icon name="globe" /> <span data-explored-count>{{ count($explored) }}</span> áreas exploradas</span>
      </div>
      <div class="map-box" data-map>
        @include('partials.americas-map')
        <div class="map-tools">
          <button class="btn btn-sm btn-outline" type="button" data-view="americas"><x-icon name="globe" /> Américas</button>
          <button class="btn btn-sm btn-outline" type="button" data-view="brasil"><x-icon name="flag" /> Brasil</button>
        </div>
        <div class="map-tip hidden"></div>
      </div>
      <div class="map-legend"><span><i style="background:#ffd76b"></i>Já explorado</span><span><i style="background:#9ad49c"></i>Ainda não explorado</span></div>
      <div class="row wrap" style="margin-top:12px">
        <label class="field grow"><span class="sr-only">Escolher da lista</span><select class="input" data-explore-select><option value="">Escolher um país ou estado da lista…</option></select></label>
        <button class="btn btn-primary" type="button" data-random><x-icon name="sparkles" /> Me surpreenda!</button>
      </div>
    </section>

    <section class="stack">
      <div class="device wait" data-device><span class="dot"></span><div class="grow"><b>Procurando o mapa…</b><small>Verificando a conexão</small></div></div>
      <div class="card" data-info aria-live="polite">
        <div class="center">
          <img class="illus" src="{{ asset('images/imagem_mapa.png') }}" alt="Mapa da América do Sul com o Brasil em destaque" style="max-width:320px;margin:0 auto 10px">
          <h3>{{ config('amerimapa.mode_texts.EXPLORATION.Mensagem de apresentação') ?? 'Toque em um país ou estado!' }}</h3>
          <p class="muted small">São {{ $countriesTotal }} países das Américas e {{ $statesTotal }} unidades federativas do Brasil para descobrir.</p>
        </div>
      </div>
    </section>
  </div>
</div>
@endsection
