/*! Twurn product viewer · https://twurn.com
 *
 * Shows a Twurn 360° product spin on any page:
 *
 *   <twurn-spin spin="20261029-abcdefghijkl" alt="Denim jacket"></twurn-spin>
 *   <script src="https://twurn.com/embed/twurn-spin.js" async></script>
 *
 * Attributes:
 *   spin       the spin id (required)
 *   alt        what it shows, for screen readers (e.g. the product title)
 *   autoplay   "off" stops the one quick turn it makes once loaded, which shows shoppers it
 *              can be turned (on by default; never runs for people who ask their device to
 *              reduce motion)
 *   branding   when present, a small "360° by Twurn" link sits in the corner
 *   ratio      width/height to reserve before the spin loads (default 0.75)
 *   api        where to load the spin from (default: where this script came from)
 *
 * Built to keep product pages fast: nothing loads until the viewer is near the screen, then the
 * frames load in rounds (every 8th, every 4th, ...) so it can be turned within a second or two
 * while the rest fill in. Sharper (HD) frames are used only where the screen would show the
 * difference, and in the full-screen view.
 */
(() => {
  if (!window.customElements || customElements.get('twurn-spin')) return;

  const ORIGIN = (() => { try { return new URL(document.currentScript.src).origin; } catch { return 'https://twurn.com'; } })();
  const frameName = (i) => `f${String(i + 1).padStart(3, '0')}.webp`;
  const reduceMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  const INTRO_MS = 1800; // the one quick turn once loaded, as on twurn.com
  const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
  const PARALLEL = 6;          // frames downloading at once

  const ICON_360 = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12c0 2.2-4 4-9 4s-9-1.8-9-4 4-4 9-4c1.6 0 3.1.2 4.4.5"/><path d="M14 6.5l2.5 2-2.5 2"/></svg>';
  const ICON_EXPAND = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>';
  const ICON_CLOSE = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>';

  const CSS = `
:host{display:block;position:relative;max-width:100%;-webkit-tap-highlight-color:transparent}
:host([hidden]){display:none}
.box{position:relative;width:100%;aspect-ratio:var(--ratio,.75);overflow:hidden;border-radius:inherit;background:transparent}
.box.open{position:fixed;inset:0;width:100vw;height:100vh;height:100dvh;aspect-ratio:auto;z-index:2147483000;background:#fff;border-radius:0}
canvas{position:absolute;inset:0;width:100%;height:100%;display:block;cursor:grab;touch-action:pan-y;outline:none}
.box.open canvas{touch-action:none}
canvas.dragging{cursor:grabbing}
.poster{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;pointer-events:none}
.hint{position:absolute;left:50%;bottom:12px;transform:translateX(-50%);display:flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:rgba(20,20,24,.72);color:#fff;font:600 12px/1.2 system-ui,-apple-system,"Segoe UI",sans-serif;pointer-events:none;white-space:nowrap;transition:opacity .4s;opacity:0}
.hint.show{opacity:1}
.globe{position:absolute;top:10px;right:10px;display:grid;place-items:center;width:30px;height:30px;border-radius:8px;background:rgba(20,20,24,.5);pointer-events:none}
.globe svg{width:22px;height:22px;fill:none;stroke:rgba(255,255,255,.88);stroke-width:1.1}
button{position:absolute;bottom:10px;right:10px;width:36px;height:36px;display:grid;place-items:center;border:0;border-radius:50%;background:rgba(20,20,24,.6);color:#fff;cursor:pointer;padding:0}
button:focus-visible,canvas:focus-visible{outline:2px solid #4c8dff;outline-offset:2px}
.brand{position:absolute;left:10px;top:10px;font:600 11px/1 system-ui,-apple-system,"Segoe UI",sans-serif;color:rgba(20,20,24,.55);text-decoration:none;background:rgba(255,255,255,.7);padding:4px 7px;border-radius:6px}
.bar{position:absolute;left:0;bottom:0;height:2px;background:rgba(20,20,24,.35);transition:width .3s,opacity .6s;pointer-events:none}
`;

  class TwurnSpin extends HTMLElement {
    connectedCallback() {
      if (this._started) { this._watch(); return; }
      this._started = true;
      const ratio = Number(this.getAttribute('ratio')) || 0.75;
      const root = this.attachShadow({ mode: 'open' });
      root.innerHTML = `<style>${CSS}</style><div class="box" style="--ratio:${ratio}">
<img class="poster" alt="" hidden><canvas tabindex="0" role="img"></canvas>
<span class="globe" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17"/><ellipse class="meridian" cx="12" cy="12" rx="0" ry="8.5"/><ellipse class="meridian" cx="12" cy="12" rx="0" ry="8.5"/><ellipse class="meridian" cx="12" cy="12" rx="0" ry="8.5"/></svg></span>
<div class="hint">${ICON_360}<span>Drag to rotate</span></div>
<button type="button" class="expand" aria-label="Full screen" hidden>${ICON_EXPAND}</button>
${this.hasAttribute('branding') ? '<a class="brand" href="https://twurn.com" target="_blank" rel="noopener">360° by Twurn</a>' : ''}
<div class="bar" style="width:0"></div></div>`;
      this._box = root.querySelector('.box');
      this._canvas = root.querySelector('canvas');
      this._poster = root.querySelector('.poster');
      this._hint = root.querySelector('.hint');
      this._btn = root.querySelector('.expand');
      this._bar = root.querySelector('.bar');
      this._ctx = this._canvas.getContext('2d');
      this._meridians = [...root.querySelectorAll('.meridian')];
      this._turnGlobe(0);
      this._canvas.setAttribute('aria-label', `${this.getAttribute('alt') || 'Product'}: 360° view. Drag, or use the arrow keys, to rotate.`);
      this._pos = 0; this._target = 0; this._vel = 0; this._dirty = true; this._touched = false;
      this._open = false; this._visible = false;
      this._watch();
    }

    disconnectedCallback() {
      this._io?.disconnect(); this._near?.disconnect(); this._ro?.disconnect();
      cancelAnimationFrame(this._raf); this._raf = 0;
      if (this._open) this._setOpen(false);
    }

    // Starts loading when the viewer comes within 600 px of the screen; animates only while on screen.
    _watch() {
      if (!('IntersectionObserver' in window)) { this._load(); this._visible = this._inView = true; return; }
      if (!this._data && !this._loading) {
        this._near = new IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting)) { this._near.disconnect(); this._load(); } }, { rootMargin: '600px' });
        this._near.observe(this);
      }
      // On screen at all: animate. At least half on screen: time for the intro turn.
      this._io = new IntersectionObserver((es) => {
        const e = es[es.length - 1];
        this._visible = e.isIntersecting;
        this._inView = e.isIntersecting && e.intersectionRatio >= 0.5;
        if (this._visible) { this._maybeIntro(); this._loop(); }
      }, { threshold: [0, 0.5] });
      this._io.observe(this);
    }

    async _load() {
      this._loading = true;
      const id = (this.getAttribute('spin') || '').trim();
      const api = (this.getAttribute('api') || ORIGIN).replace(/\/+$/, '');
      try {
        if (!/^\d{8}-[a-z0-9]{12}$/.test(id)) throw Object.assign(new Error(id ? `"${id}" is not a spin id.` : 'No spin id was given.'), { code: 'bad_id' });
        const res = await fetch(`${api}/api/v1/public/spins/${id}`);
        if (res.status === 404) throw Object.assign(new Error(`Spin ${id} was not found. It may still be in progress, failed, or was not made from front and back photos.`), { code: 'not_found' });
        if (!res.ok) throw Object.assign(new Error(`Spin ${id} could not be loaded (HTTP ${res.status}).`), { code: 'http' });
        this._data = await res.json();
      } catch (err) {
        // A spin that can't load hides itself rather than leaving a blank box on the product page.
        // The page can listen for "twurn-error" to find out why.
        console.warn('[twurn-spin]', err.message);
        this.hidden = true;
        this.dispatchEvent(new CustomEvent('twurn-error', { bubbles: true, detail: { code: err.code || 'network', message: err.code ? err.message : `The spin could not be loaded (${err.message}).` } }));
        return;
      }
      const d = this._data;
      this._box.style.setProperty('--ratio', String(d.width / d.height));
      this._sets = { std: { ...d.frames, imgs: new Array(d.frames.count).fill(null), loaded: 0, started: false } };
      if (d.hd) this._sets.hd = { ...d.hd, imgs: new Array(d.hd.count).fill(null), loaded: 0, started: false };
      this._poster.src = d.frames.base + frameName(0);
      this._poster.hidden = false;
      this._ro = new ResizeObserver(() => this._resize());
      this._ro.observe(this._canvas);
      this._bindInput();
      this._btn.hidden = false;
      this._resize();
      this._loop();
    }

    // The frame set to show: HD in full screen, or when the viewer is shown wider (in device
    // pixels) than the standard frames by a clear margin.
    _wantSet() {
      const s = this._sets;
      if (!s.hd) return 'std';
      if (this._open) return 'hd';
      const shown = this._canvas.clientWidth * (window.devicePixelRatio || 1);
      return shown > this._data.width * 1.3 ? 'hd' : 'std';
    }

    _resize() {
      if (!this._sets) return;
      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      const w = Math.round(this._canvas.clientWidth * dpr), h = Math.round(this._canvas.clientHeight * dpr);
      if (w && h && (this._canvas.width !== w || this._canvas.height !== h)) { this._canvas.width = w; this._canvas.height = h; this._dirty = true; }
      // Only the set this screen needs is downloaded (a phone with a sharp screen never fetches
      // the standard frames as well).
      this._fetchSet(this._wantSet());
    }

    // How much of the best-loaded set is in, 0..1.
    _loadedShare() {
      return Math.max(...Object.values(this._sets).map((s) => s.loaded / s.count));
    }

    // Downloads a frame set in rounds: every 8th frame, then every 4th, 2nd, then the rest.
    _fetchSet(key) {
      const set = this._sets[key];
      if (!set || set.started) return;
      set.started = true;
      const order = [];
      const seen = new Set();
      for (const step of [8, 4, 2, 1]) for (let i = 0; i < set.count; i += step) if (!seen.has(i)) { seen.add(i); order.push(i); }
      let next = 0;
      const worker = () => {
        if (next >= order.length || !this.isConnected) return;
        const i = order[next++];
        const img = new Image();
        img.decoding = 'async';
        img.onload = () => {
          set.imgs[i] = img; set.loaded += 1; this._dirty = true;
          this._progress(this._loadedShare());
          this._loop();
          worker();
        };
        img.onerror = () => worker();
        img.src = set.base + frameName(i);
      };
      for (let k = 0; k < PARALLEL; k++) worker();
    }

    _progress(f) {
      this._bar.style.width = `${Math.round(f * 100)}%`;
      if (f >= 1) this._bar.style.opacity = '0';
      if (!this._hintShown && f >= 0.125 && !this._touched) { this._hintShown = true; this._hint.classList.add('show'); }
      if (f >= 1) this._maybeIntro();
    }

    // One quick full turn, the first time the viewer is on screen with all its frames, so
    // shoppers see it can be turned. Not after they've touched it, nor with reduced motion.
    _maybeIntro() {
      if (this._introDone || this._touched || !this._inView || !this._sets) return;
      if (this.getAttribute('autoplay') === 'off' || reduceMotion()) return;
      const want = this._sets[this._wantSet()];
      if (!want || want.loaded < want.count) return;
      this._introDone = true;
      // Play the turn so every spin moves the same way on screen (front towards the right),
      // whichever way the AI happened to turn this one: `turn` is 1 when playing forward does that.
      this._intro = { start: performance.now(), from: this._pos, dir: this._data && this._data.turn === -1 ? -1 : 1 };
      this._loop();
    }

    // The nearest downloaded frame to angle `pos` (0..1 of a turn), preferring the wanted set.
    _frameAt(frac) {
      const want = this._sets[this._wantSet()];
      const other = want === this._sets.std ? this._sets.hd : this._sets.std;
      for (const set of [want, other]) {
        if (!set || !set.loaded) continue;
        const n = set.count, k = ((Math.round(frac * n) % n) + n) % n;
        for (let d = 0; d <= n / 2; d++) {
          const a = set.imgs[(k + d) % n] || set.imgs[(k - d + n) % n];
          if (a) return a;
        }
      }
      return null;
    }

    // The globe badge (as on twurn.com) turns with the product, so it reads as "this turns".
    // Each meridian is a circle of longitude seen from the front: its width is the sine of its angle.
    _turnGlobe(t) {
      this._meridians.forEach((m, i) => {
        const a = (t + i / this._meridians.length / 2) * Math.PI * 2;
        m.setAttribute('rx', (8.5 * Math.abs(Math.sin(a))).toFixed(2));
      });
    }

    _draw() {
      const n = this._sets.std.count;
      this._turnGlobe(this._pos / n);
      const img = this._frameAt(this._pos / n);
      if (!img) return;
      const c = this._canvas, ctx = this._ctx;
      const s = Math.min(c.width / img.naturalWidth, c.height / img.naturalHeight);
      const w = img.naturalWidth * s, h = img.naturalHeight * s;
      ctx.clearRect(0, 0, c.width, c.height);
      ctx.drawImage(img, (c.width - w) / 2, (c.height - h) / 2, w, h);
      if (!this._poster.hidden) this._poster.hidden = true;
    }

    _loop() {
      if (this._raf || !this._sets) return;
      let last = performance.now();
      const tick = (now) => {
        this._raf = 0;
        if (!this.isConnected || !(this._visible || this._open)) return;
        const dt = Math.min(0.05, (now - last) / 1000); last = now;
        const n = this._sets.std.count;
        if (this._intro) {
          const t = Math.min(1, (now - this._intro.start) / INTRO_MS);
          this._pos = this._target = this._intro.from + this._intro.dir * n * ease(t);
          if (t === 1) { this._pos = this._target = this._intro.from; this._intro = null; }
          this._dirty = true;
        }
        if (this._vel) {
          this._target += this._vel * dt;
          this._vel *= Math.pow(0.04, dt); // a flick slows to a stop over about a second
          if (Math.abs(this._vel) < n * 0.05) this._vel = 0;
        }
        const diff = this._target - this._pos;
        if (Math.abs(diff) > 0.001) { this._pos += diff * Math.min(1, dt * 20); this._dirty = true; }
        if (this._dirty) { this._dirty = false; this._draw(); }
        // Keep going only while something moves; input and new frames start it again.
        if (this._intro || this._vel || Math.abs(this._target - this._pos) > 0.001) this._raf = requestAnimationFrame(tick);
      };
      this._raf = requestAnimationFrame(tick);
    }

    _touch() {
      // A touch during the intro turn stops it where it is.
      if (this._intro) { this._target = this._pos; this._intro = null; }
      if (this._touched) return;
      this._touched = true;
      this._hint.classList.remove('show');
    }

    _bindInput() {
      const c = this._canvas;
      const n = () => this._sets.std.count;
      let lastX = 0, active = null, samples = [];
      c.addEventListener('pointerdown', (e) => {
        if (active !== null) return;
        active = e.pointerId; lastX = e.clientX; this._vel = 0;
        c.setPointerCapture(e.pointerId);
        c.classList.add('dragging');
        this._touch();
        samples = [{ t: performance.now(), pos: this._target }];
      });
      c.addEventListener('pointermove', (e) => {
        if (e.pointerId !== active) return;
        const w = c.clientWidth || 1;
        // A drag across the whole viewer is one full turn.
        this._target += this._data.drag * ((e.clientX - lastX) / w) * n();
        lastX = e.clientX;
        const t = performance.now();
        samples.push({ t, pos: this._target });
        while (samples.length > 2 && t - samples[0].t > 100) samples.shift();
        this._loop();
      });
      const up = (e) => {
        if (e.pointerId !== active) return;
        active = null;
        c.classList.remove('dragging');
        if (e.type !== 'pointerup' || samples.length < 2) return;
        const a = samples[0], b = samples[samples.length - 1];
        const span = (b.t - a.t) / 1000;
        if (span > 0 && performance.now() - b.t < 100) {
          const v = (b.pos - a.pos) / span;
          if (Math.abs(v) > n() * 0.5) this._vel = Math.sign(v) * Math.min(Math.abs(v), n() * 1.5);
        }
      };
      c.addEventListener('pointerup', up);
      c.addEventListener('pointercancel', up);
      c.addEventListener('keydown', (e) => {
        const step = Math.max(1, Math.round(n() / 36)); // about 10 degrees
        if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
          this._touch();
          this._target = Math.round(this._target) + (e.key === 'ArrowRight' ? 1 : -1) * step * this._data.drag;
          this._loop();
          e.preventDefault();
        }
        if (e.key === 'Escape' && this._open) this._setOpen(false);
      });
      this._btn.addEventListener('click', () => this._setOpen(!this._open));
      this._onKey = (e) => { if (e.key === 'Escape' && this._open) this._setOpen(false); };
    }

    // Full-screen view: covers the page (works on phones too, where real full screen often doesn't).
    _setOpen(open) {
      this._open = open;
      this._box.classList.toggle('open', open);
      this._btn.innerHTML = open ? ICON_CLOSE : ICON_EXPAND;
      this._btn.setAttribute('aria-label', open ? 'Close full screen' : 'Full screen');
      const html = document.documentElement;
      if (open) {
        this._prevOverflow = html.style.overflow;
        html.style.overflow = 'hidden';
        document.addEventListener('keydown', this._onKey);
        this._touch();
        this._canvas.focus({ preventScroll: true });
      } else {
        html.style.overflow = this._prevOverflow || '';
        document.removeEventListener('keydown', this._onKey);
      }
      requestAnimationFrame(() => { this._resize(); this._dirty = true; this._loop(); });
    }
  }

  customElements.define('twurn-spin', TwurnSpin);
})();
