@extends($me?->isStaff() ? 'layouts.teacher' : 'layouts.student')
@section('title', 'Mapa Digital')

@php
    $train = $modes['TRAINING'] ?? null; $comp = $modes['CHALLENGE'] ?? null; $class = $modes['CLASSROOM'] ?? null;
    $diffs = ['' => 'Do fácil ao difícil', 'EASY' => 'Fácil', 'MEDIUM' => 'Médio', 'HARD' => 'Difícil'];
    $firstOpen = collect($phases)->firstWhere('unlocked', true);
@endphp

@section('content')
<section class="dm-hero">
  <div class="dm-hero-text">
    <span class="handwrite">Sem o mapa de madeira? Sem problema!</span>
    <h1>Mapa <span class="scribble">Digital</span></h1>
    <p class="bold">O mapa das Américas para jogar na tela: os {{ $totals['countries'] }} países, os {{ $totals['states'] }} estados do Brasil e as {{ $totals['questions'] }} perguntas, com as mesmas regras, pontos, LED e sons do mapa físico.</p>
    <div class="row wrap" style="gap:8px">
      <a class="btn btn-green btn-lg" href="#jogar"><x-icon name="play" class="fill" /> Escolher e jogar</a>
      <a class="btn btn-outline btn-lg" href="{{ route('explore', ['mapa' => 'digital']) }}"><x-icon name="bulb" /> Explorar curiosidades</a>
    </div>
  </div>
  <div class="dm-hero-art" aria-hidden="true">
    <x-map-scene size="sm" />
    <span class="dm-hero-led"></span>
  </div>
</section>

<div class="grid g-3 dm-modes" style="margin:18px 0">
  @foreach ([[$train, 'mode-train', 'refresh', 'Sem pressa, tentativas livres e curiosidade a cada acerto.'], [$comp, 'mode-comp', 'trophy', 'Tempo, 2 tentativas, pontos e ranking.'], [$modes['EXPLORATION'] ?? null, 'mode-cur', 'bulb', 'Toque em qualquer lugar e descubra uma curiosidade.']] as [$m, $cls, $icon, $txt])
    @continue(!$m)
    <a class="mode-card {{ $cls }}" href="{{ $m->code === 'EXPLORATION' ? route('explore', ['mapa' => 'digital']) : '#jogar' }}" @if($m->code !== 'EXPLORATION') data-pick-mode="{{ $m->id }}" @endif>
      <span class="big-ico"><x-icon :name="$icon" /></span>
      <h3>Modo {{ $m->name }}</h3>
      <p>{{ $txt }}</p>
    </a>
  @endforeach
</div>

