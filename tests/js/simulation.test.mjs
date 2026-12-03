// Sliders of the Simulation page (assets/js/simulation.js): values said in the language of the page, one request
// once the slider stops, a second period that stays within the 36 months.
import { afterEach, beforeAll, describe, expect, test, vi } from 'vitest';

let simulation;

beforeAll(async () => {
    await import('../../assets/js/simulation.js');
    simulation = window.PatrimeterSimulation;
});

afterEach(() => {
    vi.useRealTimers();
});

const labels = { months: '%months% mois|%months% mois', none: 'aucune' };
const english = { months: '%months% month|%months% months', none: 'none' };

describe('slider values', () => {
    test('long term: rates, years and a saving a month', () => {
        const longTerm = { years: '%years% ans', perMonth: '%amount% / mois' };
        expect(simulation.formatValue('rate', '2.5', longTerm, 'fr')).toMatch(/^2,5\s%$/u);
        expect(simulation.formatValue('rate', '-1', longTerm, 'en')).toBe('-1.0%');
        expect(simulation.formatValue('years', '30', longTerm, 'fr')).toBe('30 ans');
        const perMonth = { perMonth: '%amount% / month' };
        expect(simulation.formatValue('saving', '1400', perMonth, 'en')).toBe('€1,400 / month');
    });

    test('amounts in whole euros, in the language of the page', () => {
        // French spaces (thousands, before the symbol) are no-break ones, as the ICU data has them.
        expect(simulation.formatValue('revenu', '4200', labels, 'fr')).toMatch(/^4\s200\s€$/u);
        expect(simulation.formatValue('ensuite', '2600', labels, 'en')).toBe('€2,600');
    });

    test('months, and no second period at zero', () => {
        expect(simulation.formatValue('duree', '18', labels, 'fr')).toBe('18 mois');
        expect(simulation.formatValue('duree2', '0', labels, 'fr')).toBe('aucune');
        expect(simulation.formatValue('duree', '1', english, 'en')).toBe('1 month');
        expect(simulation.formatValue('duree', '6', english, 'en')).toBe('6 months');
    });

    test('the cut of the wants as a percentage', () => {
        expect(simulation.formatValue('envies', '30', labels, 'fr')).toMatch(/^30\s%$/u);
        expect(simulation.formatValue('envies', '30', labels, 'en')).toBe('30%');
    });
});

describe('requests while the slider moves', () => {
    test('one call once the moves have stopped', () => {
        vi.useFakeTimers();
        const calls = [];
        const later = simulation.debounce((value) => calls.push(value), 250);
        later(1);
        later(2);
        vi.advanceTimersByTime(200);
        later(3);
        expect(calls).toEqual([]);
        vi.advanceTimersByTime(250);
        expect(calls).toEqual([3]);
    });

    test('the second period gets the months the first one leaves', () => {
        expect(simulation.secondPeriodMax('18')).toBe(18);
        expect(simulation.secondPeriodMax(36)).toBe(0);
    });
});
