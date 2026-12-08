/* ==========================================================================
   AmeriMapa — MAPA DIGITAL
   Substitui o mapa físico (ESP32 + MPR121 + DFPlayer) por um mapa jogável na
   tela, usando a MESMA API: /matches (Treino, Competição, Sala de Aula) e
   /regions/{id}/explore (Curiosidades). Cada toque vira uma resposta com
   source = "DIGITAL"; o retorno da API (feedback.led, feedback.audioUrl,
   curiosity...) acende o LED virtual e toca o som, como o mapa de madeira.

   Peças:  Store (ajustes) · Sound (sons + áudios) · DigitalMap (pan, zoom,
           camadas, legenda) · DigitalGame (partidas) · DigitalExplore
   ========================================================================== */
(function () {
  'use strict';
  const A = window.AmeriMapa;
  if (!A) return;
  const { get, post, toast, speak, regions, confetti, celebrate, esc, calm } = A;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const icon = (name, cls = '') => `<svg class="icon ${cls}" aria-hidden="true"><use href="#i-${name}"/></svg>`;
  const AUDIO_MISSING = 'Áudio ainda em processamento, leia a legenda para resolver a pergunta.';

  // ─── Ajustes guardados no navegador ─────────────────────────────────────
  const Store = {
    get(k, d) { try { const v = localStorage.getItem('amerimapa:' + k); return v === null ? d : JSON.parse(v); } catch { return d; } },
    set(k, v) { try { localStorage.setItem('amerimapa:' + k, JSON.stringify(v)); } catch { /* modo privado */ } },
  };

  // ─── Sons: arquivos MP3 (mesmos do DFPlayer) + sons sintetizados ─────────
  class Sound {
    constructor() { this.on = Store.get('sound', true); this.ctx = null; this.current = null; this.onState = null; }
    unlock() {
      if (!this.ctx) { const C = window.AudioContext || window.webkitAudioContext; if (C) { try { this.ctx = new C(); } catch { this.ctx = null; } } }
      if (this.ctx && this.ctx.state === 'suspended') this.ctx.resume();
    }
    tone(freq, start, dur, type = 'sine', vol = 0.16) {
      const c = this.ctx; if (!c) return;
      const t = c.currentTime + start;
      const o = c.createOscillator(); const g = c.createGain();
      o.type = type; o.frequency.setValueAtTime(freq, t);
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(vol, t + 0.015); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
      o.connect(g); g.connect(c.destination); o.start(t); o.stop(t + dur + 0.05);
    }
    sfx(name) {
      if (!this.on) return;
      this.unlock(); if (!this.ctx) return;
      const seq = {
        select: [[740, 0, 0.09, 'triangle', 0.12]],
        hover: [[1200, 0, 0.03, 'sine', 0.03]],
        correct: [[523, 0, 0.14, 'triangle'], [659, 0.1, 0.14, 'triangle'], [784, 0.2, 0.14, 'triangle'], [1047, 0.3, 0.32, 'triangle']],
        try: [[440, 0, 0.16, 'square', 0.06], [392, 0.15, 0.22, 'square', 0.06]],
        wrong: [[311, 0, 0.2, 'sawtooth', 0.07], [233, 0.18, 0.38, 'sawtooth', 0.07]],
        timeout: [[392, 0, 0.16, 'square', 0.06], [330, 0.16, 0.16, 'square', 0.06], [262, 0.32, 0.4, 'square', 0.06]],
        tick: [[1320, 0, 0.05, 'sine', 0.08]],
        start: [[392, 0, 0.12, 'triangle'], [523, 0.12, 0.12, 'triangle'], [659, 0.24, 0.24, 'triangle']],
        count: [[660, 0, 0.12, 'sine', 0.12]],
        go: [[990, 0, 0.3, 'triangle', 0.14]],
        discover: [[880, 0, 0.1, 'sine', 0.1], [1175, 0.08, 0.22, 'sine', 0.1]],
      }[name] || [];
      seq.forEach((n) => this.tone(...n));
    }
    /** Toca um arquivo. Resolve true se tocou, false se o arquivo não existe/falhou. */
    file(url) {
      if (!url) return Promise.resolve(false);
      this.stop();
      return new Promise((resolve) => {
        const a = new Audio(url);
        let done = false;
        const finish = (ok) => { if (!done) { done = true; resolve(ok); } };
        this.current = a;
        a.addEventListener('playing', () => { this.onState && this.onState(true); });
        a.addEventListener('ended', () => { this.onState && this.onState(false); });
        a.addEventListener('error', () => { this.onState && this.onState(false); finish(false); });
        a.play().then(() => finish(true)).catch(() => finish(false));
      });
    }
    stop() { if (this.current) { this.current.pause(); this.current = null; this.onState && this.onState(false); } }
    /** Feedback do DFPlayer: usa o MP3 da API quando existir; senão, som sintetizado. */
    feedback(fb, fallback) {
      if (!this.on) return;
      if (fb && fb.audioUrl) this.file(fb.audioUrl).then((ok) => { if (!ok) this.sfx(fallback); });
      else this.sfx(fallback);
    }
  }
  const sound = new Sound();

  // ─── Mapa digital: pan, zoom, camadas, hover, seleção e legenda ─────────
  const CARIBE = ['CUB', 'JAM', 'HTI', 'DOM', 'BHS', 'TTO', 'BRB', 'LCA', 'GRD', 'VCT', 'ATG', 'DMA', 'KNA'];
  const PART_CODE = { 'América do Norte': 'N', 'América Central': 'C', 'América do Sul': 'S' };
  const PART_COLORS = { N: ['#ffd9a8', 'América do Norte'], C: ['#c7b8ff', 'América Central'], S: ['#a9e3b8', 'América do Sul'] };
  const BRR_COLORS = { 'BRR-N': ['#9ad49c', 'Norte'], 'BRR-NE': ['#ffd76b', 'Nordeste'], 'BRR-CO': ['#ffb27a', 'Centro-Oeste'], 'BRR-SE': ['#8fc1ff', 'Sudeste'], 'BRR-S': ['#e8a6d8', 'Sul'] };

  class DigitalMap {
    constructor(stage, R, opts = {}) {
      this.stage = stage; this.R = R; this.opts = opts;
      this.box = $('[data-dm-map]', stage);
      this.svg = $('svg', this.box);
      this.tip = $('[data-dm-tip]', stage);
      this.crumb = $('[data-dm-crumb]', stage);
      const vb = this.svg.getAttribute('viewBox').split(/\s+/).map(Number);
      this.full = { x: vb[0], y: vb[1], w: vb[2], h: vb[3] };
      this.vb = { ...this.full };
      this.layer = 'americas';
      this.names = true; this.locked = false; this.dragged = false;
      this.svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
      this.decorate();
      this.buildLayers();
      this.bindPointer();
      this.bindKeys();
      $$('[data-zoom]', stage).forEach((b) => b.addEventListener('click', () => {
        const z = b.dataset.zoom;
        if (z === 'in') this.zoomBy(1.6); else if (z === 'out') this.zoomBy(1 / 1.6); else this.home();
      }));
    }

    /** Liga cada área do SVG à hierarquia da API (parte da América, região do Brasil). */
    decorate() {
      const { byIso, byId } = this.R;
      this.parts = { N: [], C: [], S: [] };
      $$('.map-country, .map-state, .map-hotspot', this.svg).forEach((el) => {
        const r = byIso[el.dataset.iso];
        if (!r) return;
        el.dataset.regionId = r.id;
        let p = r.parentId ? byId[r.parentId] : null;
        if (r.type === 'STATE' && p) { el.dataset.brr = p.isoCode || ''; }
        let guard = 0;
        while (p && p.parentId && guard++ < 6) p = byId[p.parentId];
        const part = p ? PART_CODE[p.name] : null;
        if (part) { el.dataset.part = part; if (!el.classList.contains('map-hotspot') && !this.parts[part].includes(el.dataset.iso) && el.classList.contains('map-country')) this.parts[part].push(el.dataset.iso); }
        if (!el.classList.contains('map-hotspot')) {
          el.setAttribute('tabindex', '0'); el.setAttribute('role', 'button'); el.setAttribute('aria-label', el.dataset.name);
          $('title', el)?.remove();
        }
      });
      $$('.map-hotspot', this.svg).forEach((h) => $('title', h)?.remove());
      this.stateIsos = $$('.map-state', this.svg).map((e) => e.dataset.iso);
    }

    buildLayers() {
      this.LAYERS = {
        americas: { label: 'Américas', icon: 'globe', isos: null },
        N: { label: 'Norte', icon: 'compass', isos: this.parts.N },
        C: { label: 'Central', icon: 'compass', isos: this.parts.C.filter((i) => !CARIBE.includes(i)) },
        caribe: { label: 'Caribe', icon: 'sparkles', isos: CARIBE },
        S: { label: 'Sul', icon: 'compass', isos: this.parts.S },
        brasil: { label: 'Brasil', icon: 'flag', isos: ['BRA', ...this.stateIsos] },
      };
      const bar = $('[data-dm-layers]', this.stage);
      if (!bar) return;
      bar.innerHTML = Object.entries(this.LAYERS).map(([k, l]) => `<button type="button" class="dm-layer" data-layer="${k}" aria-pressed="${k === 'americas'}">${icon(l.icon)}<span>${esc(l.label)}</span></button>`).join('');
      $$('[data-layer]', bar).forEach((b) => b.addEventListener('click', () => { sound.sfx('select'); this.setLayer(b.dataset.layer); }));
    }

    setLayer(key, animate = true) {
      const l = this.LAYERS[key];
      if (!l) return;
      this.layer = key;
      $$('[data-layer]', this.stage).forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.layer === key)));
      this.svg.classList.toggle('layer-brasil', key === 'brasil');
      $$('.map-country, .map-state, .map-hotspot', this.svg).forEach((el) => el.classList.toggle('dim', !!l.isos && !l.isos.includes(el.dataset.iso) && !(key === 'brasil' && el.classList.contains('map-state'))));
      if (l.isos) this.fit(l.isos, animate); else this.go({ ...this.full }, animate);
      if (this.crumb) this.crumb.textContent = key === 'americas' ? 'Américas' : (key === 'brasil' ? 'Américas › Brasil' : 'Américas › ' + l.label);
      this.opts.onLayer && this.opts.onLayer(key);
    }

    /** Volta para a missão (foco da atividade) ou para o mapa inteiro. */
    home() {
      const focus = this.opts.focusIsos || [];
      if (focus.length) {
        const br = focus.some((i) => String(i).startsWith('BR-'));
        if (br) this.setLayer('brasil'); else { this.setLayer('americas', false); this.fit(focus); }
      } else this.setLayer('americas');
    }

    bbox(isos) {
      const set = new Set(isos);
      let b = null;
      $$('.map-country, .map-state, .map-hotspot', this.svg).forEach((el) => {
        if (!set.has(el.dataset.iso)) return;
        const r = el.getBBox();
        b = b ? { x1: Math.min(b.x1, r.x), y1: Math.min(b.y1, r.y), x2: Math.max(b.x2, r.x + r.width), y2: Math.max(b.y2, r.y + r.height) } : { x1: r.x, y1: r.y, x2: r.x + r.width, y2: r.y + r.height };
      });
      return b;
    }

    fit(isos, animate = true, minW = 40) {
      const b = this.bbox(isos);
      if (!b) return;
      let w = Math.max(minW, b.x2 - b.x1), h = Math.max(minW * 0.9, b.y2 - b.y1);
      const pad = Math.max(w, h) * 0.12 + 4;
      w += pad * 2; h += pad * 2;
      const cx = (b.x1 + b.x2) / 2, cy = (b.y1 + b.y2) / 2;
      this.go({ x: cx - w / 2, y: cy - h / 2, w, h }, animate);
    }

    clamp(v) {
      const F = this.full;
      const w = Math.min(Math.max(v.w, F.w / 14), F.w * 1.15);
      const h = v.h * (w / v.w);
      const x = Math.min(Math.max(v.x, F.x - w * 0.4), F.x + F.w - w * 0.6);
      const y = Math.min(Math.max(v.y, F.y - h * 0.4), F.y + F.h - h * 0.6);
      return { x, y, w, h };
    }

    apply() {
      const v = this.vb;
      this.svg.setAttribute('viewBox', `${v.x.toFixed(2)} ${v.y.toFixed(2)} ${v.w.toFixed(2)} ${v.h.toFixed(2)}`);
      const scale = this.full.w / v.w;
      this.scale = scale;
      this.svg.classList.toggle('zoomed', scale > 2.2);
      const r = Math.max(1.4, 5 / Math.sqrt(scale));
      $$('.map-hotspot', this.svg).forEach((h) => h.setAttribute('r', r.toFixed(2)));
      this.stage.style.setProperty('--dm-zoom', scale.toFixed(2));
    }

    go(target, animate = true) {
      target = this.clamp(target);
      cancelAnimationFrame(this.anim);
      if (!animate || calm()) { this.vb = target; this.apply(); return; }
      const from = { ...this.vb }, start = performance.now(), dur = 520;
      const ease = (t) => 1 - Math.pow(1 - t, 3);
      const step = (now) => {
        const p = Math.min(1, (now - start) / dur), e = ease(p);
        this.vb = { x: from.x + (target.x - from.x) * e, y: from.y + (target.y - from.y) * e, w: from.w + (target.w - from.w) * e, h: from.h + (target.h - from.h) * e };
        this.apply();
        if (p < 1) this.anim = requestAnimationFrame(step);
      };
      this.anim = requestAnimationFrame(step);
    }

    toSvg(clientX, clientY) {
      const pt = this.svg.createSVGPoint(); pt.x = clientX; pt.y = clientY;
      const m = this.svg.getScreenCTM();
      return m ? pt.matrixTransform(m.inverse()) : { x: this.vb.x + this.vb.w / 2, y: this.vb.y + this.vb.h / 2 };
    }

    zoomBy(f, cx, cy) {
      const v = this.vb;
      if (cx === undefined) { cx = v.x + v.w / 2; cy = v.y + v.h / 2; }
      const w = v.w / f, h = v.h / f;
      this.go({ x: cx - (cx - v.x) / f, y: cy - (cy - v.y) / f, w, h }, cx === v.x + v.w / 2);
    }

    bindPointer() {
      const pts = new Map();
      let startVb = null, startPt = null, pinch = null;
      const svg = this.svg;
      svg.addEventListener('pointerdown', (e) => {
        if (e.button !== undefined && e.button !== 0) return;
        pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        this.dragged = false;
        startVb = { ...this.vb };
        startPt = { x: e.clientX, y: e.clientY };
        if (pts.size === 2) {
          const [a, b] = [...pts.values()];
          pinch = { d: Math.hypot(a.x - b.x, a.y - b.y), vb: { ...this.vb }, c: this.toSvg((a.x + b.x) / 2, (a.y + b.y) / 2) };
        }
      });
      svg.addEventListener('pointermove', (e) => {
        if (!pts.has(e.pointerId)) { this.hoverAt(e); return; }
        pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pts.size === 2 && pinch) {
          const [a, b] = [...pts.values()];
          const f = Math.hypot(a.x - b.x, a.y - b.y) / (pinch.d || 1);
          const w = pinch.vb.w / f, h = pinch.vb.h / f;
          this.vb = this.clamp({ x: pinch.c.x - (pinch.c.x - pinch.vb.x) / f, y: pinch.c.y - (pinch.c.y - pinch.vb.y) / f, w, h });
          this.apply(); this.dragged = true; return;
        }
        const dx = e.clientX - startPt.x, dy = e.clientY - startPt.y;
        if (!this.dragged && Math.hypot(dx, dy) < 7) return;
        if (!this.dragged) { this.dragged = true; try { svg.setPointerCapture(e.pointerId); } catch { /* ok */ } this.box.classList.add('grabbing'); this.hideTip(); }
        const rect = svg.getBoundingClientRect();
        const k = Math.max(startVb.w / rect.width, startVb.h / rect.height);
        this.vb = this.clamp({ x: startVb.x - dx * k, y: startVb.y - dy * k, w: startVb.w, h: startVb.h });
        this.apply();
      });
      const up = (e) => { pts.delete(e.pointerId); if (pts.size < 2) pinch = null; this.box.classList.remove('grabbing'); if (pts.size === 1) { const p = [...pts.values()][0]; startPt = p; startVb = { ...this.vb }; } };
      svg.addEventListener('pointerup', up);
      svg.addEventListener('pointercancel', up);
      svg.addEventListener('pointerleave', () => { if (!pts.size) { this.hideTip(); this.unhover(); } });
      svg.addEventListener('wheel', (e) => {
        e.preventDefault();
        const p = this.toSvg(e.clientX, e.clientY);
        const f = Math.exp(-e.deltaY * (e.ctrlKey ? 0.01 : 0.0018));
        const v = this.vb;
        this.vb = this.clamp({ x: p.x - (p.x - v.x) / f, y: p.y - (p.y - v.y) / f, w: v.w / f, h: v.h / f });
        this.apply();
      }, { passive: false });
      svg.addEventListener('dblclick', (e) => { e.preventDefault(); const p = this.toSvg(e.clientX, e.clientY); this.go(this.zoomTarget(p, 2)); });
      svg.addEventListener('click', (e) => {
        if (this.dragged) { this.dragged = false; return; }
        const el = e.target.closest('.map-country, .map-state, .map-hotspot');
        if (!el) return;
        this.ripple(e.clientX, e.clientY);
        this.pick(el);
      });
      svg.addEventListener('keydown', (e) => {
        const el = e.target.closest && e.target.closest('.map-country, .map-state');
        if (el && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); e.stopPropagation(); this.pick(el); }
      });
      svg.addEventListener('focusin', (e) => { const el = e.target.closest('.map-country, .map-state'); if (el) this.hover(el, null); });
    }

    zoomTarget(p, f) { const v = this.vb; return { x: p.x - (p.x - v.x) / f, y: p.y - (p.y - v.y) / f, w: v.w / f, h: v.h / f }; }

    bindKeys() {
      this.box.addEventListener('keydown', (e) => {
        if (e.target !== this.box && !e.target.closest('svg')) return;
        const step = this.vb.w * 0.12;
        const k = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
        if (k && (e.target === this.box || e.altKey || e.shiftKey)) { e.preventDefault(); this.go({ ...this.vb, x: this.vb.x + k[0], y: this.vb.y + k[1] }); }
      });
    }

    /** Qual área o toque escolhe: no mapa inteiro os estados valem como "Brasil"; na camada Brasil (ou com zoom), cada estado. */
    resolve(el) {
      if (el.classList.contains('map-state') && this.layer !== 'brasil' && !(this.scale > 2.2) && !this.opts.statesAlways) return 'BRA';
      return el.dataset.iso;
    }
    group(iso, expand = true) {
      const els = $$(`.map-country[data-iso="${iso}"], .map-state[data-iso="${iso}"], .map-hotspot[data-iso="${iso}"]`, this.svg);
      if (iso === 'BRA' && expand) els.push(...$$('.map-state', this.svg));
      return els;
    }
    pick(el) {
      if (this.locked) { this.opts.onLocked && this.opts.onLocked(); return; }
      const iso = this.resolve(el);
      this.opts.onPick && this.opts.onPick(iso, this.R.byIso[iso]);
    }

    hoverAt(e) {
      const el = e.target.closest && e.target.closest('.map-country, .map-state, .map-hotspot');
      if (!el) { this.unhover(); this.hideTip(); return; }
      this.hover(el, e);
    }
    hover(el, e) {
      const iso = this.resolve(el);
      if (this.hovered !== iso) {
        this.unhover();
        this.hovered = iso;
        this.group(iso).forEach((x) => x.classList.add('hover'));
      }
      if (!this.tip) return;
      const r = this.R.byIso[iso];
      const text = this.names ? (r ? r.name + (r.type === 'STATE' && r.abbreviation ? ` (${r.abbreviation})` : '') : el.dataset.name) : '?';
      this.tip.textContent = text;
      this.tip.classList.remove('hidden');
      const box = this.box.getBoundingClientRect();
      let x, y;
      if (e) { x = e.clientX - box.left; y = e.clientY - box.top; } else { const b = el.getBoundingClientRect(); x = b.left + b.width / 2 - box.left; y = b.top - box.top; }
      this.tip.style.left = Math.min(box.width - 20, Math.max(20, x)) + 'px';
      this.tip.style.top = Math.max(16, y - 14) + 'px';
    }
    unhover() { if (this.hovered) { $$('.hover', this.svg).forEach((x) => x.classList.remove('hover')); this.hovered = null; } }
    hideTip() { this.tip && this.tip.classList.add('hidden'); }

    ripple(cx, cy) {
      if (calm()) return;
      const r = this.box.getBoundingClientRect();
      const d = document.createElement('span');
      d.className = 'map-ripple';
      d.style.left = cx - r.left + 'px'; d.style.top = cy - r.top + 'px';
      this.box.appendChild(d);
      setTimeout(() => d.remove(), 800);
    }
    mark(iso, cls) { if (iso) this.group(iso, cls !== 'explored').forEach((e) => e.classList.add(cls)); }
    clear(...cls) { $$('.map-country, .map-state, .map-hotspot', this.svg).forEach((e) => e.classList.remove(...(cls.length ? cls : ['selected', 'correct', 'wrong', 'answer']))); }
    focusOn(isos) { this.fit(isos, true, 70); }
    setColors(on) { this.svg.classList.toggle('dm-colors', !!on); }
  }

  /** Legenda do mapa: cores dos estados do jogo + cores das regiões (quando ligadas). */
  function renderLegend(el, { colors, explore }) {
    if (!el) return;
    const sw = (c, t, extra = '') => `<span class="lg"><i style="background:${c}" class="${extra}"></i>${esc(t)}</span>`;
    let html = '<div class="lg-group">' + (explore
      ? sw('#ffd76b', 'Já explorado') + sw('#9ad49c', 'Ainda não explorado') + sw('#2f6fec', 'Selecionado agora', 'ring')
      : sw('#2f6fec', 'Sua escolha', 'ring') + sw('#1fa55b', 'Acertou') + sw('#ffb547', 'Tente de novo') + sw('#e54848', 'Errou') + sw('#1fa55b', 'Resposta certa', 'blink')) + '</div>';
    if (colors) {
      html += '<div class="lg-group"><b>Partes da América</b>' + Object.values(PART_COLORS).map(([c, t]) => sw(c, t)).join('') + '</div>';
      html += '<div class="lg-group"><b>Regiões do Brasil</b>' + Object.values(BRR_COLORS).map(([c, t]) => sw(c, t)).join('') + '</div>';
    }
    el.innerHTML = html;
  }

  // ─── LED virtual (as mesmas cores do LED do ESP32) ──────────────────────
  function led(stage, color, text) {
    const l = $('[data-dm-led]', stage), dev = $('[data-dm-device]', stage), t = $('[data-dm-device-text]', stage);
    if (!l) return;
    l.className = 'dm-led' + (color ? ' on ' + color.toLowerCase() : '');
    if (t && text) t.textContent = text;
    stage.classList.remove('flash-green', 'flash-yellow', 'flash-red');
    if (color) { void stage.offsetWidth; stage.classList.add('flash-' + color.toLowerCase()); }
    clearTimeout(l._t);
    if (color) l._t = setTimeout(() => { l.className = 'dm-led'; }, 2600);
    dev && dev.classList.toggle('lit', !!color);
  }

  // ─── Botões comuns do palco: som, tela cheia, ajuda ──────────────────────
  function stageChrome(root, { onHelp } = {}) {
    const soundBtn = $('[data-dm-sound]');
    const paintSound = () => { if (soundBtn) { soundBtn.innerHTML = icon(sound.on ? 'volume' : 'volume-off'); soundBtn.setAttribute('aria-pressed', String(sound.on)); } };
    paintSound();
    soundBtn?.addEventListener('click', () => { sound.on = !sound.on; Store.set('sound', sound.on); if (!sound.on) sound.stop(); else { sound.unlock(); sound.sfx('select'); } paintSound(); const box = $('[data-set="sound"]', root); if (box) box.checked = sound.on; });
    $('[data-dm-full]')?.addEventListener('click', () => {
      const el = document.documentElement;
      if (!document.fullscreenElement) (el.requestFullscreen ? el.requestFullscreen() : Promise.reject()).catch(() => toast('Tela cheia não disponível neste navegador.', 'warn'));
      else document.exitFullscreen();
    });
    const tut = $('[data-dm-tutorial]', root);
    const openHelp = () => { if (!tut) return; tut.classList.remove('hidden'); $('[data-dm-close]', tut)?.focus(); };
    const closeHelp = () => { tut?.classList.add('hidden'); Store.set('tutorial-' + root.dataset.mode, true); onHelp && onHelp(false); };
    $$('[data-dm-help]').forEach((b) => b.addEventListener('click', () => { openHelp(); onHelp && onHelp(true); }));
    $('[data-dm-close]', tut || document)?.addEventListener('click', closeHelp);
    tut?.addEventListener('click', (e) => { if (e.target === tut) closeHelp(); });
    sound.onState = (playing) => $('[data-dm-device]', root)?.classList.toggle('playing', playing);
    return { openHelp, closeHelp, paintSound, tut };
  }

  // ═════════════════════════════════════════════════════════════════════════
  //  PARTIDA NO MAPA DIGITAL (Treino, Competição, Sala de Aula)
  // ═════════════════════════════════════════════════════════════════════════
  async function initDigitalGame(root) {
    const cfg = JSON.parse(root.dataset.digitalGame);
    const M = cfg.mode;
    const training = M.code === 'TRAINING';
    const R = await regions();
    const stage = $('[data-dm-stage]', root);
    const ui = {
      counter: $('[data-hud-counter]', root), steps: $('[data-hud-steps]', root), score: $('[data-hud-score]', root), streak: $('[data-hud-streak]', root),
      attempts: $('[data-hud-attempts]', root), timer: $('[data-hud-timer]', root), ring: $('[data-hud-ring]', root), time: $('[data-hud-time]', root), team: $('[data-hud-team]', root),
      prompt: $('[data-dm-prompt]', root), chips: $('[data-dm-chips]', root), audioBtn: $('[data-dm-audio]', root), audioMsg: $('[data-dm-audio-msg]', root), hint: $('[data-dm-hint]', root),
      answer: $('[data-dm-answer]', root), selection: $('[data-dm-selection]', root), confirm: $('[data-dm-confirm]', root), clear: $('[data-dm-clear]', root),
      feedback: $('[data-dm-feedback]', root), teams: $('[data-dm-teams]', root), skip: $('[data-dm-skip]', root), finish: $('[data-dm-finish]', root),
      select: $('[data-dm-select]', root), intro: $('[data-dm-intro]', root), count: $('[data-dm-count]', root),
    };

    // ajustes (alguns só existem no Treino, para não "entregar" a resposta)
    const S = {
      confirm: Store.get('confirm', true),
      names: training ? Store.get('names', true) : false,
      colors: training ? Store.get('colors', true) : false,
      autoplay: Store.get('autoplay', true),
    };
    let match = null, question = null, selected = null, busy = false, timerId = null, advanceId = null, results = [], streak = 0, lastTick = null;
    let teams = null; // { list: [{name, color, hits, points}], turn }

    const map = new DigitalMap(stage, R, {
      focusIsos: cfg.focusIsos || [],
      onPick: (iso, region) => choose(iso, region),
      onLocked: () => { if (!question) toast('Aguarde a próxima pergunta.', 'info', 1600); },
    });
    map.names = S.names;
    map.setColors(S.colors);
    renderLegend($('[data-dm-legend]', root), { colors: S.colors });
    map.home();

    const chrome = stageChrome(root, { onHelp: (open) => { if (open) pauseAdvance(); } });

    // Ajustes
    $$('[data-set]', root).forEach((box) => {
      const k = box.dataset.set;
      box.checked = k === 'sound' ? sound.on : !!S[k];
      if (!training && (k === 'names' || k === 'colors')) { box.disabled = true; box.closest('label').classList.add('disabled'); }
      box.addEventListener('change', () => {
        if (k === 'sound') { sound.on = box.checked; Store.set('sound', sound.on); chrome.paintSound(); return; }
        S[k] = box.checked; Store.set(k, box.checked);
        if (k === 'names') map.names = box.checked;
        if (k === 'colors') { map.setColors(box.checked); renderLegend($('[data-dm-legend]', root), { colors: box.checked }); }
        if (k === 'confirm') paintSelection();
      });
    });

    // Lista acessível
    if (ui.select) {
      const inFocus = (r) => !(cfg.focusIsos || []).length || cfg.focusIsos.includes(r.isoCode);
      const sorted = (list) => list.slice().sort((a, b) => a.name.localeCompare(b.name));
      ui.select.innerHTML = '<option value="">Escolher da lista…</option>'
        + `<optgroup label="Regiões">${sorted(R.list.filter((r) => r.type === 'REGION')).map((r) => `<option value="id:${r.id}">${esc(r.name)}</option>`).join('')}</optgroup>`
        + `<optgroup label="Países">${sorted(R.list.filter((r) => r.type === 'COUNTRY' && inFocus(r))).map((r) => `<option value="${r.isoCode}">${esc(r.name)}</option>`).join('')}</optgroup>`
        + `<optgroup label="Estados do Brasil">${sorted(R.list.filter((r) => r.type === 'STATE')).map((r) => `<option value="${r.isoCode}">${esc(r.name)} (${esc(r.abbreviation || '')})</option>`).join('')}</optgroup>`;
      ui.select.addEventListener('change', () => {
        const v = ui.select.value; if (!v) return;
        const region = v.startsWith('id:') ? R.byId[+v.slice(3)] : R.byIso[v];
        choose(region?.isoCode || null, region, true);
      });
    }

    // ── equipes (vários jogadores na mesma tela) ─────────────────────────
    const TEAM_COLORS = [['Azul', '#2f6fec'], ['Verde', '#1fa55b'], ['Laranja', '#ff8a1f'], ['Roxa', '#7b5cf0']];
    const teamKey = () => 'teams-' + (match ? match.id : 'new');
    const setup = $('[data-dm-team-setup]', root);
    const namesBox = $('[data-team-names]', root);
    const toggle = $('[data-team-toggle]', root);
    const drawNameInputs = (n) => {
      namesBox.innerHTML = TEAM_COLORS.slice(0, n).map(([c, hex], i) => `<label class="team-name" style="--tc:${hex}"><i></i><input class="input" maxlength="20" value="Equipe ${c}" aria-label="Nome da equipe ${i + 1}"></label>`).join('')
        + `<div class="row" style="gap:6px"><button type="button" class="btn btn-ghost btn-sm" data-team-less ${n <= 2 ? 'disabled' : ''}>− equipe</button><button type="button" class="btn btn-ghost btn-sm" data-team-more ${n >= 4 ? 'disabled' : ''}>+ equipe</button></div>`;
      $('[data-team-less]', namesBox)?.addEventListener('click', () => drawNameInputs(n - 1));
      $('[data-team-more]', namesBox)?.addEventListener('click', () => drawNameInputs(n + 1));
    };
    if (setup) {
      drawNameInputs(2);
      const syncSetup = () => setup.classList.toggle('collapsed', !toggle.checked);
      toggle.addEventListener('change', syncSetup); syncSetup();
    }
    function paintTeams(flash) {
      if (!teams) { ui.teams.classList.add('hidden'); ui.team.classList.add('hidden'); return; }
      const t = teams.list[teams.turn];
      ui.team.classList.remove('hidden');
      ui.team.innerHTML = `<i style="background:${t.color}"></i><div><small>É a vez da</small><b>${esc(t.name)}</b></div>`;
      ui.team.style.setProperty('--tc', t.color);
      ui.teams.classList.remove('hidden');
      const max = Math.max(...teams.list.map((x) => x.points + x.hits));
      ui.teams.innerHTML = `<div class="card-title" style="margin-bottom:8px"><h3 style="font-size:1rem">${icon('users')} Placar das equipes</h3></div>`
        + teams.list.map((x, i) => `<div class="team-row ${i === teams.turn ? 'now' : ''} ${flash === i ? 'bump' : ''}" style="--tc:${x.color}"><i></i><b class="grow">${esc(x.name)}</b><span class="tiny muted">${x.hits} acerto(s)</span><span class="chip yellow">${x.points} pts</span>${max && x.points + x.hits === max ? icon('crown', 'crown') : ''}</div>`).join('');
      Store.set(teamKey(), teams);
    }

    // ── HUD ────────────────────────────────────────────────────────────
    const total = () => (match && (match.mode?.questionsPerMatch ?? match.questionsPerMatch)) || M.perMatch || 0;
    function paintHud() {
      const n = Math.min(match.answeredQuestions + (question ? 1 : 0), total() || 999);
      ui.counter.textContent = total() ? `${Math.max(1, n)} de ${total()}` : `${Math.max(1, n)}`;
      if (total()) ui.steps.innerHTML = Array.from({ length: total() }, (_, i) => `<i class="${results[i] || (i === results.length && question ? 'now' : '')}"></i>`).join('');
      ui.score.textContent = match.totalScore ?? 0;
      ui.streak.textContent = streak;
      ui.streak.closest('.hud-block').classList.toggle('hot', streak >= 3);
      const left = question ? question.attemptsLeft : null;
      ui.attempts.innerHTML = left === null || left === undefined
        ? `<span class="inf">${icon('heart', 'fill')} livres</span>`
        : Array.from({ length: M.attempts || 1 }, (_, i) => icon('heart', i < left ? 'fill on' : 'off')).join('');
    }
    function paintTimer() {
      clearInterval(timerId);
      if (!question || !question.expiresAt) { ui.timer.classList.add('untimed'); ui.time.textContent = '∞'; ui.ring.style.strokeDashoffset = 0; return; }
      ui.timer.classList.remove('untimed');
      const end = new Date(question.expiresAt).getTime();
      const span = (question.timeLimitSeconds || M.seconds || 30) * 1000;
      const C = 2 * Math.PI * 19;
      ui.ring.style.strokeDasharray = C;
      const tick = () => {
        const ms = Math.max(0, end - Date.now());
        const s = Math.ceil(ms / 1000);
        ui.time.textContent = s;
        ui.ring.style.strokeDashoffset = C * (1 - ms / span);
        ui.timer.classList.toggle('low', s <= 5);
        if (s <= 5 && s > 0 && s !== lastTick) { lastTick = s; sound.sfx('tick'); }
        if (ms <= 0) { clearInterval(timerId); skip(true); }
      };
      tick();
      timerId = setInterval(tick, 200);
    }

    // ── Pergunta ──────────────────────────────────────────────────────
    function typePrompt(text) {
      ui.prompt.textContent = '';
      if (calm()) { ui.prompt.textContent = text; return; }
      let i = 0; clearInterval(ui.prompt._t);
      ui.prompt._t = setInterval(() => { i += 2; ui.prompt.textContent = text.slice(0, i); if (i >= text.length) clearInterval(ui.prompt._t); }, 18);
    }
    function showAudioMissing(loud) {
      ui.audioMsg.classList.remove('hidden', 'shake');
      void ui.audioMsg.offsetWidth;
      ui.audioMsg.classList.add('shake');
      if (loud) toast(AUDIO_MISSING, 'warn', 4200);
    }
    async function playQuestionAudio(loud) {
      if (!question) return;
      sound.unlock();
      const ok = await sound.file(question.audioUrl);
      if (!ok) showAudioMissing(loud);
      else ui.audioMsg.classList.add('hidden');
      return ok;
    }

    function showQuestion(q) {
      question = q; selected = null; lastTick = null;
      map.clear(); map.locked = false;
      if (results.length || map.scale > 1.4) map.home();
      ui.feedback.classList.add('hidden');
      ui.answer.classList.remove('hidden');
      ui.skip.disabled = false;
      ui.audioMsg.classList.add('hidden');
      const diff = { EASY: ['Fácil', 'green'], MEDIUM: ['Médio', 'yellow'], HARD: ['Difícil', 'red'] }[q.difficulty] || ['', 'gray'];
      ui.chips.innerHTML = (q.category ? `<span class="chip purple">${esc(q.category)}</span> ` : '') + `<span class="chip ${diff[1]}">${diff[0]}</span>`;
      typePrompt(q.prompt);
      root.classList.remove('answered');
      paintSelection(); paintHud(); paintTimer();
      if (teams) paintTeams();
      led(stage, null, teams ? `Vez da ${teams.list[teams.turn].name}` : 'Pronto para o seu toque');
      ui.prompt.closest('.dm-caption').classList.remove('pop'); void ui.prompt.offsetWidth; ui.prompt.closest('.dm-caption').classList.add('pop');
      // narração da pergunta (como o DFPlayer): arquivo quando existir, senão aviso + voz do navegador (se ligada no perfil)
      if (S.autoplay && sound.on) playQuestionAudio(false).then((ok) => { if (!ok) speak(q.prompt); });
      else speak(q.prompt);
    }

    function regionLabel(r) {
      if (!r) return '';
      const parent = r.parentId ? R.byId[r.parentId] : null;
      return r.type === 'STATE' && parent ? `${parent.name} · Brasil` : (parent ? parent.name : '');
    }
    function paintSelection() {
      const r = selected;
      ui.confirm.disabled = !r || busy;
      ui.clear.disabled = !r;
      ui.confirm.classList.toggle('hidden', !S.confirm);
      if (!r) {
        ui.selection.innerHTML = `${icon('pointer')}<div><b>Escolha no mapa</b><small>${S.confirm ? 'Toque na região e depois em <b>Responder</b>.' : 'Toque na região: o toque já é a resposta, como no mapa físico.'} Arraste para mover, rodinha ou dedos para o zoom.</small></div>`;
        return;
      }
      // na Competição/Sala de Aula o nome não aparece antes de responder (igual ao mapa tátil)
      const name = training ? esc(r.name) : 'Área escolhida';
      ui.selection.innerHTML = `${icon('crosshair')}<div><small class="muted bold">Sua escolha</small><b class="big">${name}</b>${training ? `<small>${esc(regionLabel(r))}</small>` : '<small>Confira no mapa e aperte Responder.</small>'}</div>`;
    }

    function choose(iso, region, fromList) {
      if (!question || busy) return;
      if (!region) return;
      selected = region;
      map.clear('selected');
      if (region.isoCode) map.mark(region.isoCode, 'selected');
      sound.sfx('select');
      paintSelection();
      if (!S.confirm && !fromList) confirmAnswer();
      else ui.confirm.focus({ preventScroll: true });
    }

    async function nextQuestion() {
      clearTimeout(advanceId); stopAdvanceBar();
      if (busy) return;
      busy = true;
      try {
        const res = await post(`/matches/${match.id}/next-question`);
        match = Object.assign(match, res.match);
        if (res.finished) return finishFlow();
        showQuestion(res.question);
      } catch (e) {
        if (e.code === 'QUESTION_STILL_ACTIVE') { match = await get(`/matches/${match.id}`); if (match.activeQuestion) showQuestion(match.activeQuestion); }
        else if (e.code === 'MATCH_NOT_IN_PROGRESS') finishFlow();
        else toast(e.message, 'error');
      } finally { busy = false; paintSelection(); }
    }

    async function confirmAnswer() {
      if (!question || !selected || busy) return;
      busy = true; ui.confirm.disabled = true;
      root.classList.add('sending');
      try { showOutcome(await post(`/matches/${match.id}/answers`, { regionId: selected.id, source: 'DIGITAL' })); }
      catch (e) { await handleError(e); }
      finally { busy = false; root.classList.remove('sending'); }
    }

    async function skip(isTimeout) {
      if (!question || busy) return;
      busy = true;
      try { showOutcome(await post(`/matches/${match.id}/skip`), isTimeout); }
      catch (e) { await handleError(e); }
      finally { busy = false; }
    }

    async function handleError(e) {
      if (e.code === 'NO_ACTIVE_QUESTION' || e.code === 'ANSWER_ALREADY_PROCESSED') {
        match = await get(`/matches/${match.id}`);
        if (match.status !== 'IN_PROGRESS') return finishFlow();
        if (match.activeQuestion) showQuestion(match.activeQuestion); else nextQuestion();
        return;
      }
      if (e.code === 'MATCH_NOT_IN_PROGRESS') return finishFlow();
      toast(e.message, 'error');
      paintSelection();
    }

    function showOutcome(o, isTimeout) {
      clearInterval(timerId);
      match = Object.assign(match, o.match);
      const color = (o.feedback && o.feedback.led) || (o.correct ? 'GREEN' : o.questionClosed ? 'RED' : 'YELLOW');
      const kind = o.correct ? 'ok' : o.questionClosed ? 'bad' : 'warn';
      led(stage, color, o.correct ? 'Acertou!' : o.questionClosed ? (o.result === 'TIMEOUT' ? 'Tempo esgotado' : 'Não foi dessa vez') : 'Tente de novo');
      sound.feedback(o.feedback, o.correct ? 'correct' : o.result === 'TIMEOUT' ? 'timeout' : o.questionClosed ? 'wrong' : 'try');

      const touchedIso = o.touchedRegion ? (R.byId[o.touchedRegion.id]?.isoCode) : null;
      const correctIso = o.correctRegion ? (o.correctRegion.isoCode || R.byId[o.correctRegion.id]?.isoCode) : null;
      map.clear('selected');
      if (touchedIso) map.mark(touchedIso, o.correct ? 'correct' : 'wrong');

      if (!o.questionClosed) {
        // tentativa extra: a pergunta continua aberta (RN07)
        question.attemptsLeft = o.attemptsLeft;
        selected = null;
        paintHud(); paintSelection(); paintTimer();
        ui.answer.classList.remove('shake'); void ui.answer.offsetWidth; ui.answer.classList.add('shake');
        ui.selection.innerHTML = `${icon('refresh')}<div><b>${esc(o.feedback.message)}</b><small>${o.attemptsLeft === null ? 'Tentativas livres.' : `Resta ${o.attemptsLeft} tentativa.`} ${training && touchedIso ? `Você tocou em <b>${esc(R.byIso[touchedIso]?.name || '')}</b>.` : ''}</small></div>`;
        setTimeout(() => { if (touchedIso && question) map.clear('wrong'); }, 1400);
        speak(o.feedback.message);
        return;
      }

      // pergunta fechada
      results.push(o.correct ? 'ok' : 'bad');
      streak = o.correct ? streak + 1 : 0;
      if (correctIso) map.mark(correctIso, 'answer');
      if (correctIso && (!o.correct || training)) map.focusOn([correctIso, touchedIso].filter(Boolean));
      question = null; selected = null; map.locked = true;
      root.classList.add('answered');
      ui.answer.classList.add('hidden');
      ui.skip.disabled = true;

      let teamFlash = null;
      if (teams) {
        const t = teams.list[teams.turn];
        if (o.correct) { t.hits++; t.points += (o.points && o.points.total) || 0; teamFlash = teams.turn; }
        teams.turn = (teams.turn + 1) % teams.list.length;
      }

      const p = o.points || {};
      const pts = p.total ? `<div class="pts-break"><span class="points-pop">+${p.total}</span><span class="tiny muted">${p.base || 0} base${p.speedBonus ? ` · +${p.speedBonus} velocidade ⚡` : ''}${p.streakBonus ? ` · +${p.streakBonus} sequência 🔥` : ''}</span></div>` : '';
      const touched = o.touchedRegion ? `<div class="small">Você tocou em: <b>${esc(o.touchedRegion.name)}</b></div>` : (isTimeout ? '<div class="small">Ninguém tocou no mapa a tempo.</div>' : '');
      const right = !o.correct && o.correctRegion ? `<div class="small">Resposta certa: <b>${esc(o.correctRegion.name)}</b> <span class="blink-dot"></span> piscando no mapa</div>` : '';
      const fact = o.curiosity ? `<div class="fact curiosity-box">${icon('bulb')}<div><b>Você sabia?</b> ${esc(o.curiosity)}<br><button type="button" class="btn btn-ghost btn-sm" data-fact-audio>${icon('headphones')} Ouvir curiosidade</button></div></div>` : '';
      const done = o.match.status !== 'IN_PROGRESS';
      const autoMs = training ? 0 : 5200;
      ui.feedback.className = 'dm-feedback card ' + kind;
      ui.feedback.innerHTML = `<div class="fb-head"><span class="fb-ico">${icon(o.correct ? 'check-circle' : o.result === 'TIMEOUT' ? 'clock' : 'x')}</span><div><b class="big">${esc(o.feedback.message)}</b>${touched}${right}</div></div>${pts}${fact}
        <div class="fb-next"><button class="btn btn-primary btn-block" type="button" data-fb-next>${done ? 'Ver resultado' : 'Próxima pergunta'} ${icon('arrow-right')} <kbd>N</kbd></button>${autoMs ? '<div class="auto-bar"><i></i></div>' : ''}</div>`;
      $('[data-fb-next]', ui.feedback).addEventListener('click', () => (done ? finishFlow() : nextQuestion()));
      $('[data-fact-audio]', ui.feedback)?.addEventListener('click', async () => {
        pauseAdvance();
        const ok = await sound.file(o.curiosityAudioUrl);
        if (!ok) toast('Áudio ainda em processamento, leia a legenda da curiosidade.', 'warn', 4000);
      });
      if (o.correct) confetti(p.total >= 25 ? 55 : 30);
      celebrate(o.newAchievements);
      paintHud();
      if (teams) paintTeams(teamFlash);
      speak(o.feedback.message + (o.curiosity && training ? ' Você sabia? ' + o.curiosity : ''));
      if (autoMs) startAdvance(autoMs, () => (done ? finishFlow() : nextQuestion()));
      $('[data-fb-next]', ui.feedback).focus({ preventScroll: true });
    }

    function startAdvance(ms, fn) {
      const bar = $('.auto-bar i', ui.feedback);
      if (bar) { bar.style.transition = 'none'; bar.style.width = '0%'; void bar.offsetWidth; bar.style.transition = `width ${ms}ms linear`; bar.style.width = '100%'; }
      advanceId = setTimeout(fn, ms);
    }
    function stopAdvanceBar() { const bar = $('.auto-bar', ui.feedback); if (bar) bar.remove(); }
    function pauseAdvance() { if (advanceId) { clearTimeout(advanceId); advanceId = null; stopAdvanceBar(); } }

    function finishFlow() {
      clearInterval(timerId); clearTimeout(advanceId);
      const go = () => { window.location.href = cfg.resultUrl.replace('__ID__', match.id); };
      if (!teams) return go();
      // pódio das equipes antes do resultado
      const ranked = teams.list.slice().sort((a, b) => b.points - a.points || b.hits - a.hits);
      const tie = ranked.length > 1 && ranked[0].points === ranked[1].points && ranked[0].hits === ranked[1].hits;
      const ov = document.createElement('div');
      ov.className = 'dm-overlay';
      ov.innerHTML = `<div class="dm-intro card podium"><span class="handwrite">Fim de jogo!</span><h1>${tie ? 'Empate!' : esc(ranked[0].name) + ' venceu!'}</h1>
        <div class="podium-list">${ranked.map((t, i) => `<div class="team-row" style="--tc:${t.color}"><span class="pos">${i + 1}º</span><i></i><b class="grow">${esc(t.name)}</b><span class="tiny muted">${t.hits} acerto(s)</span><span class="chip yellow">${t.points} pts</span></div>`).join('')}</div>
        <button class="btn btn-primary btn-lg" type="button">Ver resultado da partida ${icon('arrow-right')}</button></div>`;
      root.appendChild(ov);
      confetti(90); sound.sfx('correct');
      $('button', ov).addEventListener('click', go);
    }

    // ── Atalhos de teclado ─────────────────────────────────────────────
    document.addEventListener('keydown', (e) => {
      if (e.target.matches('input, select, textarea') || e.metaKey || e.ctrlKey) return;
      const k = e.key.toLowerCase();
      if (k === 'enter' && selected && !ui.confirm.disabled && document.activeElement?.closest('.dm-panel, body') && !e.target.closest('.map-country, .map-state, button')) { e.preventDefault(); confirmAnswer(); }
      else if (k === 'escape') { if (!chrome.tut?.classList.contains('hidden')) chrome.closeHelp(); else if (selected) { selected = null; map.clear('selected'); paintSelection(); } }
      else if (k === 'a') playQuestionAudio(true);
      else if (k === 'n' && !question && match && !ui.feedback.classList.contains('hidden')) $('[data-fb-next]', ui.feedback)?.click();
      else if (k === '+' || k === '=') map.zoomBy(1.5);
      else if (k === '-' || k === '_') map.zoomBy(1 / 1.5);
      else if (k === '0') map.home();
      else if (k === 'h' || k === '?') chrome.openHelp();
      else if (k.startsWith('arrow') && document.activeElement === document.body) { e.preventDefault(); const s = map.vb.w * 0.12; const d = { arrowleft: [-s, 0], arrowright: [s, 0], arrowup: [0, -s], arrowdown: [0, s] }[k]; map.go({ ...map.vb, x: map.vb.x + d[0], y: map.vb.y + d[1] }); }
    });

    ui.confirm.addEventListener('click', confirmAnswer);
    ui.clear.addEventListener('click', () => { selected = null; map.clear('selected'); paintSelection(); });
    ui.audioBtn.addEventListener('click', () => playQuestionAudio(true));
    ui.skip.addEventListener('click', () => skip(false));
    ui.finish.addEventListener('click', async () => {
      if (!match) return;
      if (!window.confirm(M.scored ? 'Encerrar a partida agora? As perguntas restantes não serão contadas.' : 'Concluir o treino?')) return;
      try { match = Object.assign(match, await post(`/matches/${match.id}/finish`, { status: M.scored ? 'ABANDONED' : 'COMPLETED' })); } catch { /* já encerrada */ }
      finishFlow();
    });

    // ── Abertura: criar ou retomar a partida ───────────────────────────
    async function openMatch() {
      if (cfg.matchId) match = await get(`/matches/${cfg.matchId}`);
      else {
        match = await post('/matches', cfg.start);
        const q = new URLSearchParams({ partida: match.id, mapa: 'digital' });
        history.replaceState(null, '', cfg.playUrl + '?' + q.toString());
      }
      if (match.status !== 'IN_PROGRESS') return finishFlow();
      const answers = await get(`/matches/${match.id}/answers`).catch(() => []);
      const order = []; const last = new Map();
      answers.forEach((a) => { if (!last.has(a.questionId)) order.push(a.questionId); last.set(a.questionId, a); });
      results = order.slice(0, match.answeredQuestions).map((id) => (last.get(id).result === 'CORRECT' ? 'ok' : 'bad'));
      for (let i = results.length - 1; i >= 0 && results[i] === 'ok'; i--) streak++;
      const saved = Store.get('teams-' + match.id, null);
      if (saved && saved.list) teams = saved;
      if (match.activeQuestion) showQuestion(match.activeQuestion); else await nextQuestion();
    }

    const startBtn = $('[data-dm-start]', root);
    const begin = async () => {
      sound.unlock();
      startBtn.disabled = true;
      if (toggle && toggle.checked && !cfg.matchId) {
        const names = $$('.team-name input', namesBox).map((i, n) => ({ name: i.value.trim() || `Equipe ${n + 1}`, color: TEAM_COLORS[n][1], hits: 0, points: 0 }));
        teams = { list: names, turn: 0 };
      }
      try {
        // cria a partida antes da contagem, para mostrar erros (ex.: fase bloqueada) na hora
        if (!cfg.matchId) { match = await post('/matches', cfg.start); cfg.matchId = match.id; history.replaceState(null, '', cfg.playUrl + '?' + new URLSearchParams({ partida: match.id, mapa: 'digital' })); if (teams) Store.set('teams-' + match.id, teams); }
      } catch (e) {
        startBtn.disabled = false;
        $('.dm-intro', ui.intro).insertAdjacentHTML('beforeend', `<div class="alert error" style="margin-top:12px">${icon('lock')} ${esc(e.message)}</div>`);
        speak(e.message);
        return;
      }
      ui.intro.classList.add('leaving');
      await sleep(calm() ? 0 : 280);
      ui.intro.classList.add('hidden');
      if (M.timed && !calm()) {
        ui.count.classList.remove('hidden');
        const n = $('[data-dm-count-n]', ui.count);
        for (const t of ['3', '2', '1', 'Já!']) { n.textContent = t; n.classList.remove('go'); void n.offsetWidth; n.classList.add('go'); sound.sfx(t === 'Já!' ? 'go' : 'count'); await sleep(700); }
        ui.count.classList.add('hidden');
      } else sound.sfx('start');
      try { await openMatch(); } catch (e) { toast(e.message, 'error'); }
    };
    startBtn.addEventListener('click', begin);
    if (!Store.get('tutorial-' + root.dataset.mode, false)) setTimeout(() => chrome.openHelp(), 500);
  }

  // ═════════════════════════════════════════════════════════════════════════
  //  CURIOSIDADES NO MAPA DIGITAL
  // ═════════════════════════════════════════════════════════════════════════
  async function initDigitalExplore(root) {
    const cfg = JSON.parse(root.dataset.digitalExplore);
    const R = await regions();
    const stage = $('[data-dm-stage]', root);
    const info = $('[data-ex-info]', root);
    const explored = new Set(cfg.explored || []);
    const places = R.list.filter((r) => r.type === 'COUNTRY' || r.type === 'STATE');
    const map = new DigitalMap(stage, R, { onPick: (iso, region) => show(region), statesAlways: false });
    map.names = true;
    map.setColors(false);
    renderLegend($('[data-dm-legend]', root), { explore: true });
    explored.forEach((iso) => map.mark(iso, 'explored'));
    map.setLayer('americas', false);
    const chrome = stageChrome(root);

    // progresso por parte da América
    const partsBox = $('[data-ex-parts]', root);
    function paintParts() {
      $('[data-ex-count]', root).textContent = [...explored].filter((i) => R.byIso[i] && R.byIso[i].type !== 'REGION').length;
      const groups = [['N', 'Norte'], ['C', 'Central'], ['S', 'Sul']].map(([k, label]) => {
        const isos = $$(`.map-country[data-part="${k}"]`, map.svg).map((e) => e.dataset.iso);
        const uniq = [...new Set(isos)];
        return [label, uniq.filter((i) => explored.has(i)).length, uniq.length];
      });
      groups.push(['Estados BR', map.stateIsos.filter((i) => explored.has(i)).length, map.stateIsos.length]);
      partsBox.innerHTML = groups.map(([l, a, b]) => `<div class="part-meter" title="${esc(l)}: ${a} de ${b}"><small>${esc(l)}</small><div class="bar"><i style="width:${b ? Math.round((a / b) * 100) : 0}%"></i></div><b>${a}/${b}</b></div>`).join('');
    }
    paintParts();

    // busca
    const list = $('[data-ex-list]', root);
    list.innerHTML = places.slice().sort((a, b) => a.name.localeCompare(b.name)).map((r) => `<option value="${esc(r.name)}">${r.type === 'STATE' ? 'Estado do Brasil' : 'País'}</option>`).join('');
    const search = $('[data-ex-search]', root);
    const find = () => {
      const t = search.value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
      if (!t) return;
      const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
      const r = places.find((p) => norm(p.name) === t) || places.find((p) => norm(p.name).startsWith(t)) || places.find((p) => (p.abbreviation || '').toLowerCase() === t);
      if (r) { show(r, true); search.value = ''; } else toast('Não encontrei esse lugar no mapa.', 'warn', 2200);
    };
    search.addEventListener('change', find);
    search.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); find(); } });
    $('[data-ex-random]', root).addEventListener('click', () => { const pool = places.filter((r) => !explored.has(r.isoCode)); const l = pool.length ? pool : places; show(l[Math.floor(Math.random() * l.length)], true); });
    $('[data-ex-next]', root).addEventListener('click', () => {
      const pool = places.filter((r) => !explored.has(r.isoCode)).sort((a, b) => a.name.localeCompare(b.name));
      if (!pool.length) { toast('Você explorou o mapa inteiro! 🎉', 'success'); confetti(80); return; }
      show(pool[0], true);
    });

    let current = null;
    async function show(region, zoom) {
      if (!region) return;
      if (region.type === 'REGION') return;
      current = region;
      map.clear('selected', 'correct');
      map.mark(region.isoCode, 'selected');
      if (zoom) { if (region.type === 'STATE') map.setLayer('brasil'); map.focusOn([region.isoCode]); }
      sound.sfx('discover');
      led(stage, 'GREEN', region.name);
      info.innerHTML = `<div class="dm-loading">${icon('compass', 'spin')} Abrindo a ficha…</div>`;
      let data, news = [];
      try { const res = await post(`/regions/${region.id}/explore`); data = res.region; news = res.newAchievements || []; }
      catch { data = await get(`/regions/${region.id}/info`); }
      if (current !== region) return;
      render(data, region);
      const first = !explored.has(region.isoCode);
      if (first) { explored.add(region.isoCode); map.mark(region.isoCode, 'explored'); paintParts(); if (!calm()) confetti(18); }
      celebrate(news);
    }

    function render(d, region) {
      const kind = { COUNTRY: 'País', STATE: 'Estado do Brasil' }[d.type] || '';
      const facts = (d.curiosities || []).map((f) => `<p class="fact curiosity-box">${icon('bulb')}<span>${esc(f)}</span></p>`).join('');
      info.innerHTML = `<div class="row between wrap"><span class="chip purple">${esc(kind)}</span>${explored.has(region.isoCode) ? '<span class="chip yellow">' + icon('star') + ' explorado</span>' : '<span class="chip green">' + icon('sparkles') + ' nova descoberta!</span>'}</div>
        <h2 class="dm-place">${esc(d.name)}${d.abbreviation && d.type === 'STATE' ? ` <span class="chip">${esc(d.abbreviation)}</span>` : ''}</h2>
        <div class="breadcrumb">${(d.path || []).slice().reverse().map((p) => `<span>${esc(p)}</span>`).join('')}</div>
        <div class="grid g-2" style="gap:8px;margin:12px 0">
          ${d.capital ? `<div class="stat blue"><div class="ico">${icon('star')}</div><div><div class="lbl">Capital</div><b>${esc(d.capital)}</b></div></div>` : ''}
          ${d.language ? `<div class="stat green"><div class="ico">${icon('volume')}</div><div><div class="lbl">Idioma</div><b>${esc(d.language)}</b></div></div>` : ''}
        </div>
        <div class="dm-cap-label">${icon('captions')} Legenda da curiosidade</div>
        ${facts || (d.shortDescription ? `<p>${esc(d.shortDescription)}</p>` : '')}
        <div class="row wrap" style="gap:6px;margin-top:10px">
          <button class="btn btn-outline btn-sm" type="button" data-ex-audio>${icon('headphones')} Ouvir curiosidade</button>
          <button class="btn btn-ghost btn-sm" type="button" data-ex-zoom>${icon('crosshair')} Ver no mapa</button>
        </div>
        <div class="dm-audio-msg hidden" data-ex-audio-msg role="status">${icon('volume-off')} <span>Áudio ainda em processamento, leia a legenda para conhecer a curiosidade.</span></div>
        ${cfg.texts && cfg.texts['Mensagem após uma curiosidade'] ? `<p class="handwrite" style="margin-top:12px">${esc(cfg.texts['Mensagem após uma curiosidade'])}</p>` : ''}`;
      info.classList.remove('pop'); void info.offsetWidth; info.classList.add('pop');
      const msg = $('[data-ex-audio-msg]', info);
      const play = async (loud) => {
        sound.unlock();
        const ok = await sound.file(d.audioUrl);
        if (!ok) { msg.classList.remove('hidden', 'shake'); void msg.offsetWidth; msg.classList.add('shake'); if (loud) toast('Áudio ainda em processamento, leia a legenda.', 'warn', 3500); }
        return ok;
      };
      $('[data-ex-audio]', info).addEventListener('click', () => play(true));
      $('[data-ex-zoom]', info).addEventListener('click', () => { if (d.type === 'STATE') map.setLayer('brasil'); map.focusOn([region.isoCode]); });
      const sentence = `${d.name}.` + (d.capital ? ` A capital é ${d.capital}.` : '') + ' ' + (d.curiosities || []).join(' ');
      if (Store.get('autoplay', true) && sound.on) play(false).then((ok) => { if (!ok) speak(sentence); }); else speak(sentence);
    }

    document.addEventListener('keydown', (e) => {
      if (e.target.matches('input, select, textarea')) return;
      const k = e.key.toLowerCase();
      if (k === '+' || k === '=') map.zoomBy(1.5); else if (k === '-') map.zoomBy(1 / 1.5); else if (k === '0') map.setLayer('americas');
      else if (k === 'h' || k === '?') chrome.openHelp(); else if (k === 'escape') chrome.closeHelp();
    });
    if (!Store.get('tutorial-EXPLORATION', false)) setTimeout(() => chrome.openHelp(), 500);
  }

  document.addEventListener('DOMContentLoaded', () => {
    $$('[data-digital-game]').forEach((el) => initDigitalGame(el).catch((e) => { console.error(e); toast(e.message || 'Erro ao carregar o mapa digital.', 'error'); }));
    $$('[data-digital-explore]').forEach((el) => initDigitalExplore(el).catch((e) => { console.error(e); toast(e.message || 'Erro ao carregar o mapa digital.', 'error'); }));
  });

  window.AmeriMapa.Digital = { DigitalMap, Sound, sound, Store };
})();
