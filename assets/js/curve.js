/*
 * Patrimeter — curve of the net worth (wealth page), drawn by the server (WealthCurveSvg): the cursor and the figures
 * read above the curve follow the mouse, the finger or the arrow keys; another period or another event of the projection
 * replaces the card without leaving the page. Progressive enhancement: without it, the links and the form load the page.
 */
'use strict';

/** Rank of the point closest to a position (points sorted by position). */
const closestPoint = (points, position) => {
    let best = 0;
    points.forEach(([at], index) => {
        if (Math.abs(at - position) <= Math.abs(points[best][0] - position)) {
            best = index;
        }
    });

    return best;
};

/** Address of the page for another month: same period, without the choices of the projection. */
const monthUrl = (href, month) => {
    const url = new URL(href);
    const period = url.searchParams.get('periode');
    url.search = '';
    url.hash = '';
    url.searchParams.set('mois', month);
    if (period !== null && period !== 'demain') {
        url.searchParams.set('periode', period);
    }

    return url.href;
};

{
    /** Positions of the server: ten-thousandths of the area of the data. */
    const RATIO = 10000;

    const start = (card) => {
        const data = card.querySelector('[data-curve-points]');
        const plot = card.querySelector('[data-curve-plot]');
        if (!data || !plot) {
            return;
        }
        const { past, points } = JSON.parse(data.textContent);
        const date = card.querySelector('[data-curve-date]');
        const open = card.querySelector('[data-curve-open]');
        const figures = {
            past: card.querySelector('[data-curve-figures="past"]'),
            future: card.querySelector('[data-curve-figures="future"]'),
        };
        const drawings = [...plot.querySelectorAll('svg[data-frame]')].map((svg) => {
            const [left, right, top, bottom] = svg.dataset.frame.split(' ').map(Number);
            const width = Number(svg.getAttribute('viewBox').split(' ')[2]);

            return { svg, width, left, right, top, bottom, cursor: svg.querySelector('.curve-cursor') };
        });
        const today = past - 1;
        const months = points.slice(0, past).map((point) => point[4]);
        // A click keeps the reading where it is, to go up to the link; coming back on the curve frees it.
        let kept = false;

        // The keyboard and the screen readers move the cursor with a slider, laid over the curve and invisible.
        const slider = document.createElement('input');
        slider.type = 'range';
        slider.className = 'curve-slider';
        slider.min = '0';
        slider.max = String(points.length - 1);
        slider.setAttribute('aria-label', plot.dataset.label);
        plot.append(slider);

        const read = (index) => {
            const [at, label, amounts, heights] = points[index];
            const future = index >= past;
            date.textContent = label;
            if (figures.future) {
                figures.past.hidden = future;
                figures.future.hidden = !future;
            }
            const list = future ? figures.future : figures.past;
            const names = [...list.querySelectorAll('dt')].map((name) => name.textContent.trim());
            list.querySelectorAll('dd').forEach((amount, rank) => {
                amount.textContent = amounts[rank];
            });
            open.hidden = future || index === today;
            if (!open.hidden) {
                open.href = monthUrl(window.location.href, months[index]);
            }
            slider.value = String(index);
            slider.setAttribute(
                'aria-valuetext',
                [label, ...names.map((name, rank) => `${name} ${amounts[rank]}`)].join(', '),
            );
            for (const { left, right, top, bottom, cursor } of drawings) {
                const x = String(left + ((right - left) * at) / RATIO);
                cursor.classList.toggle('is-future', future);
                const line = cursor.querySelector('line');
                line.setAttribute('x1', x);
                line.setAttribute('x2', x);
                cursor.querySelectorAll('circle').forEach((dot, rank) => {
                    dot.setAttribute('cx', x);
                    dot.setAttribute('cy', String(bottom - ((bottom - top) * heights[rank]) / RATIO));
                });
            }
        };

        const follow = (event) => {
            // The drawing made for this screen: the other one has no size.
            const drawing = drawings.find(({ svg }) => svg.getBoundingClientRect().width > 0);
            if (!drawing) {
                return;
            }
            const box = drawing.svg.getBoundingClientRect();
            const x = ((event.clientX - box.left) / box.width) * drawing.width;
            read(closestPoint(points, ((x - drawing.left) / (drawing.right - drawing.left)) * RATIO));
        };
        plot.addEventListener('pointerenter', () => {
            kept = false;
        });
        plot.addEventListener('pointermove', (event) => {
            if (!kept || event.buttons > 0) {
                follow(event);
            }
        });
        plot.addEventListener('pointerdown', (event) => {
            kept = true;
            follow(event);
        });
        // The finger was scrolling the page, not reading.
        plot.addEventListener('pointercancel', () => {
            kept = false;
            read(today);
        });
        plot.addEventListener('pointerleave', (event) => {
            // A finger lifted leaves what it read; the mouse gone, back to the month of the page.
            if (!kept && event.pointerType === 'mouse') {
                read(today);
            }
        });
        slider.addEventListener('input', () => {
            kept = true;
            read(Number(slider.value));
        });
        slider.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !open.hidden) {
                window.location.assign(open.href);
            }
        });
        read(today);

        const events = card.querySelector('[data-curve-events]');
        if (events) {
            events.querySelector('button').hidden = true;
        }
    };

    /** Replaces the card with the one of another address of the page; goes there if anything is unexpected. */
    const load = async (href) => {
        const card = document.querySelector('[data-curve]');
        card.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(href, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
            const next =
                response.ok && !response.redirected
                    ? new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-curve]')
                    : null;
            if (!next) {
                window.location.assign(href);
                return;
            }
            // The focus stays on the control just used, in the new card.
            const used = document.activeElement?.closest?.('[data-curve] :is(a, input)');
            const same =
                used?.name === 'avec[]'
                    ? `input[name="avec[]"][value="${used.value}"]`
                    : '.segmented a[aria-current="true"]';
            card.replaceWith(document.adoptNode(next));
            window.history.replaceState(null, '', href);
            start(next);
            if (used) {
                next.querySelector(same)?.focus({ preventScroll: true });
            }
        } catch {
            window.location.assign(href);
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        const card = document.querySelector('[data-curve]');
        if (!card) {
            return;
        }
        start(card);
        document.addEventListener('click', (event) => {
            const link = event.target.closest?.('[data-curve] .segmented a');
            if (link && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
                event.preventDefault();
                void load(link.href);
            }
        });
        document.addEventListener('change', (event) => {
            const form = event.target.closest?.('[data-curve-events]');
            if (form) {
                const url = new URL(form.action);
                url.search = new URLSearchParams(new FormData(form)).toString();
                void load(url.href);
            }
        });
    });
}
