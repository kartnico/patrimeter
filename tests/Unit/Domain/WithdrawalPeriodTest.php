<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain;

use Patrimeter\Domain\WithdrawalPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Last day to go back on a contract made online, and last day to pay back. */
final class WithdrawalPeriodTest extends TestCase
{
    #[DataProvider('contracts')]
    public function testTheLastDay(string $contract, string $expected): void
    {
        self::assertSame($expected, WithdrawalPeriod::lastDay(new \DateTimeImmutable($contract, new \DateTimeZone('Europe/Paris')))->format('Y-m-d'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function contracts(): iterable
    {
        yield 'the day of the contract does not count' => ['2026-11-16 23:59', '2026-11-30'];
        yield 'a Saturday gives way to the Monday' => ['2026-11-14 08:00', '2026-11-30'];
        yield 'a Sunday too' => ['2026-11-15 08:00', '2026-11-30'];
        yield 'Christmas on a Friday, then the weekend' => ['2026-12-11 08:00', '2026-12-28'];
        yield 'New Year\'s Day on a Friday, then the weekend' => ['2026-12-18 08:00', '2027-01-04'];
        yield 'Easter Monday' => ['2027-03-15 08:00', '2027-03-30'];
        yield 'Ascension Day, a Thursday' => ['2027-04-22 08:00', '2027-05-07'];
        yield 'Whit Monday' => ['2027-05-03 08:00', '2027-05-18'];
        yield 'Easter Monday in April' => ['2028-04-03 08:00', '2028-04-18'];
        yield 'over the change to summer time' => ['2027-03-22 00:30', '2027-04-05'];
    }

    public function testTheSellerPaysBackWithinFourteenDaysWhateverTheDay(): void
    {
        self::assertSame('2026-11-29', WithdrawalPeriod::refundBy(new \DateTimeImmutable('2026-11-15 18:00'))->format('Y-m-d'));
    }
}
