@extends('layouts.student')
@section('title', 'Modo '.($mode?->name ?? 'Jogo'))

@php
    $config = [
        'matchId' => $match?->id,
        'start' => array_filter([
            'activityId' => $activity?->id,
            'modeId' => request()->integer('modo') ?: (!$activity ? $mode?->id : null),
            'phaseId' => !$activity ? $phase?->id : null,
            'difficulty' => $difficulty,
        ]),
        'focusIsos' => $focusIsos,
        'defaultDevice' => $defaultDevice,
        'scored' => (bool) $mode?->is_scored,
        'training' => $mode?->code === 'TRAINING',
        'playUrl' => route('play'),
        'backUrl' => route('activities'),
        'resultUrl' => route('match.result', ['match' => '__ID__']),
    ];
    $headClass = ['TRAINING' => 'mode-train', 'CHALLENGE' => 'mode-comp', 'CLASSROOM' => 'mode-class'][$mode?->code] ?? 'mode-comp';
    $headIcon = ['TRAINING' => 'refresh', 'CHALLENGE' => 'trophy', 'CLASSROOM' => 'users'][$mode?->code] ?? 'target';
    $diffLabel = ['EASY' => 'Fácil', 'MEDIUM' => 'Médio', 'HARD' => 'Difícil'][$difficulty] ?? 'Todas as dificuldades';
@endphp

@section('content')
<div data-game='@json($config)'>
  <div class="grid g-main" style="align-items:start">
    <div class="stack">
      {{-- Cabeçalho do modo, como no protótipo --}}
      <section class="card">
        <div class="row between wrap">
          <div class="title-note"><span class="sparks"></span><h1 style="margin:0">Modo <span class="scribble {{ $mode?->code === 'TRAINING' ? 'blue' : '' }}">{{ $mode?->name }}</span></h1></div>
          <div class="row">
            <span class="timer hidden" data-q-timer aria-live="polite"></span>
            <span class="chip yellow"><x-icon name="star" /> <span data-score>0</span> pts</span>
          </div>
        </div>
        <p class="muted bold" style="margin:6px 0 8px"><span data-q-counter>Carregando…</span> · {{ $activity?->title ?? 'Fase '.$phase?->number.' — '.$phase?->title }}</p>
        <div class="steps" data-q-steps></div>
        @if ($during = config('amerimapa.mode_texts.'.$mode?->code.'.Mensagem durante o jogo'))<p class="handwrite" style="margin:10px 0 0;font-size:1.15rem">{{ $during }}</p>@endif
        <div class="row wrap" style="margin-top:10px;gap:6px">
          <span class="chip {{ ['EASY' => 'green', 'MEDIUM' => 'yellow', 'HARD' => 'red'][$difficulty] ?? 'gray' }}"><i class="diff-dot diff-{{ $difficulty ?: 'ALL' }}"></i> {{ $diffLabel }}</span>
          <span class="chip {{ $headClass === 'mode-train' ? '' : 'orange' }}"><x-icon :name="$headIcon" /> {{ $mode?->is_timed ? $mode->time_limit_seconds.'s por pergunta' : 'Sem cronômetro' }}</span>
          <span class="chip gray">{{ $mode?->max_attempts ? $mode->max_attempts.' tentativa(s)' : 'Tentativas livres' }}</span>
        </div>
      </section>

      <section class="card stack">
        <div class="question" aria-live="assertive"><x-icon name="pin" /><span data-q-prompt>Preparando a pergunta…</span></div>
        <div data-q-chips></div>
        <div class="answer-box" data-answer aria-live="polite"><div class="muted bold">Sua resposta aparecerá aqui</div></div>
        <label class="field"><span class="sr-only">Escolher resposta da lista</span><select class="input" data-region-select></select></label>
        <div class="row">
          <button class="btn btn-outline grow" type="button" data-repeat><x-icon name="refresh" /> Repetir instrução</button>
          <button class="btn btn-green grow" type="button" data-confirm disabled>Responder no mapa <x-icon name="arrow-right" /></button>
          <button class="btn btn-primary grow hidden" type="button" data-next>Próxima pergunta <x-icon name="arrow-right" /></button>
        </div>
        <div class="row between wrap">
          <button class="btn btn-ghost btn-sm" type="button" data-skip><x-icon name="skip" /> Pular pergunta</button>
          <button class="btn btn-ghost btn-sm" type="button" data-finish><x-icon name="logout" /> {{ $mode?->is_scored ? 'Encerrar partida' : 'Concluir treino' }}</button>
        </div>
      </section>
    </div>

    <section class="card">
      <div class="card-title"><h3><x-icon name="pin" style="color:var(--orange)" /> <span data-map-title>Toque no mapa</span></h3></div>
      <p class="small muted" style="margin:-8px 0 10px">Toque na região no mapa tátil para responder — ou toque aqui na tela.</p>
      <div class="map-box" data-map>
        @include('partials.americas-map')
        <div class="map-tools">
          <button class="btn btn-sm btn-outline" type="button" data-view="americas"><x-icon name="globe" /> Américas</button>
          <button class="btn btn-sm btn-outline" type="button" data-view="brasil"><x-icon name="flag" /> Brasil</button>
          <button class="btn btn-sm btn-outline" type="button" data-map-all title="Alternar zoom da missão"><x-icon name="zoom-out" /></button>
        </div>
        <span class="handwrite map-deco" style="left:14px;bottom:44px">Toque no mapa!</span>
        <div class="map-tip hidden"></div>
      </div>
      <div class="device wait" data-device style="margin-top:12px"><span class="dot"></span><div class="grow"><b>Procurando o mapa…</b><small>Verificando a conexão</small></div></div>
      <button class="btn btn-outline btn-block" type="button" data-repeat style="margin-top:10px"><x-icon name="volume" /> Ouvir instruções</button>
    </section>
  </div>
</div>
@endsection
