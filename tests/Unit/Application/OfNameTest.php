<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Application;

use Patrimeter\Application\OfName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\Translator;

final class OfNameTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'a consonant' => ['Camille', 'de Camille'];
        yield 'a vowel' => ['Emma', 'd’Emma'];
        yield 'in lower case' => ['alex', 'd’alex'];
        yield 'with an accent' => ['Élodie', 'd’Élodie'];
        yield 'a ligature' => ['Œdipe', 'd’Œdipe'];
        yield 'a silent h' => ['Hélène', 'd’Hélène'];
        yield 'a silent h, without its accent' => ['Helene', 'd’Helene'];
        yield 'another silent h' => ['Hugo', 'd’Hugo'];
        yield 'an h that is pronounced' => ['Hamza', 'de Hamza'];
        yield 'y before a consonant' => ['Yves', 'd’Yves'];
        yield 'y before a vowel' => ['Yaël', 'de Yaël'];
        yield 'a word of the user' => ['Papa', 'de Papa'];
    }

    #[DataProvider('names')]
    public function testFrenchElidesBeforeAVowelOrASilentH(string $name, string $expected): void
    {
        self::assertSame($expected, (new OfName($name))->trans(new Translator('fr')));
        self::assertSame($name, (new OfName($name))->trans(new Translator('en')), 'the English sentence places it');
    }

    /** As a parameter, it takes the language of the page that shows the message, even kept in the session until then. */
    public function testFollowsTheLanguageOfTheSentence(): void
    {
        $message = unserialize(serialize(new TranslatableMessage('Revenus %of_name%', ['%of_name%' => new OfName('Emma')])));
        self::assertInstanceOf(TranslatableMessage::class, $message);

        self::assertSame('Revenus d’Emma', $message->trans(new Translator('en'), 'fr'));
        self::assertSame('Revenus Emma', $message->trans(new Translator('fr'), 'en'));
    }
}
