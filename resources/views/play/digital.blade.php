@extends('layouts.stage')
@php
    $code = $mode?->code;
    $texts = config('amerimapa.mode_texts.'.$code) ?? [];
    $cfg = [
        'matchId' => $match?->id,
        'start' => array_filter([
            'activityId' => $activity?->id,
            'modeId' => request()->integer('modo') ?: (!$activity ? $mode?->id : null),
            'phaseId' => !$activity ? $phase?->id : null,
            'difficulty' => $difficulty,
        ]),
        'focusIsos' => $focusIsos,
        'mode' => [
            'code' => $code, 'name' => $mode?->name, 'scored' => (bool) $mode?->is_scored, 'timed' => (bool) $mode?->is_timed,
            'seconds' => $mode?->time_limit_seconds, 'attempts' => $mode?->max_attempts, 'perMatch' => $mode?->questions_per_match,
        ],
        'texts' => $texts,
        'title' => $activity?->title ?? ($phase ? 'Fase '.$phase->number.' — '.$phase->title : ''),
        'difficulty' => $difficulty,
        'teams' => $code === 'CLASSROOM',
        'staff' => (bool) $me?->isStaff(),
        'playUrl' => route('play'),
        'resultUrl' => route('match.result', ['match' => '__ID__']),
        'physicalUrl' => request()->fullUrlWithQuery(['mapa' => 'fisico']),
    ];
    $modeClass = ['TRAINING' => 'mode-train', 'CHALLENGE' => 'mode-comp', 'CLASSROOM' => 'mode-class'][$code] ?? 'mode-comp';
    $modeIcon = ['TRAINING' => 'refresh', 'CHALLENGE' => 'trophy', 'CLASSROOM' => 'users'][$code] ?? 'target';
    $diffLabel = ['EASY' => 'Fácil', 'MEDIUM' => 'Médio', 'HARD' => 'Difícil'][$difficulty] ?? 'Do fácil ao difícil';
    $exit = $me?->isStaff() && $code === 'CLASSROOM' ? route('teacher.activities.index') : route('activities');
@endphp
@section('title', 'Mapa Digital · Modo '.($mode?->name ?? 'Jogo'))
@section('exit-url', $exit)
@section('stage-title')<span class="stage-mode {{ $modeClass }}"><x-icon :name="$modeIcon" /> Modo {{ $mode?->name }}</span><span class="stage-sub">{{ $cfg['title'] }}</span>@endsection
@section('stage-actions')
  <button class="icon-btn" type="button" data-dm-help aria-label="Como jogar (H)" title="Como jogar (H)"><x-icon name="help" /></button>
  <button class="icon-btn" type="button" data-dm-sound aria-label="Ligar/desligar sons" title="Sons do mapa"><x-icon name="volume" /></button>
  <button class="icon-btn" type="button" data-dm-full aria-label="Tela cheia" title="Tela cheia"><x-icon name="expand" /></button>
  <a class="btn btn-ghost btn-sm stage-switch" href="{{ $cfg['physicalUrl'] }}" data-dm-switch><x-icon name="hand" /> <span>Usar mapa físico</span></a>
@endsection

