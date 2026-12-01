<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/** Kinds of lever, in the order the household could use them: from the most available to the most binding. */
enum LeverKind: string
{
    /** Pause the monthly savings and cut the wants. */
    case Budget = 'budget';
    /** Emergency savings: available at once, it is what they are for. */
    case Precaution = 'precaution';
    /** Euro funds of a life insurance: a partial withdrawal takes a few days. */
    case FondsEuros = 'fonds_euros';
    /** Shares: sold in a few days, at a value that varies. */
    case Actions = 'actions';
    /** Exotic assets: value and delay that vary. */
    case Exotique = 'exotique';
    /** Shares of paper real estate (SCPI, OPCI…): sold back within weeks or months, at a price that varies. */
    case RealEstateShares = 'real_estate_shares';
    /** A property other than the main residence: let out or sold, over several months. */
    case Property = 'property';
    /** The main residence: always the last resort. */
    case MainResidence = 'main_residence';
}
