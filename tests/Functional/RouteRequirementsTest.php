<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Requirements of the routes. Symfony tests each one in a lookbehind when it compiles the routes
 * (StaticPrefixCollection), and PCRE2 10.43 or later (PHP 8.5 on Debian 13) refuses a bounded one longer than 255
 * characters with a message Symfony does not expect: a PHP warning on every cache warm-up, in the output of the
 * installation and of each update. A requirement bounds a length from below only, or within 255; a longer upper bound
 * is checked by the controller (WebAuthnController::CREDENTIAL_MAX).
 */
final class RouteRequirementsTest extends KernelTestCase
{
    /** Regression (3.10.0): "{16,1400}" for the passkeys warned "branch too long in variable-length lookbehind". */
    public function testNoRequirementBoundsALengthAbove255(): void
    {
        self::bootKernel();
        $tooLong = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            foreach (array_keys($route->getRequirements()) as $parameter) {
                $pattern = (string) $route->getRequirement((string) $parameter);
                preg_match_all('/\{\d*,(\d+)\}/', $pattern, $bounds);
                foreach ($bounds[1] as $bound) {
                    if ((int) $bound > 255) {
                        $tooLong[] = "$name: $parameter $pattern";
                    }
                }
            }
        }

        self::assertSame([], $tooLong);
    }
}
