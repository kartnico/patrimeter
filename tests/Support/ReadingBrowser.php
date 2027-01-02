<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Response;

/**
 * Browser of the functional tests: its pages read as a person reads them, for whom a no-break space before « ; », « : » or
 * « · » is a space like any other (Translation\FrenchSpacing). The response itself keeps them.
 */
final class ReadingBrowser extends KernelBrowser
{
    #[\Override]
    protected function filterResponse(object $response): Response
    {
        $page = parent::filterResponse($response);

        return new Response(self::plain($page->getContent()), $page->getStatusCode(), $page->getHeaders());
    }

    /** The same text, with ordinary spaces around the French punctuation; amounts and percentages keep theirs. */
    public static function plain(string $text): string
    {
        return preg_replace('/(?:[\x{A0}\x{202F}]|&nbsp;)(?=[;:!?»·])|(?<=«)\x{A0}/u', ' ', $text) ?? $text;
    }
}
