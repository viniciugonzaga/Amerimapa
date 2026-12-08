@extends('layouts.stage')
@php
    $texts = config('amerimapa.mode_texts.EXPLORATION') ?? [];
    $cfg = ['explored' => $explored, 'texts' => $texts, 'physicalUrl' => request()->fullUrlWithQuery(['mapa' => 'fisico']), 'saves' => (bool) $me];
@endphp
@section('title', 'Mapa Digital · Curiosidades')
@section('exit-url', route('activities'))
@section('stage-title')<span class="stage-mode mode-cur"><x-icon name="bulb" /> Modo Curiosidades</span><span class="stage-sub">{{ $countriesTotal }} países · {{ $statesTotal }} estados para descobrir</span>@endsection
@section('stage-actions')
  <button class="icon-btn" type="button" data-dm-help aria-label="Como explorar" title="Como explorar (H)"><x-icon name="help" /></button>
  <button class="icon-btn" type="button" data-dm-sound aria-label="Ligar/desligar sons" title="Sons do mapa"><x-icon name="volume" /></button>
  <button class="icon-btn" type="button" data-dm-full aria-label="Tela cheia" title="Tela cheia"><x-icon name="expand" /></button>
  <a class="btn btn-ghost btn-sm stage-switch" href="{{ $cfg['physicalUrl'] }}"><x-icon name="hand" /> <span>Usar mapa físico</span></a>
@endsection

@section('content')
<div class="dm mode-cur" data-digital-explore='@json($cfg)' data-mode="EXPLORATION">
  <div class="dm-hud" role="group" aria-label="Exploração">
    <div class="hud-block hud-explored"><x-icon name="globe" /><div><small>Exploradas</small><b><span data-ex-count>{{ count($explored) }}</span>/{{ $countriesTotal + $statesTotal }}</b></div></div>
    <div class="hud-block hud-parts" data-ex-parts></div>
  </div>

  <div class="dm-grid">
    <section class="dm-stage" data-dm-stage aria-label="Mapa digital das Américas">
      <div class="dm-layers" role="toolbar" aria-label="Camadas do mapa" data-dm-layers></div>
      <div class="dm-map" data-dm-map tabindex="0">
        @include('partials.americas-map')
        <div class="dm-tip hidden" data-dm-tip></div>
      </div>
      <div class="dm-zoom" role="group" aria-label="Zoom">
        <button type="button" class="dm-zbtn" data-zoom="in" aria-label="Aproximar"><x-icon name="zoom-in" /></button>
        <button type="button" class="dm-zbtn" data-zoom="out" aria-label="Afastar"><x-icon name="zoom-out" /></button>
        <button type="button" class="dm-zbtn" data-zoom="fit" aria-label="Ver tudo"><x-icon name="crosshair" /></button>
      </div>
      <div class="dm-crumb" data-dm-crumb>Américas</div>
      <details class="dm-legend" open><summary><x-icon name="layers" /> Legenda do mapa</summary><div data-dm-legend></div></details>
      <div class="dm-device" data-dm-device><span class="dm-led" data-dm-led></span><div><b>Mapa digital</b><small data-dm-device-text>Toque em um lugar</small></div><span class="dm-wave" aria-hidden="true"><i></i><i></i><i></i></span></div>
    </section>

    <aside class="dm-panel">
      <section class="card dm-search">
        <label class="field"><span class="bold small">Encontrar no mapa</span>
          <div class="input-icon"><x-icon name="search" /><input class="input" type="search" list="dm-places" placeholder="Digite um país ou estado…" data-ex-search></div>
        </label>
        <datalist id="dm-places" data-ex-list></datalist>
        <div class="row" style="gap:6px;margin-top:8px">
          <button class="btn btn-primary btn-sm grow" type="button" data-ex-random><x-icon name="sparkles" /> Me surpreenda!</button>
          <button class="btn btn-outline btn-sm grow" type="button" data-ex-next><x-icon name="compass" /> Próximo não explorado</button>
        </div>
      </section>

      <section class="card dm-info" data-ex-info aria-live="polite">
        <div class="center">
          <img src="{{ asset('images/imagem_mapa.png') }}" alt="" style="max-width:230px;margin:0 auto 6px">
          <h3 style="margin:4px 0">{{ $texts['Mensagem de apresentação'] ?? 'Toque em um país ou estado!' }}</h3>
          <p class="small muted">{{ $texts['Frase de apresentação'] ?? '' }}</p>
        </div>
      </section>
    </aside>
  </div>

  <div class="dm-overlay hidden" data-dm-tutorial>
    <div class="dm-tutorial card" role="dialog" aria-modal="true" aria-label="Como explorar">
      <h2><x-icon name="help" /> Como explorar no Mapa Digital</h2>
      <ol class="dm-steps">
        <li><span class="n">1</span><div><b>Toque em qualquer lugar</b><small>País ou estado do Brasil: a ficha abre com capital, idioma, onde fica e a curiosidade oficial.</small></div></li>
        <li><span class="n">2</span><div><b>Mude a camada</b><small>Use as abas (Américas, Norte, Central, Caribe, Sul, Brasil) e o zoom para achar os lugares pequenos.</small></div></li>
        <li><span class="n">3</span><div><b>Ouça a curiosidade</b><small>Toque em <b>Ouvir curiosidade</b>. Se o áudio ainda não existir, leia a legenda.</small></div></li>
        <li><span class="n">4</span><div><b>Complete o mapa</b><small>Os lugares explorados ficam dourados e contam para as conquistas Curioso, Desbravador e Brasileirinho.</small></div></li>
      </ol>
      <button class="btn btn-primary btn-block" type="button" data-dm-close>Vamos explorar!</button>
    </div>
  </div>
</div>
@endsection
