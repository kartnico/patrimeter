// Datasets of the chart of the net worth while a credit runs (assets/js/credit.js): lines told apart by their style,
// amounts in euros, the gap between the two net worths shaded, the lines the legend does not light up faded.
import { beforeAll, describe, expect, test } from 'vitest';

let credit;

beforeAll(async () => {
    await import('../../assets/js/credit.js');
    credit = window.PatrimeterCredit;
});

const data = {
    wealth: [1350000, 1350000, 1300000],
    without: [1350000, 1350000, 1420000],
    owed: [null, 3450000, 2800000],
    value: null,
    names: { wealth: 'Avec', without: 'Sans', owed: 'Reste', value: 'Valeur' },
};
const colors = { wealth: '#2f6f5e', without: '#5d6862', owed: '#a55a14', value: '#3c537c', cost: 'cost', gain: 'gain' };

describe('credit chart', () => {
    test('three lines without a value, told apart by their style, amounts in euros', () => {
        const [wealth, without, owed, ...rest] = credit.creditDatasets(data, colors);
        expect(rest).toEqual([]);
        expect(wealth.data).toEqual([13500, 13500, 13000]);
        expect(wealth.borderDash).toEqual([]);
        expect(wealth.fill).toEqual({ target: 1, above: 'gain', below: 'cost' });
        expect(without.borderDash).toEqual([2, 5]);
        expect(owed.data).toEqual([null, 34500, 28000]);
        expect(owed.borderColor).toBe('#a55a14');
    });

    test('a fourth line for the value of the thing', () => {
        const datasets = credit.creditDatasets({ ...data, value: [null, 3450000, 2930000] }, colors);
        expect(datasets.map((dataset) => dataset.key)).toEqual(['wealth', 'without', 'owed', 'value']);
        expect(datasets[3].borderDash).toEqual([12, 4, 2, 4]);
    });

    test('the lines the legend does not light up fade, and come back', () => {
        const datasets = credit.light(credit.creditDatasets(data, colors), ['owed']);
        expect(datasets[2].borderColor).toBe('#a55a14');
        expect(datasets[0].borderColor).toBe('rgba(47, 111, 94, 0.25)');
        expect(credit.light(datasets, [])[0].borderColor).toBe('#2f6f5e');
    });
});