@section('content')
<div class="dm {{ $modeClass }}" data-digital-game='@json($cfg)' data-mode="{{ $code }}">
  {{-- HUD superior --}}
  <div class="dm-hud" role="group" aria-label="Placar da partida">
    <div class="hud-block hud-q"><small>Pergunta</small><b data-hud-counter>—</b><div class="steps" data-hud-steps></div></div>
    <div class="hud-block hud-score" title="{{ $mode?->is_scored ? 'Pontos da partida' : 'O Treino não vale pontos' }}"><x-icon name="star" /><div><small>Pontos</small><b data-hud-score>0</b></div></div>
    <div class="hud-block hud-streak" title="Acertos seguidos"><x-icon name="fire" /><div><small>Sequência</small><b data-hud-streak>0</b></div></div>
    <div class="hud-block hud-attempts" title="Tentativas desta pergunta"><small>Tentativas</small><span data-hud-attempts></span></div>
    <div class="hud-block hud-timer {{ $mode?->is_timed ? '' : 'untimed' }}" data-hud-timer title="Tempo da pergunta">
      <svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="19" class="t-bg"/><circle cx="22" cy="22" r="19" class="t-fg" data-hud-ring/></svg>
      <b data-hud-time>{{ $mode?->is_timed ? $mode->time_limit_seconds : '∞' }}</b>
    </div>
    <div class="hud-block hud-team hidden" data-hud-team></div>
  </div>

  <div class="dm-grid">
    {{-- Mapa jogável --}}
    <section class="dm-stage" data-dm-stage aria-label="Mapa digital das Américas">
      <div class="dm-layers" role="toolbar" aria-label="Camadas do mapa" data-dm-layers></div>
      <div class="dm-map" data-dm-map tabindex="0" aria-describedby="dm-keys">
        @include('partials.americas-map')
        <div class="dm-tip hidden" data-dm-tip></div>
      </div>
      <div class="dm-zoom" role="group" aria-label="Zoom">
        <button type="button" class="dm-zbtn" data-zoom="in" aria-label="Aproximar (+)" title="Aproximar (+)"><x-icon name="zoom-in" /></button>
        <button type="button" class="dm-zbtn" data-zoom="out" aria-label="Afastar (−)" title="Afastar (−)"><x-icon name="zoom-out" /></button>
        <button type="button" class="dm-zbtn" data-zoom="fit" aria-label="Ver a missão (0)" title="Ver a missão (0)"><x-icon name="crosshair" /></button>
      </div>
      <div class="dm-crumb" data-dm-crumb>Américas</div>
      <details class="dm-legend" open>
        <summary><x-icon name="layers" /> Legenda do mapa</summary>
        <div data-dm-legend></div>
      </details>
      <div class="dm-device" data-dm-device title="Mapa digital: o LED e o som avisam se você acertou">
        <span class="dm-led" data-dm-led></span>
        <div><b>Mapa digital</b><small data-dm-device-text>Pronto</small></div>
        <span class="dm-wave" aria-hidden="true"><i></i><i></i><i></i></span>
      </div>
      <p class="sr-only" id="dm-keys">Use Tab para passar pelos países, Enter para escolher, setas para mover o mapa, + e − para zoom.</p>
    </section>

    {{-- Painel da pergunta --}}
    <aside class="dm-panel">
      <section class="dm-caption card" aria-live="polite">
        <div class="dm-cap-head">
          <span class="dm-cap-label"><x-icon name="captions" /> Legenda da pergunta</span>
          <span data-dm-chips></span>
        </div>
        <p class="dm-prompt" data-dm-prompt>Preparando a pergunta…</p>
        <div class="row wrap dm-cap-actions">
          <button class="btn btn-outline btn-sm" type="button" data-dm-audio><x-icon name="headphones" /> Ouvir áudio <kbd>A</kbd></button>
          <span class="dm-hint" data-dm-hint>{{ $texts['Mensagem durante o jogo'] ?? '' }}</span>
        </div>
        <div class="dm-audio-msg hidden" data-dm-audio-msg role="status"><x-icon name="volume-off" /> <span>Áudio ainda em processamento, leia a legenda para resolver a pergunta.</span></div>
      </section>

      <section class="dm-answer card" data-dm-answer>
        <div class="dm-answer-body" data-dm-selection>
          <x-icon name="pointer" /><div><b>Escolha no mapa</b><small>Clique ou toque na região. Arraste para mover e use a rodinha (ou os dedos) para dar zoom.</small></div>
        </div>
        <div class="row dm-answer-actions">
          <button class="btn btn-ghost btn-sm" type="button" data-dm-clear disabled><x-icon name="x" /> Limpar</button>
          <button class="btn btn-green grow" type="button" data-dm-confirm disabled>Responder <kbd>Enter</kbd></button>
        </div>
      </section>

      <section class="dm-feedback card hidden" data-dm-feedback aria-live="assertive"></section>

      <section class="dm-teams card hidden" data-dm-teams></section>

      <div class="row between wrap dm-actions">
        <button class="btn btn-ghost btn-sm" type="button" data-dm-skip><x-icon name="skip" /> Pular pergunta</button>
        <button class="btn btn-ghost btn-sm" type="button" data-dm-finish><x-icon name="logout" /> {{ $mode?->is_scored ? 'Encerrar partida' : 'Concluir treino' }}</button>
      </div>

      <details class="dm-settings card">
        <summary><x-icon name="settings" /> Ajustes do mapa</summary>
        <label class="switch-row"><input type="checkbox" data-set="confirm"> <span>Confirmar antes de responder <small>Desligado = tocou, respondeu (igual ao mapa físico)</small></span></label>
        <label class="switch-row"><input type="checkbox" data-set="names"> <span>Mostrar nomes ao passar o mouse <small>Só no Treino</small></span></label>
        <label class="switch-row"><input type="checkbox" data-set="colors"> <span>Colorir as regiões <small>América do Norte, Central e Sul · regiões do Brasil (só no Treino)</small></span></label>
        <label class="switch-row"><input type="checkbox" data-set="autoplay"> <span>Tocar o áudio da pergunta sozinho</span></label>
        <label class="switch-row"><input type="checkbox" data-set="sound"> <span>Sons e LED do mapa</span></label>
      </details>

      <details class="dm-a11y card">
        <summary><x-icon name="accessibility" /> Responder pela lista (acessível)</summary>
        <label class="field"><span class="sr-only">Escolher a resposta da lista</span><select class="input" data-dm-select></select></label>
      </details>
    </aside>
  </div>

  {{-- Abertura do modo --}}
  <div class="dm-overlay" data-dm-intro>
    <div class="dm-intro card">
      <div class="dm-intro-badge {{ $modeClass }}"><x-icon :name="$modeIcon" /></div>
      <span class="handwrite">Mapa Digital</span>
      <h1>{{ $texts['Título'] ?? 'Modo '.$mode?->name }}</h1>
      <p class="bold">{{ $texts['Frase de apresentação'] ?? $mode?->description }}</p>
      <div class="row wrap center-row" style="gap:6px;margin:12px 0">
        <span class="chip"><x-icon name="flag" /> {{ $cfg['title'] }}</span>
        <span class="chip {{ ['EASY' => 'green', 'MEDIUM' => 'yellow', 'HARD' => 'red'][$difficulty] ?? 'gray' }}">{{ $diffLabel }}</span>
        <span class="chip orange"><x-icon name="clock" /> {{ $mode?->is_timed ? $mode->time_limit_seconds.' s por pergunta' : 'Sem cronômetro' }}</span>
        <span class="chip gray"><x-icon name="heart" /> {{ $mode?->max_attempts ? $mode->max_attempts.' tentativa(s)' : 'Tentativas livres' }}</span>
        <span class="chip {{ $mode?->is_scored ? 'yellow' : 'gray' }}"><x-icon name="star" /> {{ $mode?->is_scored ? 'Vale pontos' : 'Não vale pontos' }}</span>
      </div>
      <div class="dm-team-setup {{ $cfg['teams'] ? '' : 'collapsed' }}" data-dm-team-setup>
        <label class="switch-row"><input type="checkbox" data-team-toggle {{ $cfg['teams'] ? 'checked' : '' }}> <span><b>Jogar em equipes</b> <small>Vários jogadores na mesma tela: cada pergunta é a vez de uma equipe.</small></span></label>
        <div class="dm-team-names" data-team-names></div>
      </div>
      <button class="btn btn-green btn-lg" type="button" data-dm-start><x-icon name="play" class="fill" /> <span data-dm-start-label>{{ $match ? 'Continuar partida' : 'Começar!' }}</span></button>
      <button class="btn btn-ghost btn-sm" type="button" data-dm-help style="margin-top:8px"><x-icon name="help" /> Como jogar no mapa digital</button>
    </div>
  </div>

  {{-- Como jogar --}}
  <div class="dm-overlay hidden" data-dm-tutorial>
    <div class="dm-tutorial card" role="dialog" aria-modal="true" aria-label="Como jogar no mapa digital">
      <h2><x-icon name="help" /> Como jogar no Mapa Digital</h2>
      <ol class="dm-steps">
        <li><span class="n">1</span><div><b>Leia a legenda</b><small>A pergunta aparece no quadro "Legenda da pergunta". Toque em <b>Ouvir áudio</b> para escutar.</small></div></li>
        <li><span class="n">2</span><div><b>Procure no mapa</b><small>Arraste para mover, use a rodinha do mouse, os dedos ou os botões <b>+ −</b> para o zoom. As abas mudam a camada: Américas, Norte, Central, Caribe, Sul e Brasil.</small></div></li>
        <li><span class="n">3</span><div><b>Toque na região</b><small>Clique no país ou estado. Com "Confirmar antes de responder" ligado, aperte <b>Responder</b>; desligado, o toque já responde, como no mapa físico.</small></div></li>
        <li><span class="n">4</span><div><b>Veja o LED</b><small><i class="led-dot green"></i> verde = acertou · <i class="led-dot yellow"></i> amarelo = tente de novo · <i class="led-dot red"></i> vermelho = a pergunta fechou. A resposta certa pisca no mapa.</small></div></li>
      </ol>
      <p class="small muted"><b>Atalhos:</b> <kbd>Enter</kbd> responder · <kbd>Esc</kbd> limpar · <kbd>A</kbd> áudio · <kbd>+</kbd>/<kbd>−</kbd> zoom · <kbd>0</kbd> ver a missão · setas movem o mapa · <kbd>H</kbd> ajuda</p>
      <button class="btn btn-primary btn-block" type="button" data-dm-close>Entendi!</button>
    </div>
  </div>

  <div class="dm-overlay hidden" data-dm-count><div class="dm-count" data-dm-count-n>3</div></div>
</div>
@endsection
