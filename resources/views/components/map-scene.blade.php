@props(['size' => 'md', 'avatars' => true, 'note' => null])
{{-- Cena animada só com imagens do projeto: imagem_mapa.png + avatares + bússola + toque pulsando --}}
<div {{ $attributes->merge(['class' => "map-scene map-scene-{$size}"]) }} aria-hidden="true">
  <div class="ms-sea"></div>
  <img class="ms-map" src="{{ asset('images/imagem_mapa.png') }}" alt="">
  <span class="ms-touch"><i></i><i></i></span>
  <svg class="ms-compass" viewBox="0 0 48 48"><circle cx="24" cy="24" r="21" fill="#fff" stroke="#2f6fec" stroke-width="3"/><path d="M24 7l5 17-5 17-5-17z" fill="#ff8a1f"/><path d="M24 24l5 0-5 17-5-17z" fill="#2f6fec"/><circle cx="24" cy="24" r="3" fill="#12306b"/></svg>
  @if ($avatars)
    <img class="ms-av ms-av1" src="{{ asset('images/avatars/menina-1.png') }}" alt="">
    <img class="ms-av ms-av2" src="{{ asset('images/avatars/menino-2.png') }}" alt="">
    <img class="ms-av ms-av3" src="{{ asset('images/avatars/menina-2.png') }}" alt="">
  @endif
  @if ($note)<span class="handwrite ms-note">{{ $note }}</span>@endif
</div>
