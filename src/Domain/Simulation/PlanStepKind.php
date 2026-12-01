<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/** Kinds of plan step, in the order they usually come. */
enum PlanStepKind: string
{
    /** First month: pause the savings and cut the wants, as the scenario says. */
    case Adjust = 'adjust';
    /** Nothing to make up: the incomes cover the spending every month. */
    case NoShortfall = 'no_shortfall';
    /** First month with a shortfall: draw on the emergency savings. */
    case DrawPrecaution = 'draw_precaution';
    /** Emergency savings used up: partial withdrawals from the euro funds. */
    case DrawFondsEuros = 'draw_fonds_euros';
    /** Euro funds used up: sell part of the investments. */
    case SellInvestments = 'sell_investments';
    /** Three months before the financial reserves run out: sell back shares of paper real estate. */
    case SellRealEstateShares = 'sell_real_estate_shares';
    /** Six months before the financial reserves run out: let out or sell a property other than the main residence. */
    case Property = 'property';
    /** The other properties would not be enough: the main residence, as a last resort. */
    case MainResidence = 'main_residence';
    /** Even then, part of the shortfall would remain. */
    case Uncovered = 'uncovered';
    /** The periods are over and the incomes cover the spending again: rebuild the emergency savings first. */
    case Rebuild = 'rebuild';
}
