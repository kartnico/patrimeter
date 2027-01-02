<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Translation;

use Patrimeter\Translation\FrenchSpacing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Formatter\MessageFormatter;

/** The pages themselves are read by PageSnapshotTest: none lets a line start with a punctuation mark. */
final class FrenchSpacingTest extends TestCase
{
    /** @return iterable<string, array{string, string}> text of the code, text of the page */
    public static function texts(): iterable
    {
        yield 'colon and semicolon' => ['Le mot de passe doit : faire 12 caractères ; être imprévisible.', "Le mot de passe doit\u{A0}: faire 12 caractères\u{202F}; être imprévisible."];
        yield 'quotation marks' => ['Robustesse « Moyenne » au moins', "Robustesse «\u{A0}Moyenne\u{A0}» au moins"];
        yield 'question and exclamation' => ['Et demain ? Bravo !', "Et demain\u{202F}? Bravo\u{202F}!"];
        yield 'percentage' => ['Au-delà de 35 % des revenus', "Au-delà de 35\u{A0}% des revenus"];
        yield 'nothing to hold together' => ['Patrimeter © 2026 · version 4, à 12:00', 'Patrimeter © 2026 · version 4, à 12:00'];
    }

    #[DataProvider('texts')]
    public function testAFrenchLineNeverStartsWithAPunctuationMark(string $text, string $page): void
    {
        $spacing = new FrenchSpacing(new MessageFormatter());

        self::assertSame($page, $spacing->format($text, 'fr'));
        self::assertSame($text, $spacing->format($text, 'en'), 'the other languages have no such space');
        self::assertSame($text, FrenchSpacing::plain($page), 'the subject of an e-mail');
    }

    public function testTheParametersAreFilledInAndTheWordsOfTheUserStay(): void
    {
        $spacing = new FrenchSpacing(new MessageFormatter());

        self::assertSame("version 4 · «\u{A0}Loisirs ; sorties ?\u{A0}»\u{A0}: 20\u{A0}%", $spacing->format('version %version% · « %name% » : %share% %', 'fr', ['%version%' => '4', '%name%' => 'Loisirs ; sorties ?', '%share%' => '20']));
        self::assertSame("2 mois\u{A0}: bravo", $spacing->format('un mois : bravo|%count% mois : bravo', 'fr', ['%count%' => 2]));
    }
}
