/* =========================================================
   NEXUS · SC side: motion & effects (styles in council-fx.css)
   - stagger indexes (--i) for lists, rows, cards and chart bars
   - stat numbers count up
   - click ripple on buttons, tabs and nav items
   - cursor spotlight on cards, parallax on the banner
   - replays the detail panel / table rows when the selection or tab changes
   Loaded after council.js / committee.js so their click handlers run first.
   ========================================================= */
(function () {
    'use strict';

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const MAX_STAGGER = 14;
    const setIndex = (els) => els.forEach((el, i) => el.style.setProperty('--i', Math.min(i, MAX_STAGGER)));

    /* ---------- Count-up on stat numbers ---------- */
    const NUM = /\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d+(?:\.\d+)?/g;
    const easeOut = t => 1 - Math.pow(1 - t, 3);

    function countUp(node, delay) {
        const template = node.textContent;
        const parts = [];
        template.replace(NUM, (m) => {
            parts.push({
                target: parseFloat(m.replace(/,/g, '')),
                decimals: (m.split('.')[1] || '').length,
                commas: m.includes(','),
            });
            return m;
        });
        if (!parts.length || parts.every(p => p.target === 0)) return;

        const format = (p, v) => {
            const fixed = v.toFixed(p.decimals);
            if (!p.commas) return fixed;
            const [int, dec] = fixed.split('.');
            return int.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (dec ? '.' + dec : '');
        };
        const render = (t) => {
            let k = 0;
            node.textContent = template.replace(NUM, () => {
                const p = parts[k++];
                return format(p, p.target * t);
            });
        };

        render(0);
        const duration = 900;
        setTimeout(() => {
            const start = performance.now();
            const tick = (now) => {
                const t = Math.min(1, (now - start) / duration);
                render(easeOut(t));
                if (t < 1) requestAnimationFrame(tick);
                else node.textContent = template; // exact original text
            };
            requestAnimationFrame(tick);
        }, delay);
    }


    /* ---------- Click ripple (buttons and tabs; not the sidebar links, which just navigate) ---------- */
    document.addEventListener('pointerdown', (e) => {
        const host = e.target.closest('.sc-btn, .sc-tab');
        if (!host || host.disabled || host.getAttribute('aria-disabled') === 'true') return;

        const rect = host.getBoundingClientRect();
        const ripple = document.createElement('span');
        ripple.className = 'fx-ripple';
        ripple.style.left = (e.clientX - rect.left) + 'px';
        ripple.style.top = (e.clientY - rect.top) + 'px';
        ripple.style.setProperty('--rs', Math.ceil(Math.max(rect.width, rect.height) / 4));
        host.appendChild(ripple);
        ripple.addEventListener('animationend', () => ripple.remove());
    });

    /* ---------- Cursor spotlight + banner parallax ---------- */
    let frame = 0;
    let lastEvent = null;

    function onPointer() {
        frame = 0;
        const e = lastEvent;

        const card = e.target.closest && e.target.closest('.stat-card, .file-card, .section-card');
        if (card) {
            const r = card.getBoundingClientRect();
            card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
            card.style.setProperty('--my', (e.clientY - r.top) + 'px');
        }

        const banner = e.target.closest && e.target.closest('.sc-banner');
        const mark = document.querySelector('.sc-banner-mark');
        if (mark) {
            if (banner) {
                const r = banner.getBoundingClientRect();
                const x = (e.clientX - r.left) / r.width - 0.5;
                const y = (e.clientY - r.top) / r.height - 0.5;
                mark.style.setProperty('--px', (x * -24).toFixed(1) + 'px');
                mark.style.setProperty('--py', (y * -10).toFixed(1) + 'px');
            } else {
                mark.style.setProperty('--px', '0px');
                mark.style.setProperty('--py', '0px');
            }
        }
    }

    document.addEventListener('pointermove', (e) => {
        if (e.pointerType === 'touch') return;
        lastEvent = e;
        if (!frame) frame = requestAnimationFrame(onPointer);
    }, { passive: true });

    /* ---------- Replays ---------- */
    const replay = (el, cls) => {
        el.classList.remove(cls);
        void el.offsetWidth; // restart the animation
        el.classList.add(cls);
    };

    // Submissions tabs: rows that are still shown slide in again
    document.addEventListener('click', (e) => {
        const tab = e.target.closest('.sc-tab');
        if (!tab) return;
        const table = document.querySelector('.sub-table');
        if (!table) return;
        const visible = Array.from(table.tBodies[0].rows).filter(r => !r.hidden);
        setIndex(visible);
        visible.forEach(r => replay(r, 'fx-again'));
    });

    // Picking a submission / queue item: the detail panel animates in again
    function refreshDetail(row) {
        const grid = row.closest('.sub-grid, .review-grid');
        const body = grid && grid.querySelector('.detail-body');
        if (!body || body.hidden) return;
        setIndex(Array.from(body.querySelectorAll('.timeline li')));
        setIndex(Array.from(body.querySelectorAll('.fact-box > div, .detail-facts > div')));
        replay(body, 'fx-swap');
    }

    let lastRow = null;
    const pick = (row) => {
        if (!row || row === lastRow) return;
        lastRow = row;
        refreshDetail(row);
    };

    document.addEventListener('click', (e) => pick(e.target.closest('.sub-row, .queue-row')));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') pick(e.target.closest('.sub-row, .queue-row'));
    });

    /* ---------- Per page: runs on load and after council-nav.js swaps in a page ---------- */
    function initFx(e) {
        const soft = !!(e && e.detail && e.detail.soft); // a filter on the same page: no count-up again

        /* ---------- Stagger indexes ---------- */
        document.querySelectorAll('.file-grid, .section-cards').forEach(grid => setIndex(Array.from(grid.children)));
        document.querySelectorAll('.sc-table tbody').forEach(tb => setIndex(Array.from(tb.rows)));
        document.querySelectorAll('.activity-list, .line-list, .reason-list, .remark-list, .task-list')
            .forEach(list => setIndex(Array.from(list.children)));
        document.querySelectorAll('.month-chart, .year-chart').forEach(chart => {
            Array.from(chart.children).forEach((col, i) => {
                col.querySelectorAll('.vbar').forEach(bar => bar.style.setProperty('--i', i));
            });
        });

        if (!soft) document.querySelectorAll('.stat-value').forEach((value, i) => {
            value.childNodes.forEach(node => {
                if (node.nodeType === Node.TEXT_NODE && /\d/.test(node.textContent)) countUp(node, 200 + i * 60);
            });
        });

        // The first row is opened on load; remember it so clicking it again doesn't replay
        lastRow = document.querySelector('.sub-row.selected, .queue-row.selected');
    }

    initFx();
    document.addEventListener('sc:page', initFx);
})();
