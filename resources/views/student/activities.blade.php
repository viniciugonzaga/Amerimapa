@extends('layouts.student')
@section('title', 'Atividade')

@php
    $train = $modes['TRAINING'] ?? null;
    $comp = $modes['CHALLENGE'] ?? null;
    $cur = $modes['EXPLORATION'] ?? null;
@endphp

@section('content')
<div class="page-head">
  <div class="title-note"><span class="sparks"></span><h1>Atividade</h1></div>
  <span class="handwrite">Você consegue!</span>
</div>
<p class="muted bold" style="margin-top:-10px">Escolha como quer jogar. Em todos os modos você responde no <b>mapa digital</b> (na tela) ou no <b>mapa físico</b> — o jogo pergunta antes de começar.</p>
<a class="dm-entry" style="margin:6px 0 18px" href="{{ route('digital') }}">
  <span class="ent-ico"><x-icon name="monitor" /></span>
  <div><h3>Mapa Digital</h3><p>Jogue Treino, Competição e Curiosidades no mapa da tela: clique, dê zoom e ouça as perguntas.</p></div>
  <span class="ent-go">Abrir mapa <x-icon name="arrow-right" /></span>
</a>

<div class="modes">
  <a class="mode-card mode-train" href="{{ route('activities.mode', 'treino') }}">
    <div class="big-ico"><x-icon name="refresh" /></div>
    <h2>Modo Treino</h2>
    <p>{{ $train?->description }}</p>
    <div class="tags"><span>Sem cronômetro</span><span>Tentativas livres</span><span>Fácil → Difícil</span></div>
    <span class="go"><x-icon name="arrow-right" /></span>
  </a>
  <a class="mode-card mode-comp" href="{{ route('activities.mode', 'competicao') }}">
    <div class="big-ico"><x-icon name="trophy" /></div>
    <h2>Modo Competição</h2>
    <p>{{ $comp?->description }}</p>
    <div class="tags"><span>{{ $comp?->time_limit_seconds }}s por pergunta</span><span>Vale ranking</span><span>Bônus</span></div>
    <span class="go"><x-icon name="arrow-right" /></span>
  </a>
  <a class="mode-card mode-cur" href="{{ route('explore') }}">
    <div class="big-ico"><x-icon name="bulb" /></div>
    <h2>Modo Curiosidades</h2>
    <p>{{ $cur?->description }}</p>
    <div class="tags"><span>35 países</span><span>27 estados</span>@if($me)<span>{{ $explored }} já explorados</span>@endif</div>
    <span class="go"><x-icon name="arrow-right" /></span>
  </a>
</div>

<div class="card-title" style="margin-top:30px"><h2><x-icon name="target" style="color:var(--orange)" /> Missões</h2><span class="small muted bold">Cada missão pode ser jogada no Treino ou na Competição</span></div>
<div class="grid g-2">
  @forelse ($activities as $a)
    <article class="card {{ $a->unlocked ? '' : 'flat' }}">
      <div class="act {{ $a->unlocked ? '' : 'locked' }}">
        <div class="ico"><x-icon :name="$a->unlocked ? $a->icon : 'lock'" /></div>
        <div class="grow">
          <div class="row between"><h3 style="margin:0">{{ $a->title }}</h3>@if ($a->completed)<span class="chip green"><x-icon name="check" /> {{ $a->best_percent }}%</span>@endif</div>
          <p class="small muted" style="margin:4px 0 8px">{{ $a->description }}</p>
          <div class="meta">
            <span><x-icon name="flag" /> Fase {{ $a->phase->number }}</span>
            <span><x-icon name="help" /> {{ $a->questions_count }} perguntas</span>
            <span><x-icon name="clock" /> {{ $a->estimated_minutes }} min</span>
            @if ($a->schoolClass)<span class="chip purple">{{ $a->schoolClass->name }}</span>@endif
          </div>
          @if ($a->completed)<div style="margin-top:10px"><x-bar :percent="$a->best_percent" color="green" /></div>@endif
        </div>
      </div>
      <div class="row end wrap" style="margin-top:14px">
        @if ($a->unlocked)
          <a class="btn btn-outline btn-sm" href="{{ route('play', ['atividade' => $a->id, 'modo' => $train?->id]) }}"><x-icon name="refresh" /> Treinar</a>
          <a class="btn btn-green btn-sm" href="{{ route('play', ['atividade' => $a->id, 'modo' => $comp?->id]) }}"><x-icon name="trophy" /> Competir</a>
        @else
          <span class="small muted bold"><x-icon name="lock" /> Conclua a fase anterior para liberar</span>
        @endif
      </div>
    </article>
  @empty
    <div class="card empty"><x-icon name="clipboard" />Nenhuma missão disponível.</div>
  @endforelse
</div>
@endsection