<form method="GET" action="{{ route('play') }}" class="card stack" id="jogar">
  <input type="hidden" name="mapa" value="digital">
  <div class="card-title"><h3><x-icon name="map" style="color:var(--blue)" /> Monte a sua partida no mapa digital</h3></div>

  <div>
    <p class="bold small" style="margin:0 0 6px">1. Modo</p>
    <div class="diff-pick" role="radiogroup" aria-label="Modo">
      @foreach (array_filter([$train, $comp, $me?->isStaff() ? $class : null]) as $m)
        <label><input type="radio" name="modo" value="{{ $m->id }}" @checked($loop->first)><span>{{ $m->name }}</span></label>
      @endforeach
    </div>
  </div>
  <div>
    <p class="bold small" style="margin:0 0 6px">2. Dificuldade</p>
    <div class="diff-pick" role="radiogroup" aria-label="Dificuldade">
      @foreach ($diffs as $value => $label)
        <label><input type="radio" name="dificuldade" value="{{ $value }}" @checked($value === '')><span><i class="diff-dot diff-{{ $value ?: 'ALL' }}"></i> {{ $label }}</span></label>
      @endforeach
    </div>
  </div>
  <div>
    <p class="bold small" style="margin:0 0 6px">3. Fase</p>
    <div class="pick-list dm-phase-list">
      @foreach ($phases as $p)
        @php($c = collect($counts[$p['phase']->id] ?? [])->pluck('c', 'difficulty'))
        <label class="pick-item {{ $p['unlocked'] ? '' : 'locked' }}">
          <input type="radio" name="fase" value="{{ $p['phase']->id }}" @disabled(!$p['unlocked']) @checked($firstOpen && $p['phase']->id === $firstOpen['phase']->id)>
          <span class="act"><span class="ico" style="width:40px;height:40px;background:var(--purple-50);color:var(--purple)"><x-icon :name="$p['unlocked'] ? 'flag' : 'lock'" /></span></span>
          <span class="grow"><b>Fase {{ $p['phase']->number }} — {{ $p['phase']->title }}</b>
            <span class="tiny muted" style="display:block">
              @if ($p['unlocked'])
                <i class="diff-dot diff-EASY"></i> {{ $c['EASY'] ?? 0 }} · <i class="diff-dot diff-MEDIUM"></i> {{ $c['MEDIUM'] ?? 0 }} · <i class="diff-dot diff-HARD"></i> {{ $c['HARD'] ?? 0 }} perguntas
              @else
                Conclua a fase {{ $p['requirement']['previousPhaseNumber'] }} com {{ $p['requirement']['minScore'] }} pts ou {{ $p['requirement']['minAccuracy'] }}% de acertos
              @endif
            </span></span>
        </label>
      @endforeach
    </div>
  </div>
  <button class="btn btn-green btn-lg btn-block" type="submit"><x-icon name="play" class="fill" /> Jogar no mapa digital</button>
</form>

@if ($activities->count())
<section class="card" style="margin-top:18px">
  <div class="card-title"><h3><x-icon name="clipboard" style="color:var(--orange)" /> Missões no mapa digital</h3></div>
  <div class="grid g-2" style="gap:10px">
    @foreach ($activities as $a)
      <div class="pick-item {{ $a->unlocked ? '' : 'locked' }}">
        <span class="act"><span class="ico" style="width:40px;height:40px"><x-icon :name="$a->unlocked ? $a->icon : 'lock'" /></span></span>
        <span class="grow"><b>{{ $a->title }}</b><span class="tiny muted" style="display:block">Fase {{ $a->phase->number }} · {{ $a->questions_count }} perguntas</span></span>
        @if ($a->unlocked)
          <a class="btn btn-outline btn-sm" href="{{ route('play', ['atividade' => $a->id, 'modo' => $train?->id, 'mapa' => 'digital']) }}">Treinar</a>
          <a class="btn btn-green btn-sm" href="{{ route('play', ['atividade' => $a->id, 'modo' => $comp?->id, 'mapa' => 'digital']) }}">Competir</a>
        @endif
      </div>
    @endforeach
  </div>
</section>
@endif

<section class="card dm-how" style="margin-top:18px">
  <div class="card-title"><h3><x-icon name="help" style="color:var(--green)" /> Como o mapa digital funciona</h3></div>
  <div class="grid g-4" style="gap:12px">
    <div><span class="n">1</span><b>Legenda e áudio</b><p class="small muted">A pergunta aparece escrita. O botão "Ouvir áudio" toca a narração; se ela ainda não existir, o jogo avisa para ler a legenda.</p></div>
    <div><span class="n">2</span><b>Mapa clicável</b><p class="small muted">Arraste, dê zoom e troque a camada (Américas, Norte, Central, Caribe, Sul, Brasil). Toque na região para responder.</p></div>
    <div><span class="n">3</span><b>LED e sons</b><p class="small muted">Verde acertou, amarelo tente de novo, vermelho a pergunta fechou — igual ao mapa físico. A resposta certa pisca.</p></div>
    <div><span class="n">4</span><b>Vários jogadores</b><p class="small muted">Ative "Jogar em equipes" na abertura: cada pergunta é a vez de uma equipe, com placar na tela.</p></div>
  </div>
</section>
@endsection
