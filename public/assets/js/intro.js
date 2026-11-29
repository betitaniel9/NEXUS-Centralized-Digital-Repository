// Landing page intro:
// 1. Play the SC/CICS trace GIF once on a navy screen.
// 2. The NEXUS logo zooms in on its own.
// 3. The backdrop fades away and the logo flies to the navbar's top-left logo spot,
//    where it hands over to the real navbar logo.
(function () {
    const root = document.documentElement;
    if (!root.classList.contains('intro-active')) return;

    const intro = document.getElementById('intro');
    const gif   = document.getElementById('introGif');
    const logo  = document.getElementById('introNexus');
    const nav   = document.getElementById('siteNav');
    const navLogo = nav && nav.querySelector('.navbar-brand .brand-logo-light');

    const GIF_LENGTH_MS = 4410; // length of SC-CICS-intro-short.gif (75% of SC-CICS-intro-once.gif)
    const NEXUS_EARLY_MS = 400; // NEXUS logo starts this long before the GIF finishes (overlaps its fade)
    const NEXUS_IN_MS   = 1100; // logo entrance, must match nexus-in in landing_index.css
    const NEXUS_HOLD_MS = 200;  // brief beat in the centre, then it turns into the navbar logo
    const FLY_MS        = 900;  // flight, must match .is-flying .intro-nexus transition
    const FADE_MS       = 800;  // skip fade, must match the .intro transition

    let finished = false;
    let timer = null;
    let gifStartedAt = 0;

    // ---- Sound: always on --------------------------------------------------
    // Plays every time the intro shows. Browsers block sound until the visitor has interacted with the
    // site (e.g. a fresh first visit); then the first click / key press turns the sound on instead of
    // skipping, and the hint at the bottom says so. Visitors who already used the site hear it straight away.
    const hint = document.getElementById('introHint');
    const soundOn = true;
    const played = { gif: false, bling: false, nexus: false };
    let blingTimer = null;
    let askedUnlock = false;

    let ctx = null;
    let master = null;

    function initAudio() {
        if (ctx) return;
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return;
        ctx = new AC();
        master = ctx.createGain();
        master.gain.value = 0.9;
        master.connect(ctx.destination);
        decodeFiles();
    }

    const canPlay = () => soundOn && ctx && ctx.state === 'running';

    // ---- Sound files (public/assets/audio/effects) -----------------------
    // Downloaded straight away; decoded once the audio context exists.
    const fileUrls = { woosh: intro.dataset.sfxWoosh, levelup: intro.dataset.sfxLevelup, bling: intro.dataset.sfxBling };

    // The shine that sweeps over the SC/CICS logos in SC-CICS-intro-short.gif:
    // starts at frame 51 (≈2.04 s), peaks ≈2.5 s, gone by frame 74 (≈3.0 s)
    const SHINE_START_MS = 2040;
    const SHINE_END_MS   = 2960;
    const fileData = {};   // name → ArrayBuffer (downloaded)
    const buffers  = {};   // name → AudioBuffer (decoded, ready to play)
    const starts   = {};   // name → seconds of silence at the start of the file, skipped when playing

    // Downloaded sound effects often begin with a gap of silence (plus MP3 padding), which makes them
    // sound late. Find the first audible sample so playback can start right there.
    function leadingSilence(buffer, threshold = 0.02) {
        let first = buffer.length;
        for (let c = 0; c < buffer.numberOfChannels; c++) {
            const data = buffer.getChannelData(c);
            for (let i = 0; i < first; i++) {
                if (Math.abs(data[i]) > threshold) { first = i; break; }
            }
        }
        if (first >= buffer.length) return 0;
        return Math.max(0, first / buffer.sampleRate - 0.005); // keep 5 ms so the attack isn't clipped
    }

    const downloads = Promise.all(Object.entries(fileUrls).map(([name, url]) =>
        url ? fetch(url).then(r => (r.ok ? r.arrayBuffer() : null)).then(b => { if (b) fileData[name] = b; }).catch(() => {})
            : null
    ));

    function decodeFiles() {
        downloads.then(() => {
            Object.entries(fileData).forEach(([name, data]) => {
                if (buffers[name]) return;
                // decodeAudioData detaches the buffer, so give it a copy
                ctx.decodeAudioData(data.slice(0)).then(b => {
                    starts[name] = leadingSilence(b);
                    buffers[name] = b;
                }).catch(() => {});
            });
        });
    }

    function playFile(name, vol = 1) {
        if (!canPlay() || !buffers[name]) return false;
        const src = ctx.createBufferSource();
        const gain = ctx.createGain();
        src.buffer = buffers[name];
        gain.gain.value = vol;
        src.connect(gain).connect(master);
        src.start(0, starts[name] || 0); // skip the file's leading silence
        return true;
    }

    // Synth voice: oscillator → optional sweeping filter → envelope
    function tone(freq, { at = 0, dur = 0.6, type = 'sine', vol = 0.15, slideTo = null, attack = 0.01,
                          filter = null } = {}) {
        const t = ctx.currentTime + at;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = type;
        osc.frequency.setValueAtTime(freq, t);
        if (slideTo) osc.frequency.exponentialRampToValueAtTime(slideTo, t + dur * 0.9);
        gain.gain.setValueAtTime(0.0001, t);
        gain.gain.exponentialRampToValueAtTime(vol, t + attack);
        gain.gain.exponentialRampToValueAtTime(0.0001, t + dur);

        let node = osc;
        if (filter) {
            const f = ctx.createBiquadFilter();
            f.type = filter.type || 'lowpass';
            f.Q.value = filter.q ?? 4;
            f.frequency.setValueAtTime(filter.from, t);
            if (filter.to) f.frequency.exponentialRampToValueAtTime(filter.to, t + dur * (filter.over ?? 1));
            node = node.connect(f);
        }
        node.connect(gain).connect(master);
        osc.start(t);
        osc.stop(t + dur + 0.05);
        return osc;
    }

    // Filtered noise: whooshes, static and digital bursts
    function noise({ at = 0, dur = 0.8, vol = 0.18, type = 'bandpass', from = 300, to = 3000, q = 1.1, peak = 0.45 } = {}) {
        const t = ctx.currentTime + at;
        const buf = ctx.createBuffer(1, Math.floor(ctx.sampleRate * dur), ctx.sampleRate);
        const data = buf.getChannelData(0);
        for (let i = 0; i < data.length; i++) data[i] = Math.random() * 2 - 1;
        const src = ctx.createBufferSource();
        src.buffer = buf;
        const filter = ctx.createBiquadFilter();
        filter.type = type;
        filter.Q.value = q;
        filter.frequency.setValueAtTime(from, t);
        filter.frequency.exponentialRampToValueAtTime(to, t + dur);
        const gain = ctx.createGain();
        gain.gain.setValueAtTime(0.0001, t);
        gain.gain.exponentialRampToValueAtTime(vol, t + Math.max(0.005, dur * peak));
        gain.gain.exponentialRampToValueAtTime(0.0001, t + dur);
        src.connect(filter).connect(gain).connect(master);
        src.start(t);
    }

    // Short square-wave computer blip
    const blip = (freq, at, vol = 0.05, dur = 0.05) =>
        tone(freq, { at, dur, type: 'square', vol, attack: 0.003, filter: { type: 'lowpass', from: 5000, q: 0.7 } });

    const sounds = {
        // GIF starts: Woosh.mp3 (the generated scan sound is the fallback if the file isn't ready)
        gif(seconds) {
            if (!canPlay()) return;
            played.gif = true;
            if (!playFile('woosh')) this.shimmer(seconds);
        },

        // Shine sweeps over the logos: bling.mp3 (a generated sparkle as the fallback)
        bling() {
            if (finished || !canPlay()) return;
            played.bling = true;
            if (!playFile('bling')) {
                [2637, 3136, 3951, 5274].forEach((f, i) =>
                    tone(f, { at: i * 0.05, dur: 0.6, type: 'triangle', vol: 0.05, attack: 0.004 }));
            }
        },

        // NEXUS logo appears: Level up.mp3 (generated power-up as the fallback)
        nexus() {
            if (!canPlay()) return;
            played.nexus = true;
            if (!playFile('levelup')) this.nexusSynth();
        },

        // Fallback: low synth drone, random data blips and a repeating scanner sweep
        shimmer(seconds) {
            if (!canPlay() || seconds <= 0.3) return;

            // Drone: two detuned saws through a slowly opening low-pass filter
            tone(55, { dur: seconds, type: 'sawtooth', vol: 0.05, attack: 0.6,
                       filter: { type: 'lowpass', from: 180, to: 900, q: 6 } });
            tone(55.6, { dur: seconds, type: 'sawtooth', vol: 0.04, attack: 0.9,
                         filter: { type: 'lowpass', from: 160, to: 700, q: 6 } });

            // Data blips: quick random beeps from a "computer" set, denser towards the end
            const freqs = [1320, 1760, 2093, 2637, 3136, 1568, 2349];
            for (let at = 0.25; at < seconds - 0.2; at += 0.09 + Math.random() * 0.22 * (1 - at / seconds)) {
                blip(freqs[Math.floor(Math.random() * freqs.length)], at, 0.022 + Math.random() * 0.018, 0.035);
            }

            // Scanner: a sine sweeping up every ~1.1s
            for (let at = 0.4; at < seconds - 0.5; at += 1.1) {
                tone(700, { at, dur: 0.35, vol: 0.035, slideTo: 2600, attack: 0.02 });
            }

            // Static fizz under it all
            noise({ dur: seconds, vol: 0.012, type: 'highpass', from: 6000, to: 9000, q: 0.5, peak: 0.5 });
        },

        // Fallback: synth power-up → sub impact + digital burst → two-beep lock-in
        nexusSynth() {
            if (!canPlay()) return;
            // Power-up riser
            tone(110, { dur: 0.32, type: 'sawtooth', vol: 0.09, slideTo: 880, attack: 0.02,
                        filter: { type: 'lowpass', from: 300, to: 5000, q: 8 } });
            noise({ dur: 0.3, vol: 0.05, type: 'highpass', from: 1000, to: 8000, q: 0.8, peak: 0.9 });
            // Impact
            tone(90, { at: 0.3, dur: 0.8, vol: 0.38, slideTo: 32, attack: 0.005 });
            tone(180, { at: 0.3, dur: 0.25, type: 'square', vol: 0.06, slideTo: 60,
                        filter: { type: 'lowpass', from: 1200, to: 200, q: 2 } });
            noise({ at: 0.3, dur: 0.18, vol: 0.14, type: 'lowpass', from: 4000, to: 300, q: 0.7, peak: 0.05 });
            // Lock-in beeps
            blip(1760, 0.55, 0.06, 0.07);
            blip(2637, 0.66, 0.06, 0.12);
        },

        // Logo flies to the navbar: laser zap over a filtered whoosh, then a landing blip
        fly() {
            if (!canPlay()) return;
            tone(2400, { dur: 0.5, type: 'sawtooth', vol: 0.05, slideTo: 140, attack: 0.005,
                         filter: { type: 'bandpass', from: 3000, to: 400, q: 3 } });
            noise({ dur: 0.85, vol: 0.12, type: 'bandpass', from: 4000, to: 500, q: 1.4 });
            blip(1318.5, 0.82, 0.05, 0.05);
            blip(1975.5, 0.89, 0.05, 0.08);
        },

        stop() {
            if (!ctx || !master) return;
            master.gain.cancelScheduledValues(ctx.currentTime);
            master.gain.setTargetAtTime(0, ctx.currentTime, 0.08);
        },
    };

    // Sound held back by the browser (no audio support at all counts as "not blocked", so skipping still works)
    const blocked = () => !!ctx && ctx.state !== 'running';

    function updateHint() {
        if (hint) hint.textContent = blocked() && !askedUnlock ? 'Click anywhere for sound' : 'Click anywhere to skip';
    }

    // Once sound is allowed, play whatever the current stage would have played
    function catchUp() {
        updateHint();
        if (finished || !canPlay()) return;
        if (intro.classList.contains('show-nexus')) {
            if (!played.nexus) sounds.nexus();
        } else if (gifStartedAt) {
            const elapsed = performance.now() - gifStartedAt;
            if (!played.gif && elapsed < SHINE_START_MS) sounds.gif((GIF_LENGTH_MS - elapsed) / 1000);
            // Unlocked while the shine is on screen: bling now (if it's still to come, its timer plays it)
            if (!played.bling && elapsed >= SHINE_START_MS && elapsed < SHINE_END_MS) sounds.bling();
        }
    }

    // Start the audio straight away; it plays now if the browser allows it, otherwise after the first click
    initAudio();
    if (ctx) {
        ctx.onstatechange = catchUp;
        ctx.resume().catch(() => {});
    }
    updateHint();

    function later(fn, ms) {
        clearTimeout(timer);
        timer = setTimeout(fn, ms);
    }

    function cleanUp() {
        finished = true;
        root.classList.remove('intro-active', 'nexus-flying');
        intro.remove();
        if (ctx) setTimeout(() => ctx.close().catch(() => {}), 1500); // let the last sound ring out
    }

    function showNexus() {
        if (finished) return;
        intro.classList.add('show-nexus');
        sounds.nexus();
        later(flyToNavbar, NEXUS_IN_MS + NEXUS_HOLD_MS);
    }

    function flyToNavbar() {
        if (finished) return;
        if (!navLogo) return fadeOut();
        finished = true;

        // Where the logo is now
        const from = logo.getBoundingClientRect();

        // Where the navbar logo will be once the navbar has slid down.
        // The navbar is fixed at the top but held off-screen during the intro,
        // so offset by however far it currently sits from top: 0.
        const navRect = nav.getBoundingClientRect();
        const to = navLogo.getBoundingClientRect();
        const toTop = to.top - navRect.top;

        const dx = (to.left + to.width / 2) - (from.left + from.width / 2);
        const dy = (toTop + to.height / 2) - (from.top + from.height / 2);
        const scale = to.width / logo.offsetWidth;

        // Reveal the page (navbar slides down, hero plays its entrance) behind the flight
        root.classList.add('nexus-flying');
        intro.classList.add('is-flying');
        root.classList.remove('intro-active');

        logo.style.transform =
            `translate(${dx}px, ${dy}px) translate(-50%, -50%) scale(${scale})`;
        sounds.fly();

        // Landed: swap to the real navbar logo
        setTimeout(cleanUp, FLY_MS + 50);
    }

    // Skip: fade everything out at once
    function fadeOut() {
        if (finished) return;
        finished = true;
        clearTimeout(timer);
        clearTimeout(blingTimer);
        sounds.stop();
        intro.classList.add('is-leaving');
        setTimeout(cleanUp, FADE_MS);
    }

    // Load the GIF into a fresh copy so it always starts from the first frame
    fetch(gif.dataset.src)
        .then(r => { if (!r.ok) throw new Error(r.status); return r.blob(); })
        .then(blob => {
            gif.onload = () => {
                gifStartedAt = performance.now();
                sounds.gif(GIF_LENGTH_MS / 1000);
                blingTimer = setTimeout(() => sounds.bling(), SHINE_START_MS);
                later(showNexus, GIF_LENGTH_MS - NEXUS_EARLY_MS);
            };
            gif.src = URL.createObjectURL(blob);
        })
        .catch(cleanUp); // if the GIF can't load, just show the page

    // Click or press any key: the first one turns sound on if the browser was blocking it, otherwise skip
    function onInteract() {
        if (finished) return;
        if (blocked() && !askedUnlock) {
            askedUnlock = true;
            ctx.resume().then(catchUp).catch(() => {});
            updateHint();
            return;
        }
        fadeOut();
    }
    intro.addEventListener('click', onInteract);
    document.addEventListener('keydown', onInteract);
})();
