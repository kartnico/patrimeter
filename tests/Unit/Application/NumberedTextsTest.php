<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Application;

use Patrimeter\Application\Form\NumberedTexts;
use PHPUnit\Framework\TestCase;

final class NumberedTextsTest extends TestCase
{
    public function testOnlyTheNumberedTextsAreKept(): void
    {
        self::assertSame([1 => 'Alex', 12 => ''], NumberedTexts::of([1 => ' Alex ', 12 => '  ', 'name' => 'Sam', 3 => ['Lou'], 4 => null]));
    }
}
