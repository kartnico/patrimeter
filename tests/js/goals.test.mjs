// Curve of a goal (assets/js/goals.js): its datasets (styles that tell the lines apart without colour, amounts in euros,
// point of the current month), and Chart.js asked for only when the details of a goal are opened.
import { afterEach, beforeAll, beforeEach, describe, expect, test, vi } from 'vitest';

let goals;

beforeAll(async () => {
    await import('../../assets/js/goals.js');
    goals = window.PatrimeterGoals;
});

const data = {
    actual: [600000, 620000, 640000, null, null],
    plan: [600000, null, null, null, 1200000],
    projection: [null, null, 640000, null, 700000],
    target: [1200000, 1200000, 1200000, 1200000, 1200000],
    names: { actual: 'Réalisé', plan: 'Trajectoire prévue', projection: 'Au rythme actuel', target: 'Cible' },
};
const colors = { primary: '#2f6f5e', muted: '#5d6862', text: '#1d2420', surface: '#ffffff', area: 'gradient' };

describe('goal chart', () => {
    test('four lines told apart by their style, amounts in euros', () => {
        const [actual, plan, projection, target] = goals.goalDatasets(data, colors);
        expect(actual.data).toEqual([6000, 6200, 6400, null, null]);
        expect(actual.borderDash).toBeUndefined();
        expect(actual.fill).toBe('start');
        expect(plan.borderDash).toEqual([6, 5]);
        expect(plan.spanGaps).toBe(true);
        expect(projection.borderDash).toEqual([2, 5]);
        expect(target.borderWidth).toBe(1);
        expect(target.data[0]).toBe(12000);
    });

    test('only the current month and the end of the projection get a point', () => {
        const [actual, , projection] = goals.goalDatasets(data, colors);
        expect(actual.pointRadius).toEqual([0, 0, 5, 0, 0]);
        expect(projection.pointRadius).toEqual([0, 0, 0, 0, 4]);
    });

    test('colours with transparency', () => {
        expect(goals.withAlpha('#2f6f5e', 0.5)).toBe('rgba(47, 111, 94, 0.5)');
        expect(goals.withAlpha('rgb(1, 2, 3)', 0.5)).toBe('rgb(1, 2, 3)');
    });
});

describe('details of a goal', () => {
    const chart = { locale: 'fr', labels: [], years: [], months: [], ...data };
    const requested = () => [...document.querySelectorAll('script[src="/chart.js"]')];
    const open = (details, opened = true) => {
        details.open = opened;
        details.dispatchEvent(new Event('toggle'));
    };
    const answered = async (type) => {
        requested().at(-1).dispatchEvent(new Event(type));
        await Promise.resolve();
        await Promise.resolve();
    };
    let destroyed;

    beforeEach(() => {
        destroyed = vi.fn();
        window.matchMedia = () => ({ matches: true });
        window.Chart = vi.fn(function Chart() {
            this.destroy = destroyed;
        });
        document.head.innerHTML = '<script data-chart-library="/chart.js"></script>';
        document.body.innerHTML = '<details data-goal-details><canvas></canvas></details>'.repeat(2);
        document.querySelectorAll('canvas').forEach((canvas) => {
            canvas.dataset.goalChart = JSON.stringify(chart);
        });
        document.dispatchEvent(new Event('DOMContentLoaded'));
    });

    afterEach(() => {
        delete window.Chart;
        delete window.matchMedia;
    });

    test('Chart.js comes with the first details opened, once, and draws each curve once', async () => {
        const [first, second] = document.querySelectorAll('details');
        expect(requested()).toHaveLength(0);

        // A failure is not final: the next opening asks again.
        open(first);
        expect(requested()).toHaveLength(1);
        await answered('error');
        expect(window.Chart).not.toHaveBeenCalled();
        open(first, false);
        open(first);
        expect(requested()).toHaveLength(2);
        await answered('load');
        expect(window.Chart).toHaveBeenCalledTimes(1);
        expect(window.Chart.mock.calls[0][0]).toBe(first.querySelector('canvas'));

        open(first, false);
        open(first);
        open(second);
        await Promise.resolve();
        await Promise.resolve();
        expect(requested()).toHaveLength(2);
        expect(window.Chart).toHaveBeenCalledTimes(2);

        // The theme changes: only the curves already drawn are drawn again.
        document.dispatchEvent(new Event('patrimeter:themechange'));
        expect(destroyed).toHaveBeenCalledTimes(2);
        expect(window.Chart).toHaveBeenCalledTimes(4);
    });
});
