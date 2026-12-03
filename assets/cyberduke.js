/*!
 * Cyberdrome Duke Nukem 3D – browser front end.
 * Loads EDuke32 or Chocolate Duke3D (WebAssembly), feeds Chocolate keyboard, mouse and
 * sound (EDuke32 handles those itself through SDL2), and keeps saved games and settings
 * on the server for logged-in users.
 */
(function () {
  'use strict';

  var CFG = window.CyberDuke || {};
  var T = CFG.i18n || {};
  function t(k, d) { return T[k] || d; }

  // ---- DOS scancodes (set 1). 0xE0xx marks an extended key. ----
  var SC = {
    Escape: 0x01, Digit1: 0x02, Digit2: 0x03, Digit3: 0x04, Digit4: 0x05, Digit5: 0x06, Digit6: 0x07,
    Digit7: 0x08, Digit8: 0x09, Digit9: 0x0A, Digit0: 0x0B, Minus: 0x0C, Equal: 0x0D, Backspace: 0x0E,
    Tab: 0x0F, KeyQ: 0x10, KeyW: 0x11, KeyE: 0x12, KeyR: 0x13, KeyT: 0x14, KeyY: 0x15, KeyU: 0x16,
    KeyI: 0x17, KeyO: 0x18, KeyP: 0x19, BracketLeft: 0x1A, BracketRight: 0x1B, Enter: 0x1C,
    ControlLeft: 0x1D, KeyA: 0x1E, KeyS: 0x1F, KeyD: 0x20, KeyF: 0x21, KeyG: 0x22, KeyH: 0x23,
    KeyJ: 0x24, KeyK: 0x25, KeyL: 0x26, Semicolon: 0x27, Quote: 0x28, Backquote: 0x29,
    ShiftLeft: 0x2A, Backslash: 0x2B, IntlBackslash: 0x2B, KeyZ: 0x2C, KeyX: 0x2D, KeyC: 0x2E, KeyV: 0x2F,
    KeyB: 0x30, KeyN: 0x31, KeyM: 0x32, Comma: 0x33, Period: 0x34, Slash: 0x35, ShiftRight: 0x36,
    NumpadMultiply: 0x37, AltLeft: 0x38, Space: 0x39, CapsLock: 0x3A, F1: 0x3B, F2: 0x3C, F3: 0x3D,
    F4: 0x3E, F5: 0x3F, F6: 0x40, F7: 0x41, F8: 0x42, F9: 0x43, F10: 0x44, NumLock: 0x45,
    ScrollLock: 0x46, Numpad7: 0x47, Numpad8: 0x48, Numpad9: 0x49, NumpadSubtract: 0x4A,
    Numpad4: 0x4B, Numpad5: 0x4C, Numpad6: 0x4D, NumpadAdd: 0x4E, Numpad1: 0x4F, Numpad2: 0x50,
    Numpad3: 0x51, Numpad0: 0x52, NumpadDecimal: 0x53, F11: 0x57, F12: 0x58, Pause: 0x59,
    NumpadEnter: 0xE01C, ControlRight: 0xE01D, NumpadDivide: 0xE035, AltRight: 0xE038,
    Home: 0xE047, ArrowUp: 0xE048, PageUp: 0xE049, ArrowLeft: 0xE04B, ArrowRight: 0xE04D,
    End: 0xE04F, ArrowDown: 0xE050, PageDown: 0xE051, Insert: 0xE052, Delete: 0xE053
  };

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }

  function api(path, opts) {
    opts = opts || {};
    opts.headers = opts.headers || {};
    if (CFG.nonce) opts.headers['X-WP-Nonce'] = CFG.nonce;
    opts.credentials = 'same-origin';
    return fetch(CFG.restUrl + path, opts).then(function (r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    });
  }

  function fetchBytes(url, onProgress, withCreds) {
    var opts = { credentials: withCreds ? 'same-origin' : 'omit' };
    if (withCreds && CFG.nonce) opts.headers = { 'X-WP-Nonce': CFG.nonce };
    return fetch(url, opts).then(function (r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      var total = parseInt(r.headers.get('Content-Length') || '0', 10);
      if (!r.body || !r.body.getReader) return r.arrayBuffer().then(function (b) { return new Uint8Array(b); });
      var reader = r.body.getReader(), chunks = [], got = 0;
      function pump() {
        return reader.read().then(function (res) {
          if (res.done) {
            var out = new Uint8Array(got), o = 0;
            chunks.forEach(function (c) { out.set(c, o); o += c.length; });
            return out;
          }
          chunks.push(res.value); got += res.value.length;
          if (onProgress) onProgress(got, total);
          return pump();
        });
      }
      return pump();
    });
  }

  function loadScript(src) {
    return new Promise(function (res, rej) {
      var s = document.createElement('script');
      s.src = src; s.async = true;
      s.onload = function () { res(); };
      s.onerror = function () { rej(new Error('script ' + src)); };
      document.head.appendChild(s);
    });
  }

  function b64ToBytes(b64) {
    var bin = atob(b64), out = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out;
  }
  function bytesToB64(bytes) {
    var s = '', CH = 0x8000;
    for (var i = 0; i < bytes.length; i += CH) s += String.fromCharCode.apply(null, bytes.subarray(i, i + CH));
    return btoa(s);
  }

  // ---------------------------------------------------------------------------

  function Player(root) {
    this.root = root;
    this.opts = {};
    try { this.opts = JSON.parse(root.getAttribute('data-cyberduke') || '{}'); } catch (e) { /* defaults */ }
    this.mod = null;
    this.running = false;
    this.muted = !!(CFG.settings && CFG.settings.startMuted);
    var engines = CFG.engines || {};
    this.engine = engines[this.opts.engine] ? this.opts.engine : (engines[CFG.engine] ? CFG.engine : Object.keys(engines)[0]);
    this.eng = engines[this.engine] || {};
    this.build();
  }

  Player.prototype.build = function () {
    var self = this, root = this.root;
    root.innerHTML = '';
    this.screen = el('div', 'cyberduke-screen');
    this.canvas = el('canvas', 'cyberduke-canvas');
    this.canvas.width = 640; this.canvas.height = 480;
    this.canvas.tabIndex = 0;
    this.canvas.id = 'cyberduke-canvas-' + Math.floor(Math.random() * 1e9);
    this.canvas.setAttribute('aria-label', 'Duke Nukem 3D');
    this.canvas.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    this.screen.appendChild(this.canvas);

    this.overlay = el('div', 'cyberduke-overlay');
    this.title = el('div', 'cyberduke-title', this.opts.title || 'DUKE NUKEM 3D');
    this.message = el('div', 'cyberduke-message', '');
    this.picker = el('div', 'cyberduke-picker');
    this.startBtn = el('button', 'cyberduke-start', t('start', 'Klicka för att spela'));
    this.startBtn.type = 'button';
    this.overlay.appendChild(this.title);
    this.overlay.appendChild(this.picker);
    this.overlay.appendChild(this.startBtn);
    this.overlay.appendChild(this.message);
    this.screen.appendChild(this.overlay);

    this.bar = el('div', 'cyberduke-bar');
    this.status = el('span', 'cyberduke-status', '');
    var btns = el('span', 'cyberduke-btns');
    this.soundBtn = this.button(btns, this.muted ? t('soundOff', 'Ljud: av') : t('soundOn', 'Ljud: på'), function () { self.toggleSound(); });
    this.button(btns, t('fullscreen', 'Helskärm'), function () { self.fullscreen(); });
    if (window.parent !== window) this.button(btns, t('exit', 'Avsluta'), function () { self.exitToOs(); });
    this.bar.appendChild(this.status);
    this.bar.appendChild(btns);

    root.appendChild(this.screen);
    root.appendChild(this.bar);
    this.toast = el('div', 'cyberduke-toast');
    this.screen.appendChild(this.toast);

    // Game file picker (shareware or the visitor's own GRP).
    var grps = CFG.grps || [];
    var want = this.opts.grp || CFG.selectedGrp || (grps[0] && grps[0].key);
    if (grps.length > 1 && !this.opts.lock) {
      var sel = el('select', 'cyberduke-select');
      grps.forEach(function (g) {
        var o = el('option', null, g.label);
        o.value = g.key;
        if (g.key === want) o.selected = true;
        sel.appendChild(o);
      });
      sel.setAttribute('aria-label', t('chooseGrp', 'Välj spelfil'));
      this.picker.appendChild(sel);
      this.select = sel;
    }
    this.grpKey = want;
    if (!grps.length) {
      this.startBtn.disabled = true;
      this.message.textContent = t('noGrp', 'Ingen spelfil finns. Be administratören installera sharewareversionen.');
    } else if (CFG.note) {
      this.message.innerHTML = CFG.note;
    }

    this.startBtn.addEventListener('click', function () { self.start(); });
    this.canvas.addEventListener('click', function () { self.focus(true); });
  };

  Player.prototype.button = function (parent, label, fn) {
    var b = el('button', 'cyberduke-btn', label);
    b.type = 'button';
    b.addEventListener('click', function (e) { e.preventDefault(); fn(); });
    parent.appendChild(b);
    return b;
  };

  Player.prototype.setStatus = function (s) { this.status.textContent = s; };
  Player.prototype.showToast = function (s) {
    var tt = this.toast;
    tt.textContent = s; tt.classList.add('on');
    clearTimeout(this._toastT);
    this._toastT = setTimeout(function () { tt.classList.remove('on'); }, 3500);
  };
  Player.prototype.fail = function (msg) {
    this.overlay.style.display = '';
    this.startBtn.style.display = 'none';
    this.picker.style.display = 'none';
    this.message.textContent = msg;
  };

  Player.prototype.grp = function () {
    var key = this.select ? this.select.value : this.grpKey;
    var list = CFG.grps || [];
    for (var i = 0; i < list.length; i++) if (list[i].key === key) return list[i];
    return list[0];
  };

  // ---- start ---------------------------------------------------------------

  Player.prototype.start = function () {
    if (this.running) return;
    var self = this;
    var grp = this.grp();
    this.grpInfo = grp;
    this.running = true;
    this.startBtn.style.display = 'none';
    this.picker.style.display = 'none';
    this.message.textContent = t('loading', 'Laddar…');
    if (CFG.loggedIn && grp && grp.key !== CFG.selectedGrp) {
      api('select', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ grp: grp.key }) }).catch(function () {});
    }

    // Audio must be created inside the click.
    try {
      var AC = window.AudioContext || window.webkitAudioContext;
      this.ac = new AC({ sampleRate: 44100 });
    } catch (e) {
      try { this.ac = new (window.AudioContext || window.webkitAudioContext)(); } catch (e2) { this.ac = null; }
    }
    if (this.ac) {
      this.master = this.ac.createGain();
      this.master.gain.value = this.muted ? 0 : 1;
      this.master.connect(this.ac.destination);
    }
    if (!/^eduke32/.test(this.engine)) this.startMusic();

    var files = (grp.files || []).slice();
    var progress = {};
    function upd() {
      var got = 0, total = 0;
      Object.keys(progress).forEach(function (k) { got += progress[k].got; total += progress[k].total; });
      self.message.textContent = t('loading', 'Laddar…') + ' ' + (total ? Math.round(100 * got / total) + '%' : (got / 1048576).toFixed(1) + ' MB');
    }
    var loads = files.map(function (f, i) {
      progress[i] = { got: 0, total: f.size || 0 };
      return fetchBytes(f.url, function (g, tot) { progress[i].got = g; if (tot) progress[i].total = tot; upd(); }, !!f.private)
        .then(function (bytes) { return { name: f.name, bytes: bytes }; });
    });
    var savesP = (CFG.loggedIn && CFG.settings && CFG.settings.saves)
      ? api('saves?grp=' + encodeURIComponent(grp.key)).catch(function () { return { saves: [] }; })
      : Promise.resolve({ saves: [] });
    var factory = this.eng.factory || 'CyberDukeEngine';
    var engineP = window[factory] ? Promise.resolve() : loadScript(this.eng.js);
    var edk = /^eduke32/.test(this.engine);
    // HD: the texture pack's definitions and 3D models are needed at start; textures come later, when used.
    var hrpP = this.eng.hd && CFG.hrp ? this.loadHrp(progress, upd) : Promise.resolve(null);

    Promise.all([engineP, savesP, hrpP].concat(loads)).then(function (res) {
      var saves = (res[1] && res[1].saves) || [];
      self.hrp = res[2];
      var gameFiles = res.slice(3);
      self.message.textContent = t('starting', 'Startar motorn…');
      return edk ? self.bootEDuke(gameFiles, saves) : self.boot(gameFiles, saves);
    }).catch(function (e) {
      if (window.console) console.error('[cyberduke]', e);
      self.running = false;
      self.fail(t('loadFailed', 'Spelet kunde inte laddas.') + ' (' + (e && e.message ? e.message : e) + ')');
    });
  };

  Player.prototype.boot = function (gameFiles, saves) {
    var self = this;
    this.known = {};
    var M = {
      canvas: this.canvas,
      locateFile: function (p) { return p.endsWith('.wasm') ? self.eng.wasm : p; },
      print: function (s) { if (CFG.debug && window.console) console.log('[duke]', s); self.lastLine = s; },
      printErr: function (s) { if (CFG.debug && window.console) console.warn('[duke]', s); },
      noInitialRun: true,
      dukeFrame: function () {
        if (!self.firstFrame) { self.firstFrame = true; self.overlay.style.display = 'none'; self.setStatus(self.grpInfo.label); self.focus(); }
      },
      dukeAudioOpen: function (rate, bits, ch) { self.audioOpen(rate, bits, ch); },
      dukeAudioClose: function () { self.audioClose(); },
      dukeMusPlay: function (bytes, loop) { self.musicCmd('play', bytes, loop); },
      dukeMusStop: function () { self.musicCmd('stop'); },
      dukeMusPause: function (p) { self.musicCmd('pause', p); },
      dukeMusVolume: function (v) { self.musicCmd('volume', v); },
      onExit: function () { self.ended(); },
      quit: function (status, toThrow) { self.ended(); throw toThrow; },
      onAbort: function (w) { self.running = false; self.fail(t('crashed', 'Spelmotorn stannade.') + ' ' + (w || '')); }
    };
    return window.CyberDukeEngine(M).then(function (mod) {
      self.mod = mod;
      var FS = mod.FS;
      FS.mkdir('/duke');
      gameFiles.forEach(function (f) {
        FS.writeFile('/duke/' + f.name, f.bytes);
        var low = f.name.toLowerCase();
        if (low !== f.name) { try { FS.symlink('/duke/' + f.name, '/duke/' + low); } catch (e) { /* exists */ } }
      });
      saves.forEach(function (s) {
        var name = String(s.name || '').replace(/[^a-z0-9_.]/gi, '');
        if (!name) return;
        try { FS.writeFile('/duke/' + name, b64ToBytes(s.data)); } catch (e) { /* skip */ }
      });
      FS.chdir('/duke');
      self.snapshot();
      self.bindInput();
      if (CFG.loggedIn && CFG.settings && CFG.settings.saves) {
        self.saveTimer = setInterval(function () { self.syncSaves(); }, 3000);
      }
      setTimeout(function () {
        try { mod.callMain((self.grpInfo.args || []).slice()); } catch (e) {
          if (e && e.name === 'ExitStatus') return;
          throw e;
        }
      }, 0);
    });
  };

  // ---- EDuke32 ----------------------------------------------------------------
  // SDL2 inside the engine reads keyboard and mouse from the canvas and plays sound and
  // the AdLib (OPL3) music itself, so the page only supplies files and saves.

  // Screen settings the page always decides: HD needs 32-bit colour, Polymer is its own engine choice.
  function screenCfg(text, bpp, polymer) {
    text = String(text || '');
    var want = { ScreenBPP: bpp, ScreenWidth: 640, ScreenHeight: 480, ScreenMode: 0, Polymer: polymer ? 1 : 0 };
    if (!/\[Screen Setup\]/i.test(text)) text = '[Screen Setup]\n' + text;
    Object.keys(want).forEach(function (k) {
      var re = new RegExp('^' + k + '\\s*=.*$', 'mi');
      if (k !== 'ScreenBPP' && k !== 'Polymer' && re.test(text)) return; // keep the player's own choice
      if (re.test(text)) text = text.replace(re, k + ' = ' + want[k]);
      else text = text.replace(/\[Screen Setup\]\s*\n/i, function (m) { return m + k + ' = ' + want[k] + '\n'; });
    });
    return text;
  }

  // Downloads the HD pack's list and the files the engine reads at start (definitions, models, palettes).
  // HD files travel in bundles (bundles/*.bin: uint32 header length, JSON [[path, length], ...], data),
  // so a level needs about a dozen requests. Thousands of small requests make web hosts block the visitor.
  function unbundle(bytes) {
    var dv = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    var hl = dv.getUint32(0, true);
    var hdr = JSON.parse(new TextDecoder().decode(bytes.subarray(4, 4 + hl)));
    var off = 4 + hl, out = [];
    hdr.forEach(function (e) { out.push([e[0], bytes.subarray(off, off + e[1])]); off += e[1]; });
    return out;
  }

  // Bundles keep their names between pack updates, so they carry the version of bundles.json
  // to keep browsers from mixing old cached bundles with a new list.
  function bundleVer() { var q = String(CFG.hrp.bundles).split('?')[1]; return q ? '?' + q : ''; }

  // Downloads the pack's list and the start bundles (definitions and 3D models), two at a time.
  Player.prototype.loadHrp = function (progress, upd) {
    var base = CFG.hrp.base;
    function json(u) { return fetch(u, { credentials: 'omit' }).then(function (r) { if (!r.ok) throw new Error('HD ' + r.status); return r.json(); }); }
    return Promise.all([json(CFG.hrp.manifest), json(CFG.hrp.bundles)]).then(function (both) {
      var man = both[0], idx = both[1];
      // The high-colour palettes (highpal/) need 3D textures that WebGL's shader dialect here lacks: leave them out.
      Object.keys(man).forEach(function (p) { if (/^highpal\//i.test(p)) delete man[p]; });
      var list = idx.start.slice(), out = {}, got = {};
      progress.hrp = { got: 0, total: 0 };
      function next() {
        var b = list.shift();
        if (!b) return Promise.resolve();
        return fetchBytes(base + 'bundles/' + b + bundleVer(), function (g, tot) {
          got[b] = [g, tot || g];
          progress.hrp.got = 0; progress.hrp.total = 0;
          Object.keys(got).forEach(function (k) { progress.hrp.got += got[k][0]; progress.hrp.total += got[k][1]; });
          upd();
        }, false).then(function (bytes) { unbundle(bytes).forEach(function (e) { out[e[0]] = e[1]; }); return next(); });
      }
      return Promise.all([next(), next()]).then(function () { return { man: man, eager: out, base: base, idx: idx }; });
    });
  };

  Player.prototype.bootEDuke = function (gameFiles, saves) {
    var self = this, c = this.canvas;
    // SDL looks the canvas up as "#canvas" for mouse events, so the game canvas must carry that id
    // or the mouse never reaches the game.
    var other = document.getElementById('canvas');
    if (other && other !== c) other.id = 'canvas-page';
    c.id = 'canvas';
    this.known = {};
    var eng = this.eng, hrp = this.hrp;
    var cfgName = eng.polymer ? 'eduke32-polymer.cfg' : eng.hd ? 'eduke32-hd.cfg' : 'eduke32.cfg';
    this.saveRe = new RegExp('^(save00\\d\\d\\.esv|' + cfgName.replace(/\./g, '\\.') + '|' + (eng.hd ? cfgName.replace('.cfg', '_') : '') + 'settings\\.cfg)$', 'i');
    // HD textures: every file in the pack exists as an empty placeholder; the engine asks for the
    // real one (dukeLazyNeed / dukeLazyFetch) the first time it opens it.
    var lazy = {}, done = {};
    if (hrp) Object.keys(hrp.man).forEach(function (p) { lazy[p.toLowerCase()] = p; });
    function lazyKey(fn) {
      var k = String(fn).replace(/\\/g, '/').replace(/^\.\//, '').replace(/^\/duke\//, '');
      return lazy[k.toLowerCase()];
    }
    var pending = {}, bundleP = {}, single = Promise.resolve();
    function store(k, b) { if (!done[k] && hrp.man[k] !== undefined) { self.mod.FS.writeFile('/duke/' + k, b); done[k] = true; } }
    // One bundle at a time per caller; each file is usable as soon as its bundle has arrived.
    function getBundle(name) {
      if (!bundleP[name]) {
        bundleP[name] = fetchBytes(hrp.base + 'bundles/' + name + bundleVer(), null, false).then(function (bytes) {
          unbundle(bytes).forEach(function (e) { store(e[0], e[1]); });
        }).catch(function (e) { if (window.console) console.warn('[cyberduke] HD bundle', name, e); });
      }
      return bundleP[name];
    }
    var loading = null;
    // When a map is opened, fetch the shared bundles and that map's own, two downloads at a time.
    function prefetchMap(fn) {
      var m = String(fn).replace(/^.*[\/\\]/, '').toLowerCase();
      if (!hrp || !hrp.idx || !hrp.idx.maps[m]) return;
      var list = hrp.idx.common.concat(hrp.idx.maps[m]).filter(function (b) { return !bundleP[b]; });
      function next() { var b = list.shift(); return b && !self.over ? getBundle(b).then(next) : Promise.resolve(); }
      loading = Promise.all([next(), next()]);
    }
    function getHd(k) {
      if (done[k]) return Promise.resolve();
      if (pending[k]) return pending[k];
      // While a level's bundles are on their way, wait for them before asking for single files.
      var wait = loading || Promise.resolve();
      pending[k] = wait.then(function () {
        if (done[k]) return null;
        // Files outside the bundles: one request at a time, never a burst.
        single = single.then(function () {
          if (done[k]) return null;
          return fetchBytes(hrp.base + k, null, false).then(function (b) { store(k, b); })
            .catch(function (e) { done[k] = true; if (window.console) console.warn('[cyberduke] HD file', k, e); });
        });
        return single;
      });
      return pending[k];
    }
    var M = {
      dukeLazyNeed: function (fn) {
        if (hrp && /\.map$/i.test(fn)) prefetchMap(fn);
        var k = hrp && lazyKey(fn); return k && !done[k] ? 1 : 0;
      },
      dukeLazyFetch: function (fn) {
        var k = lazyKey(fn);
        return k ? getHd(k) : Promise.resolve();
      },
      canvas: c,
      locateFile: function (p) { return p.endsWith('.wasm') ? self.eng.wasm : p; },
      print: function (s) { if (CFG.debug && window.console) console.log('[duke]', s); self.lastLine = s; },
      printErr: function (s) { if (CFG.debug && window.console) console.warn('[duke]', s); },
      // SDL2 plays sound through this AudioContext. It was made inside the start click, so the
      // browser lets it run; a context SDL made later on its own would stay suspended.
      SDL2: this.ac ? { audioContext: this.ac } : undefined,
      preRun: [function (m) {
        // Only take keys while the game canvas has focus, so the rest of the page still works.
        m.ENV.SDL_EMSCRIPTEN_KEYBOARD_ELEMENT = '#' + c.id;
      }],
      dukeFrame: function () {
        self.firstFrame = true; self.overlay.style.display = 'none'; self.setStatus(self.grpInfo.label); self.focus();
        self.applyMute();
      },
      onExit: function () { self.ended(); },
      onAbort: function (w) { self.running = false; self.fail(t('crashed', 'Spelmotorn stannade.') + ' ' + (w || '')); }
    };
    // Music: EDuke32's SoundFont player with the Roland GS-style bank that Cyberdrome Doom uses,
    // instead of the built-in AdLib (OPL3) sound. Without the bank the game falls back to AdLib.
    var mu = CFG.music || {};
    var bankName = 'GeneralUser-GS.sf2';
    var bankP = mu.available && mu.bankUrl
      ? fetchBytes(mu.bankUrl, null, false).catch(function () { return null; })
      : Promise.resolve(null);
    return Promise.all([window[eng.factory || 'CyberEDuke'](M), bankP]).then(function (both) {
      var mod = both[0], bank = both[1];
      self.mod = mod;
      var FS = mod.FS, have = {};
      FS.mkdir('/duke');
      gameFiles.forEach(function (f) { FS.writeFile('/duke/' + f.name, f.bytes); });
      saves.forEach(function (s) {
        var name = String(s.name || '').replace(/[^a-z0-9_.-]/gi, '');
        if (!self.saveRe.test(name)) return;
        try { FS.writeFile('/duke/' + name, b64ToBytes(s.data)); have[name.toLowerCase()] = true; } catch (e) { /* skip */ }
      });
      var oldCfg = '';
      try { if (have[cfgName]) oldCfg = FS.readFile('/duke/' + cfgName, { encoding: 'utf8' }); } catch (e) { /* new */ }
      FS.writeFile('/duke/' + cfgName, screenCfg(oldCfg, eng.hd ? 32 : 8, eng.polymer));
      if (hrp) {
        Object.keys(hrp.man).forEach(function (p) {
          var parts = p.split('/'), d = '/duke';
          for (var i = 0; i < parts.length - 1; i++) { d += '/' + parts[i]; try { FS.mkdir(d); } catch (e) { /* exists */ } }
          if (hrp.eager[p]) { FS.writeFile('/duke/' + p, hrp.eager[p]); done[p] = true; }
          else FS.writeFile('/duke/' + p, new Uint8Array(0));
        });
        hrp.eager = null;
      }
      // Present one frame per browser frame (r_maxfps -2), every time, whatever the saved settings say.
      // HD: no texture cache file in browser memory, and load a level's textures while it loads.
      var music = '';
      if (bank) { FS.writeFile('/duke/' + bankName, bank); music = 'mus_sf2_bank "' + bankName + '"\nmus_device 4\n'; }
      FS.writeFile('/duke/autoexec.cfg', 'r_maxfps -2\n' + (eng.hd ? 'r_texcache 0\nr_precache 0\n' : 'r_precache 0\n') + music);
      FS.chdir('/duke');
      self.snapshot();
      self.bindEDukeInput();
      if (CFG.loggedIn && CFG.settings && CFG.settings.saves) {
        self.saveTimer = setInterval(function () { self.syncSaves(); }, 3000);
      }
      setTimeout(function () {
        try { mod.callMain(['-usecwd', '-nosetup', '-cfg', cfgName]); } catch (e) {
          if (e && (e.name === 'ExitStatus' || e === 'unwind')) return;
          throw e;
        }
      }, 0);
    });
  };

  Player.prototype.bindEDukeInput = function () {
    var self = this, c = this.canvas;
    // Any key or click may unlock sound that the browser held back.
    var unlock = function () { self.applyMute(); };
    window.addEventListener('keydown', unlock, true);
    window.addEventListener('pointerdown', unlock, true);
    c.addEventListener('mousedown', function () { self.focus(); });
    // Keep the arrow keys and space from scrolling the page while playing.
    c.addEventListener('keydown', function (e) {
      if (/^(Arrow|Space|Tab|Page|Home|End|F\d)/.test(e.code)) e.preventDefault();
    });
    window.addEventListener('blur', function () {
      if (document.pointerLockElement === c && document.exitPointerLock) document.exitPointerLock();
    });
  };

  Player.prototype.sdlAudio = function () {
    var m = this.mod, s = m && (m.SDL2 || (window.Module && window.Module.SDL2));
    return s && s.audioContext;
  };
  Player.prototype.applyMute = function () {
    var ac = this.sdlAudio();
    if (!ac) return;
    if (this.muted) { if (ac.state === 'running') ac.suspend(); }
    else if (ac.state !== 'running') ac.resume();
  };

  // ---- input ---------------------------------------------------------------

  Player.prototype.focus = function (lock) {
    try { this.canvas.focus({ preventScroll: true }); } catch (e) { this.canvas.focus(); }
    if (this.ac && this.ac.state === 'suspended') this.ac.resume();
    if (this.music && this.music.ctx && this.music.ctx.state === 'suspended') this.music.ctx.resume();
    if (/^eduke32/.test(this.engine)) this.applyMute();
    if (lock && this.mod && document.pointerLockElement !== this.canvas && this.canvas.requestPointerLock) {
      try { var p = this.canvas.requestPointerLock(); if (p && p.catch) p.catch(function () {}); } catch (e) { /* ignore */ }
    }
  };

  Player.prototype.bindInput = function () {
    var self = this, c = this.canvas, mod = this.mod;
    var down = {}, downAt = {};
    function key(e, isDown) {
      if (!self.mod || self.over) return;
      var sc = SC[e.code];
      if (sc === undefined) return;
      // Leave browser shortcuts alone when the game does not have focus.
      if (document.activeElement !== c && document.pointerLockElement !== c) return;
      e.preventDefault();
      if (isDown && down[e.code] && e.code !== 'Backspace') return;
      down[e.code] = isDown;
      // The engine polls the key table once per frame, so a very short tap must stay
      // "down" for a few frames or it is never seen.
      if (isDown) { downAt[e.code] = performance.now(); mod._duke_key(sc, 1); return; }
      var held = performance.now() - (downAt[e.code] || 0);
      if (held >= 60) mod._duke_key(sc, 0);
      else setTimeout(function () { if (!down[e.code] && self.mod) self.mod._duke_key(sc, 0); }, 60 - held);
    }
    this._kd = function (e) { key(e, true); };
    this._ku = function (e) { key(e, false); };
    window.addEventListener('keydown', this._kd, true);
    window.addEventListener('keyup', this._ku, true);
    window.addEventListener('blur', function () {
      Object.keys(down).forEach(function (k) { if (down[k] && SC[k] !== undefined && self.mod) self.mod._duke_key(SC[k], 0); down[k] = false; });
    });

    var buttons = 0;
    function mask(b) { return b === 0 ? 1 : b === 2 ? 2 : b === 1 ? 4 : 0; }
    c.addEventListener('mousedown', function (e) {
      self.focus(true);
      if (document.pointerLockElement !== c) return;
      e.preventDefault();
      buttons |= mask(e.button); mod._duke_mouse_buttons(buttons);
    });
    window.addEventListener('mouseup', function (e) {
      if (!(buttons & mask(e.button))) return;
      buttons &= ~mask(e.button); mod._duke_mouse_buttons(buttons);
    });
    document.addEventListener('mousemove', function (e) {
      if (document.pointerLockElement !== c) return;
      var s = (CFG.settings && CFG.settings.mouseSpeed ? CFG.settings.mouseSpeed : 100) / 100;
      mod._duke_mouse_move(Math.round(e.movementX * s), Math.round(e.movementY * s));
    });
    c.addEventListener('wheel', function (e) {
      if (document.pointerLockElement !== c) return;
      e.preventDefault();
      mod._duke_mouse_wheel(e.deltaY < 0 ? 1 : 0);
    }, { passive: false });
    document.addEventListener('pointerlockchange', function () {
      if (document.pointerLockElement !== c && buttons) { buttons = 0; mod._duke_mouse_buttons(0); }
    });
  };

  // ---- sound effects ---------------------------------------------------------

  Player.prototype.audioOpen = function (rate, bits, ch) {
    var self = this;
    if (!this.ac || !this.mod) return;
    var mod = this.mod;
    var frames = 2048;
    var bpf = (bits / 8) * ch;
    var ptr = mod._malloc(frames * bpf);
    // The game mixes at 44.1 kHz; if the browser gave another rate, resample in a cheap way.
    var ratio = rate / this.ac.sampleRate;
    var node = this.ac.createScriptProcessor(frames, 0, 2);
    var carry = null;
    node.onaudioprocess = function (ev) {
      var L = ev.outputBuffer.getChannelData(0), R = ev.outputBuffer.getChannelData(1);
      var need = L.length;
      if (!self.mod || self.over) { L.fill(0); R.fill(0); return; }
      var srcFrames = Math.min(frames, Math.ceil(need * ratio));
      try { mod._duke_audio_fill(ptr, srcFrames); } catch (e) { L.fill(0); R.fill(0); return; }
      var i, j, s;
      if (bits === 16) {
        var h = new Int16Array(mod.HEAP16.buffer, ptr, srcFrames * ch);
        for (i = 0; i < need; i++) {
          j = Math.min(srcFrames - 1, Math.floor(i * ratio));
          if (ch === 2) { L[i] = h[j * 2] / 32768; R[i] = h[j * 2 + 1] / 32768; }
          else { s = h[j] / 32768; L[i] = s; R[i] = s; }
        }
      } else {
        var u = new Uint8Array(mod.HEAPU8.buffer, ptr, srcFrames * ch);
        for (i = 0; i < need; i++) {
          j = Math.min(srcFrames - 1, Math.floor(i * ratio));
          if (ch === 2) { L[i] = (u[j * 2] - 128) / 128; R[i] = (u[j * 2 + 1] - 128) / 128; }
          else { s = (u[j] - 128) / 128; L[i] = s; R[i] = s; }
        }
      }
    };
    node.connect(this.master);
    this.sfxNode = node;
  };
  Player.prototype.audioClose = function () {
    if (this.sfxNode) { try { this.sfxNode.disconnect(); } catch (e) { /* gone */ } this.sfxNode = null; }
  };

  // ---- music (General MIDI via the Doom plugin's SoundFont synth, when present) ----

  Player.prototype.startMusic = function () {
    var self = this, mu = CFG.music || {};
    this.musicQueue = [];
    if (!this.ac || !mu.available || !this.ac.audioWorklet) return;
    var ctx;
    try { ctx = new (window.AudioContext || window.webkitAudioContext)(); } catch (e) { return; }
    var gain = ctx.createGain();
    gain.gain.value = this.muted ? 0 : 1;
    gain.connect(ctx.destination);
    this.musicGain = gain;
    loadScript(mu.gsJs).then(function () {
      var gs = window.CyberDoomGS.create(ctx, gain, { processorUrl: mu.processorJs, bankUrl: mu.bankUrl });
      gs.ctx = ctx;
      self.music = gs;
      gs.ready.then(function () {
        var q = self.musicQueue; self.musicQueue = [];
        q.forEach(function (a) { self.musicCmd.apply(self, a); });
      }).catch(function (e) {
        if (window.console) console.warn('[cyberduke] music', e);
        self.music = null;
      });
    }).catch(function () { self.music = null; });
  };
  Player.prototype.musicCmd = function (cmd, a, b) {
    var m = this.music;
    if (!m) { if (this.musicQueue && cmd === 'play') this.musicQueue = [[cmd, a, b]]; return; }
    if (cmd === 'play') m.play(a, b);
    else if (cmd === 'stop') m.stop();
    else if (cmd === 'pause') m.pause(a);
    else if (cmd === 'volume') m.volume(Math.max(0, Math.min(127, Math.round(a / 2))));
  };

  Player.prototype.toggleSound = function () {
    this.muted = !this.muted;
    if (this.master) this.master.gain.value = this.muted ? 0 : 1;
    if (this.musicGain) this.musicGain.gain.value = this.muted ? 0 : 1;
    if (/^eduke32/.test(this.engine)) this.applyMute();
    this.soundBtn.textContent = this.muted ? t('soundOff', 'Ljud: av') : t('soundOn', 'Ljud: på');
  };

  Player.prototype.fullscreen = function () {
    var r = this.screen;
    if (document.fullscreenElement) { document.exitFullscreen(); return; }
    if (r.requestFullscreen) r.requestFullscreen().catch(function () {});
    this.focus();
  };

  // ---- saved games -------------------------------------------------------------

  var SAVE_RE = /^(game\d\.sav|duke3d\.cfg)$/i;
  Player.prototype.saveRe = SAVE_RE;
  Player.prototype.snapshot = function () {
    var FS = this.mod.FS, self = this;
    try {
      FS.readdir('/duke').forEach(function (n) {
        if (!self.saveRe.test(n)) return;
        try { self.known[n] = FS.stat('/duke/' + n).mtime.getTime(); } catch (e) { /* skip */ }
      });
    } catch (e) { /* no dir */ }
  };
  Player.prototype.syncSaves = function () {
    if (!this.mod || this.syncing) return;
    var FS = this.mod.FS, self = this, changed = [];
    try {
      FS.readdir('/duke').forEach(function (n) {
        if (!self.saveRe.test(n)) return;
        var st;
        try { st = FS.stat('/duke/' + n); } catch (e) { return; }
        var m = st.mtime.getTime();
        if (self.known[n] !== m) { changed.push(n); self.known[n] = m; }
      });
    } catch (e) { return; }
    if (!changed.length) return;
    this.syncing = true;
    var chain = Promise.resolve();
    changed.forEach(function (n) {
      chain = chain.then(function () {
        var bytes = FS.readFile('/duke/' + n);
        return api('saves', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ grp: self.grpInfo.key, name: n, data: bytesToB64(bytes) })
        }).then(function () {
          if (/\.(sav|esv)$/i.test(n)) self.showToast(t('saved', 'Spelet sparades på servern.'));
        }).catch(function () {
          if (/\.(sav|esv)$/i.test(n)) self.showToast(t('saveFailed', 'Kunde inte spara på servern.'));
        });
      });
    });
    chain.then(function () { self.syncing = false; });
  };

  // ---- exit ---------------------------------------------------------------------

  Player.prototype.ended = function () {
    if (this.over) return;
    this.over = true;
    var self = this;
    if (this.saveTimer) { this.syncSaves(); clearInterval(this.saveTimer); }
    if (document.pointerLockElement && document.exitPointerLock) document.exitPointerLock();
    if (this.music) try { this.music.stop(); } catch (e) { /* ignore */ }
    this.audioClose();
    setTimeout(function () {
      if (window.parent !== window) { self.exitToOs(); return; }
      self.overlay.style.display = '';
      self.message.textContent = t('ended', 'Spelet avslutades.');
      var again = el('button', 'cyberduke-start', t('again', 'Spela igen'));
      again.type = 'button';
      again.addEventListener('click', function () { window.location.reload(); });
      self.overlay.appendChild(again);
    }, 300);
  };
  Player.prototype.exitToOs = function () {
    if (this.saveTimer) this.syncSaves();
    try { window.parent.postMessage({ cdos: 'exit' }, '*'); } catch (e) { /* not in the OS */ }
  };

  function boot() {
    var nodes = document.querySelectorAll('.cyberduke[data-cyberduke]');
    for (var i = 0; i < nodes.length; i++) {
      if (!nodes[i]._cyberduke) nodes[i]._cyberduke = new Player(nodes[i]);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
  window.CyberDukePlayer = Player;
})();
