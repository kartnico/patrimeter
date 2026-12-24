<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * A table too wide for the screen scrolls in its own frame: the frame takes the keyboard focus, so that the arrows scroll
 * it, and bears the title of the table for a screen reader (WCAG 2.1.1). The browser audit only sees the pages it opens.
 */
final class ScrollingBlockTest extends TestCase
{
    public function testEveryScrollingTableIsReachedWithTheKeyboard(): void
    {
        $found = 0;
        foreach ((new Finder())->files()->in(__DIR__ . '/../../templates')->name('*.twig') as $file) {
            $template = $file->getContents();
            preg_match_all('/<div class="table-scroll"([^>]*)>/', $template, $frames);
            foreach ($frames[1] as $attributes) {
                ++$found;
                self::assertSame(1, preg_match('/^ tabindex="0" role="region" aria-labelledby="([^"]+)"$/', $attributes, $label), $file->getRelativePathname() . ' :' . $attributes);
                self::assertStringContainsString(' id="' . $label[1] . '"', $template, $file->getRelativePathname());
            }
        }
        self::assertGreaterThan(12, $found);
    }
}
