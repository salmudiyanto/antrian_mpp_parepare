/* Layar TV: polling data tiap 2,5 detik, antrean suara panggilan, playlist pengumuman. */
(function () {
    'use strict';
    var body = document.body;
    var DATA_URL = body.dataset.url;
    var AUDIO = body.dataset.audio;
    var AUDIO_V = body.dataset.audioV ? '?v=' + body.dataset.audioV : '';
    // Peran penampil (/tv?peran=penampil): hanya menampilkan, tanpa suara dan tanpa membaca peristiwa panggilan.
    var VIEWER = body.dataset.viewer === '1';
    var POLL_MS = 2500;
    var cursor = null;
    var playlistVersion = null;

    function $(id) { return document.getElementById(id); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }

    /* ---------- Suara ---------- */
    var WORDS = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];

    // Terbilang Indonesia sebagai daftar nama berkas: 7 -> [tujuh], 12 -> [dua, belas], 123 -> [seratus, dua, puluh, tiga].
    function terbilang(n) {
        if (n < 10) return [WORDS[n]];
        if (n === 10) return ['sepuluh'];
        if (n === 11) return ['sebelas'];
        if (n < 20) return [WORDS[n - 10], 'belas'];
        if (n < 100) return [WORDS[Math.floor(n / 10)], 'puluh'].concat(n % 10 ? [WORDS[n % 10]] : []);
        if (n < 1000) {
            var h = Math.floor(n / 100), r = n % 100;
            var head = h === 1 ? ['seratus'] : [WORDS[h], 'ratus'];
            return head.concat(r ? terbilang(r) : []);
        }
        return String(n).split('').map(function (d) { return WORDS[+d]; });
    }

    // Nomor urut dibaca angka demi angka sesuai tiket (3 digit): 17 -> 017 -> [nol, satu, tujuh].
    function digits(seq) {
        var s = String(seq);
        while (s.length < 3) s = '0' + s;
        return s.split('').map(function (d) { return WORDS[+d]; });
    }

    function clipsFor(ev) {
        return ['nomor-antrian', ev.code.toLowerCase()].concat(digits(ev.seq), ['loket'], terbilang(ev.loket_number), ['meja'], terbilang(ev.counter_number));
    }

    function where(c) {
        return c.loket_number && c.counter_number ? 'Loket ' + c.loket_number + ' · Meja ' + c.counter_number : (c.counter_name || '');
    }

    function sentenceFor(ev) {
        return 'Nomor antrian ' + ev.code.split('').join(' ') + ' ' + digits(ev.seq).join(' ') + ', silakan menuju loket ' + ev.loket_number + ' meja ' + ev.counter_number;
    }

    var audioCtx = null;
    function chime() {
        try {
            audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            var t = audioCtx.currentTime;
            [660, 880].forEach(function (f, i) {
                var o = audioCtx.createOscillator(), g = audioCtx.createGain();
                o.frequency.value = f; o.type = 'sine';
                g.gain.setValueAtTime(0.0001, t + i * 0.3);
                g.gain.exponentialRampToValueAtTime(0.4, t + i * 0.3 + 0.03);
                g.gain.exponentialRampToValueAtTime(0.0001, t + i * 0.3 + 0.28);
                o.connect(g); g.connect(audioCtx.destination);
                o.start(t + i * 0.3); o.stop(t + i * 0.3 + 0.3);
            });
            return new Promise(function (res) { setTimeout(res, 700); });
        } catch (e) { return Promise.resolve(); }
    }

    function playClip(name) {
        return new Promise(function (resolve, reject) {
            var a = new Audio(AUDIO + '/' + name + '.mp3' + AUDIO_V);
            a.onended = resolve;
            a.onerror = function () { reject(new Error('missing ' + name)); };
            var p = a.play();
            if (p && p.catch) p.catch(function (e) { reject(e); });
        });
    }

    // Bel peringatan sebelum nomor disebut: berkas pengumuman.mpeg; bila gagal dimuat, bunyi ding bawaan.
    function bell() {
        return new Promise(function (resolve, reject) {
            var a = new Audio(AUDIO + '/pengumuman.mpeg' + AUDIO_V);
            a.onended = resolve;
            a.onerror = function () { reject(new Error('missing bell')); };
            var p = a.play();
            if (p && p.catch) p.catch(reject);
        }).catch(function (e) {
            if (e && e.name === 'NotAllowedError') { $('sound-warn').hidden = false; return; }
            return chime();
        });
    }

    var useSpeech = false;
    function speak(text) {
        return new Promise(function (resolve) {
            if (!('speechSynthesis' in window)) return resolve();
            var u = new SpeechSynthesisUtterance(text);
            u.lang = 'id-ID'; u.rate = 0.9;
            u.onend = resolve; u.onerror = resolve;
            speechSynthesis.speak(u);
        });
    }

    function playEvent(ev) {
        return bell().then(function () {
            if (useSpeech) return speak(sentenceFor(ev));
            // Berkas MP3 lokal dimainkan berurutan; bila ada yang hilang, pindah ke suara bawaan Windows.
            return clipsFor(ev).reduce(function (p, c) { return p.then(function () { return playClip(c); }); }, Promise.resolve())
                .then(function () { $('sound-warn').hidden = true; })
                .catch(function (e) {
                    if (e && e.name === 'NotAllowedError') { $('sound-warn').hidden = false; return; }
                    useSpeech = true;
                    return speak(sentenceFor(ev));
                });
        });
    }

    var queue = [], playing = false;
    function enqueue(events) {
        events.forEach(function (e) { queue.push(e); });
        if (!playing) next();
    }
    function next() {
        var ev = queue.shift();
        if (!ev) { playing = false; return; }
        playing = true;
        playEvent(ev).then(function () { setTimeout(next, 500); }, function () { setTimeout(next, 500); });
    }
    document.addEventListener('pointerdown', function () {
        $('sound-warn').hidden = true;
        if (audioCtx && audioCtx.state === 'suspended') audioCtx.resume();
    });

    /* ---------- Tampilan ---------- */
    var activeTimer = null;
    function renderCalling(list) {
        var box = $('call');
        if (!list.length) {
            box.classList.remove('is-active');
            $('call-prio').hidden = true;
            $('call-main').hidden = true; $('call-empty').hidden = false; $('call-more').innerHTML = '';
            return;
        }
        var f = list[0];
        box.classList.add('is-active');
        $('call-empty').hidden = true; $('call-main').hidden = false;
        $('call-no').textContent = f.number;
        $('call-where').textContent = where(f);
        $('call-svc').textContent = f.service;
        $('call-prio').hidden = !f.priority;
        $('call-more').innerHTML = list.slice(1).map(function (c) {
            return '<li><span class="num">' + esc(c.number) + '</span><span>' + esc(where(c)) + '</span></li>';
        }).join('');
    }

    // Kartu loket. Diperbarui di tempat (bukan dibuat ulang) agar penanda "panggilan baru" menyala sekali saja.
    var cells = [], page = 0, PAGE_SIZE = 15, prevLast = null;
    function cellState(c) {
        if (c.word === 'Tutup') return { cls: 'is-off', word: 'Tutup', no: '' };
        if (c.word === 'Istirahat') return { cls: 'is-break', word: 'Istirahat', no: c.last ? c.last : '-' };
        if (c.word === 'Melayani') return { cls: 'is-serving', word: 'Melayani', no: c.last ? c.last : '-' };
        return { cls: '', word: 'Buka', no: c.last ? c.last : '-' };
    }
    function renderCells(flash) {
        flash = flash || {};
        var box = $('cells'), start = page * PAGE_SIZE, slice = cells.slice(start, start + PAGE_SIZE);
        while (box.children.length > slice.length) box.removeChild(box.lastChild);
        while (box.children.length < slice.length) { box.appendChild(document.createElement('div')); }
        slice.forEach(function (c, i) {
            var el = box.children[i], st = cellState(c), n = start + i + 1;
            var html = '<span class="tv-cell-code">Loket ' + n + '</span><span class="tv-cell-no num">' + esc(st.no) + '</span>' +
                '<span class="tv-cell-name">' + esc(c.short || c.name) + '</span><span class="tv-cell-word">' + st.word + '</span>';
            el.title = c.name;
            if (el.dataset.h !== html) { el.innerHTML = html; el.dataset.h = html; }
            var keep = el.classList.contains('is-new'), isNew = !!flash[c.code];
            el.className = 'tv-cell' + (st.cls ? ' ' + st.cls : '') + (isNew || keep ? ' is-new' : '');
            if (isNew) setTimeout(function () { el.classList.remove('is-new'); }, 2600);
        });
    }
    // Kartu yang nomor terakhirnya berubah sejak polling sebelumnya = ada panggilan baru (berlaku juga di TV penampil).
    function newCalls(list) {
        var flash = {}, map = {};
        list.forEach(function (c) {
            map[c.code] = c.last;
            if (prevLast && c.last && prevLast[c.code] !== c.last) flash[c.code] = true;
        });
        prevLast = map;
        return flash;
    }
    setInterval(function () {
        if (cells.length > PAGE_SIZE) { page = (page + 1) % Math.ceil(cells.length / PAGE_SIZE); renderCells(); }
    }, 10000);
    var ticker = '';
    function renderTicker(text) {
        if (text === ticker) return;
        ticker = text;
        var el = $('ticker');
        el.textContent = text;
        el.style.setProperty('--run-seconds', Math.max(25, Math.round(text.length * 0.25)) + 's');
    }

    /* ---------- Playlist pengumuman ---------- */
    var items = [], idx = -1, slideTimer = null;
    function clearSlide() { if (slideTimer) { clearTimeout(slideTimer); slideTimer = null; } }
    function showEmpty() {
        clearSlide();
        var m = $('media');
        Array.prototype.slice.call(m.children).forEach(function (c) { if (c.id !== 'media-empty') m.removeChild(c); });
        $('media-empty').hidden = false; $('caption').hidden = true;
    }
    function advance() {
        clearSlide();
        if (!items.length) return showEmpty();
        idx = (idx + 1) % items.length;
        var it = items[idx], m = $('media');
        Array.prototype.slice.call(m.children).forEach(function (c) { if (c.id !== 'media-empty') m.removeChild(c); });
        $('media-empty').hidden = true;
        var judul = (it.title || '').trim();
        $('cap-title').textContent = judul;
        // Judul kosong atau hanya tanda baca (mis. "-") tidak ditampilkan.
        $('caption').hidden = !/[A-Za-z0-9\u00C0-\u024F]/.test(judul);

        var el;
        if (it.type === 'VIDEO') {
            el = document.createElement('video');
            el.muted = true; el.autoplay = true; el.playsInline = true; el.src = it.url;
            el.onended = advance;
            el.onerror = advance;
            slideTimer = setTimeout(advance, 10 * 60 * 1000); // pengaman bila video macet
        } else {
            el = document.createElement('img');
            el.alt = it.title || '';
            el.onerror = advance;
            el.src = it.url;
            slideTimer = setTimeout(advance, it.seconds * 1000);
        }
        m.appendChild(el);
    }
    function setPlaylist(a) {
        if (a.version === playlistVersion) return;
        playlistVersion = a.version;
        items = a.items; idx = -1;
        advance();
    }

    /* ---------- Polling ---------- */
    function poll() {
        var url = DATA_URL + (VIEWER || cursor === null ? '' : '?since=' + cursor);
        fetch(url, { cache: 'no-store' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                var first = cursor === null;
                cursor = d.cursor;
                if (!VIEWER && !first && d.events.length) enqueue(d.events);
                renderCalling(d.calling);
                cells = d.cells; if (page * PAGE_SIZE >= cells.length) page = 0; renderCells(newCalls(cells));
                renderTicker(d.running_text);
                setPlaylist(d.announcements);
            })
            .catch(function () { /* jaringan putus: tampilan terakhir tetap, coba lagi */ })
            .then(function () { setTimeout(poll, POLL_MS); });
    }
    poll();
})();
