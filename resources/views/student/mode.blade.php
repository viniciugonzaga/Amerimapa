@extends('layouts.student')
@section('title', 'Modo '.$mode->name)

@php
    $isComp = $slug === 'competicao';
    $diffs = ['' => 'Todas', 'EASY' => 'Fácil', 'MEDIUM' => 'Médio', 'HARD' => 'Difícil'];
@endphp

@section('content')
<a href="{{ route('activities') }}" class="small bold"><x-icon name="arrow-left" /> Voltar aos modos</a>
<div class="mode-head {{ $isComp ? 'mode-comp' : 'mode-train' }}" style="margin:10px 0 18px">
  <x-icon :name="$isComp ? 'trophy' : 'refresh'" />
  <div class="grow"><h1>Modo {{ $mode->name }}</h1><p style="margin:0;font-weight:700;opacity:.95">{{ $mode->description }}</p></div>
  <span class="handwrite" style="color:#fff">{{ $isComp ? 'Valendo pontos!' : 'Sem pressa!' }}</span>
</div>

<form method="GET" action="{{ route('play') }}" class="stack">
  <input type="hidden" name="modo" value="{{ $mode->id }}">

  <section class="card">
    <div class="card-title"><h3><x-icon name="target" style="color:var(--orange)" /> 1. Escolha a dificuldade</h3></div>
    <div class="diff-pick" role="radiogroup" aria-label="Dificuldade">
      @foreach ($diffs as $value => $label)
        <label><input type="radio" name="dificuldade" value="{{ $value }}" @checked($value === '')><span><i class="diff-dot diff-{{ $value ?: 'ALL' }}"></i> {{ $label }}</span></label>
      @endforeach
    </div>
    <p class="small muted" style="margin:10px 0 0">Fácil vale 10 pontos, médio 20 e difícil 30{{ $isComp ? ', com bônus por velocidade e por sequência de acertos' : ' (no Treino a pontuação não conta para o ranking)' }}.</p>
  </section>

  <div class="grid g-2">
    <section class="card">
      <div class="card-title"><h3><x-icon name="map" style="color:var(--blue)" /> 2a. Jogue uma missão</h3></div>
      <div class="pick-list">
        @foreach ($activities as $a)
          <label class="pick-item {{ $a->unlocked ? '' : 'locked' }}">
            <input type="radio" name="atividade" value="{{ $a->id }}" @disabled(!$a->unlocked) @checked($loop->first)>
            <span class="act"><span class="ico" style="width:40px;height:40px"><x-icon :name="$a->unlocked ? $a->icon : 'lock'" /></span></span>
            <span class="grow"><b>{{ $a->title }}</b><span class="tiny muted" style="display:block">Fase {{ $a->phase->number }} · {{ $a->questions_count }} perguntas{{ $a->completed ? ' · melhor: '.$a->best_percent.'%' : '' }}</span></span>
          </label>
        @endforeach
      </div>
      <button class="btn btn-green btn-block btn-lg" type="submit" style="margin-top:14px"><x-icon name="play" class="fill" /> Começar missão</button>
    </section>

    <section class="card">
      <div class="card-title"><h3><x-icon name="flag" style="color:var(--purple)" /> 2b. Ou jogue uma fase inteira</h3></div>
      <div class="pick-list">
        @foreach ($phases as $p)
          @php($c = collect($counts[$p['phase']->id] ?? [])->pluck('c', 'difficulty'))
          <a class="pick-item {{ $p['unlocked'] ? '' : 'locked' }}" @if($p['unlocked']) href="{{ route('play', ['modo' => $mode->id, 'fase' => $p['phase']->id]) }}" data-phase-link @endif style="color:inherit;text-decoration:none">
            <span class="act"><span class="ico" style="width:40px;height:40px;background:var(--purple-50);color:var(--purple)"><x-icon :name="$p['unlocked'] ? 'flag' : 'lock'" /></span></span>
            <span class="grow"><b>Fase {{ $p['phase']->number }} — {{ $p['phase']->title }}</b>
              <span class="tiny muted" style="display:block">
                @if ($p['unlocked'])
                  <i class="diff-dot diff-EASY"></i> {{ $c['EASY'] ?? 0 }} · <i class="diff-dot diff-MEDIUM"></i> {{ $c['MEDIUM'] ?? 0 }} · <i class="diff-dot diff-HARD"></i> {{ $c['HARD'] ?? 0 }}{{ $p['bestScore'] ? ' · melhor: '.$p['bestScore'].' pts' : '' }}
                @else
                  Conclua a fase {{ $p['requirement']['previousPhaseNumber'] }} com {{ $p['requirement']['minScore'] }} pts ou {{ $p['requirement']['minAccuracy'] }}% de acertos
                @endif
              </span></span>
            @if($p['unlocked'])<x-icon name="chevron-right" />@endif
          </a>
        @endforeach
      </div>
    </section>
  </div>
</form>
@endsection
