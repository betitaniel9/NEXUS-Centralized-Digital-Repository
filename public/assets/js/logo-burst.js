// Landing hero logos (CICS + Student Council): clicking one spins it and bursts confetti from it,
// with a few mini copies of the same logo popping out among the pieces.
// The hover tilt / float stay in landing_index.css; this only adds the click.
(function () {
    'use strict';

    const logos = document.querySelectorAll('.hero-logos img');
    if (!logos.length || !document.body.animate) return;

    const reduce = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Landing palette: gold, teal, light blue, green, white, deep navy
    const COLORS = ['#f6b434', '#ffc451', '#1d5f80', '#7cc8e6', '#1f7a5a', '#4fd1a5', '#ffffff', '#0e4a66'];
    const PIECES = 34;      // confetti pieces per click
    const MINI_LOGOS = 5;   // tiny copies of the clicked logo

    // One fixed layer for all the pieces, above everything, never catching clicks
    let layer = null;
    function getLayer() {
        if (!layer) {
            layer = document.createElement('div');
            layer.setAttribute('aria-hidden', 'true');
            layer.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:9999;overflow:hidden;';
            document.body.appendChild(layer);
        }
        return layer;
    }

    const rand = (min, max) => min + Math.random() * (max - min);

    function launch(el, x, y, distance, duration, spin) {
        getLayer().appendChild(el);
        const angle = rand(0, Math.PI * 2);
        const dx = Math.cos(angle) * distance;
        const dy = Math.sin(angle) * distance - rand(40, 110); // mostly upwards first
        const fall = rand(160, 260);                           // then gravity pulls it down

        const anim = el.animate([
            { transform: `translate(${x}px, ${y}px) rotate(0deg) scale(0.4)`, opacity: 1 },
            { transform: `translate(${x + dx * 0.85}px, ${y + dy * 0.85}px) rotate(${spin * 0.5}deg) scale(1)`, opacity: 1, offset: 0.35 },
            { transform: `translate(${x + dx}px, ${y + dy + fall}px) rotate(${spin}deg) scale(0.9)`, opacity: 0 }
        ], { duration, easing: 'cubic-bezier(0.2, 0.7, 0.3, 1)', fill: 'forwards' });

        anim.onfinish = () => el.remove();
    }

    function burst(logo) {
        const r = logo.getBoundingClientRect();
        const cx = r.left + r.width / 2;
        const cy = r.top + r.height / 2;

        for (let i = 0; i < PIECES; i++) {
            const piece = document.createElement('span');
            const w = rand(6, 11), h = Math.random() < 0.5 ? w : w * rand(0.35, 0.6); // squares and strips
            piece.style.cssText =
                `position:absolute;left:0;top:0;width:${w}px;height:${h}px;margin:${-h / 2}px 0 0 ${-w / 2}px;` +
                `background:${COLORS[i % COLORS.length]};border-radius:${Math.random() < 0.3 ? '50%' : '2px'};` +
                'box-shadow:0 1px 2px rgba(0,0,0,.15);';
            launch(piece, cx, cy, rand(70, 190), rand(900, 1400), rand(-540, 540));
        }

        // "Logo popping like confetti": small copies of the clicked logo fly out too
        for (let i = 0; i < MINI_LOGOS; i++) {
            const mini = document.createElement('img');
            const size = rand(16, 24);
            mini.src = logo.currentSrc || logo.src;
            mini.alt = '';
            mini.style.cssText =
                `position:absolute;left:0;top:0;width:${size}px;height:${size}px;margin:${-size / 2}px 0 0 ${-size / 2}px;` +
                'object-fit:contain;filter:drop-shadow(0 2px 4px rgba(0,0,0,.3));';
            launch(mini, cx, cy, rand(90, 170), rand(1100, 1500), rand(-360, 360));
        }
    }

    function spin(logo) {
        // Uses `transform`, so it adds to the CSS hover rotate/scale and the floating translate
        if (logo._spin) logo._spin.cancel(); // clicked again mid-spin: start over
        logo._spin = logo.animate([
            { transform: 'rotate(0deg) scale(1)' },
            { transform: 'rotate(-25deg) scale(0.85)', offset: 0.12 },  // little wind-up squash
            { transform: 'rotate(560deg) scale(1.25)', offset: 0.7 },
            { transform: 'rotate(740deg) scale(0.95)', offset: 0.88 },
            { transform: 'rotate(720deg) scale(1)' }                     // lands upright with a small bounce
        ], { duration: 1100, easing: 'cubic-bezier(0.3, 0.7, 0.3, 1)' });
    }

    logos.forEach((logo) => {
        logo.style.cursor = 'pointer';
        logo.addEventListener('click', () => {
            if (reduce()) return;
            spin(logo);
            burst(logo);
        });
    });
})();
