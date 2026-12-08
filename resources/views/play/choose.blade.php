@extends('layouts.stage')
@section('title', 'Escolha o mapa')
@section('exit-url', $backUrl)
@section('stage-title')<span class="stage-mode {{ ['TRAINING' => 'mode-train', 'CHALLENGE' => 'mode-comp', 'CLASSROOM' => 'mode-class', 'EXPLORATION' => 'mode-cur'][$modeCode] ?? '' }}"><x-icon name="map" /> {{ $title }}</span>@if($subtitle)<span class="stage-sub">{{ $subtitle }}</span>@endif @endsection

@section('content')
<section class="choose">
  <div class="choose-head">
    <span class="handwrite">Antes de começar…</span>
    <h1>Em qual mapa você vai jogar?</h1>
    <p class="muted bold">As perguntas, as regras e os pontos são os mesmos nos dois mapas. Você pode trocar depois.</p>
  </div>

  <div class="choose-grid">
    <a class="choose-card digital {{ $last === 'digital' ? 'last' : '' }}" href="{{ $digitalUrl }}" data-choose="digital">
      @if ($last === 'digital')<span class="choose-tag">Sua última escolha</span>@endif
      <span class="choose-badge green"><x-icon name="monitor" /> Sempre disponível</span>
      <div class="choose-art" aria-hidden="true">
        <svg viewBox="0 0 220 150"><rect x="10" y="8" width="200" height="124" rx="14" fill="#2f6fec"/><rect x="20" y="18" width="180" height="104" rx="8" fill="#dff1ff"/>
          <path d="M60 34c14-8 30-6 38 4 6 8 2 16-6 20-6 3-8 10-2 16 8 8 4 22-8 26-10 3-14-6-20-14-6-8-16-12-14-24 1-12 4-22 12-28z" fill="#7fd09a" stroke="#1fa55b" stroke-width="2"/>
          <path d="M120 60c10-6 26-4 34 6 8 10 6 26-6 34-10 6-24 2-30-8-6-10-6-26 2-32z" fill="#ffd76b" stroke="#f5a400" stroke-width="2" class="choose-pulse"/>
          <path d="M150 92l20 12-9 2 5 10-4 2-5-10-7 6z" fill="#fff" stroke="#1e2b4a" stroke-width="2" stroke-linejoin="round" class="choose-cursor"/>
          <rect x="88" y="132" width="44" height="10" rx="3" fill="#1f4fb8"/></svg>
      </div>
      <h2>Mapa Digital</h2>
      <ul>
        <li><x-icon name="pointer" /> Clique ou toque nos países e estados na tela</li>
        <li><x-icon name="layers" /> Zoom, camadas (Américas, Caribe, Brasil…) e legenda</li>
        <li><x-icon name="captions" /> Legenda da pergunta + botão de áudio</li>
        <li><x-icon name="sparkles" /> LED e sons virtuais iguais aos do mapa físico</li>
      </ul>
      <span class="btn btn-green btn-lg btn-block">Jogar no mapa digital <x-icon name="arrow-right" /></span>
    </a>

    <a class="choose-card physical {{ $last === 'fisico' ? 'last' : '' }} {{ $deviceOnline ? '' : 'off' }}" href="{{ $physicalUrl }}" data-choose="fisico">
      @if ($last === 'fisico')<span class="choose-tag">Sua última escolha</span>@endif
      <span class="choose-badge {{ $deviceOnline ? 'green' : 'red' }}"><x-icon :name="$deviceOnline ? 'wifi' : 'wifi-off'" /> {{ $deviceOnline ? 'Mapa conectado' : 'Mapa desconectado' }}</span>
      <div class="choose-art" aria-hidden="true">
        <svg viewBox="0 0 220 150"><rect x="14" y="30" width="192" height="100" rx="12" fill="#c9a26b"/><rect x="22" y="38" width="176" height="84" rx="8" fill="#e9d3a8"/>
          <path d="M60 50c12-6 26-4 32 4 5 7 1 14-5 17-5 3-6 9-1 14 6 7 3 19-7 22-9 3-12-5-17-12-5-7-14-10-12-21 1-10 4-19 10-24z" fill="#a8d5a2" stroke="#6b8f4e" stroke-width="2"/>
          <path d="M118 66c9-5 22-3 29 5 7 9 5 22-5 29-9 5-21 2-26-7-5-9-5-22 2-27z" fill="#f2c38b" stroke="#b07a3a" stroke-width="2"/>
          <circle cx="182" cy="48" r="7" fill="{{ $deviceOnline ? '#1fa55b' : '#9aa7bd' }}" class="{{ $deviceOnline ? 'choose-led' : '' }}"/><rect x="168" y="100" width="26" height="14" rx="3" fill="#7b8aa6"/></svg>
      </div>
      <h2>Mapa Físico</h2>
      <ul>
        <li><x-icon name="hand" /> Toque no mapa tátil de madeira (ESP32)</li>
        <li><x-icon name="volume" /> Áudio do DFPlayer e LED de verdade</li>
        <li><x-icon name="cpu" /> {{ $device ? 'Dispositivo '.$device->device_id : 'Nenhum mapa cadastrado' }}</li>
        @unless ($deviceOnline)<li class="warn"><x-icon name="wifi-off" /> Sem conexão agora: dá para jogar, respondendo pelo mapa da tela até ele ligar.</li>@endunless
      </ul>
      <span class="btn {{ $deviceOnline ? 'btn-primary' : 'btn-outline' }} btn-lg btn-block">Jogar no mapa físico <x-icon name="arrow-right" /></span>
    </a>
  </div>

  @if (!$deviceOnline)
    <p class="choose-hint"><x-icon name="bulb" /> O mapa físico ainda não está ligado — o <b>Mapa Digital</b> tem todas as funções dele.</p>
  @endif
</section>
@endsection
