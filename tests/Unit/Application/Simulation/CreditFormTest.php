<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Application\Simulation;

use Patrimeter\Application\Simulation\CreditForm;
use Patrimeter\Domain\Simulation\Purchase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Purchase of the Crédit tab as its form carries it: price and down payment in euros, duration in months, yearly rate
 * and change of value in percent.
 */
final class CreditFormTest extends TestCase
{
    public function testTheFieldsAreReadInTheLanguageOfThePage(): void
    {
        $french = CreditForm::fromRequest(self::request('fr', ['prix' => '32 500,50', 'apport' => '5 000', 'duree' => '48', 'taux' => '4,95', 'valeur' => '−15,5']));
        self::assertEquals(new Purchase(32_500_50, 5_000_00, 48, 495, -1_550), $french->purchase);
        self::assertSame(27_500_50, $french->borrowed);
        self::assertSame([], $french->errors);

        $english = CreditForm::fromRequest(self::request('en', ['prix' => '32,500.50', 'apport' => '', 'duree' => '48', 'taux' => '4.95', 'valeur' => '+2']));
        self::assertEquals(new Purchase(32_500_50, 0, 48, 495, 200), $english->purchase, 'no down payment, a value that grows');
        self::assertNull(CreditForm::fromRequest(self::request('en', ['prix' => '900', 'duree' => '12', 'taux' => '5']))->purchase?->valueChange, 'no change of value: not counted');
    }

    /** A wrong field is pointed out, and every field is given back as it was typed. */
    public function testAWrongFieldIsGivenBackAsTyped(): void
    {
        $form = CreditForm::fromRequest(self::request('fr', ['prix' => 'beaucoup', 'apport' => '10', 'duree' => '12', 'taux' => '-1', 'valeur' => '-60']));

        self::assertNull($form->purchase);
        self::assertNull($form->borrowed);
        self::assertSame(['prix', 'taux', 'valeur'], array_keys($form->errors));
        self::assertSame(['prix' => 'beaucoup', 'apport' => '10', 'duree' => '12', 'taux' => '-1', 'valeur' => '-60', 'nom' => ''], $form->values);
    }

    /** The down payment must leave something to borrow: at least €100. */
    public function testTheDownPaymentLeavesSomethingToBorrow(): void
    {
        self::assertSame(['apport'], array_keys(CreditForm::fromRequest(self::request('fr', ['prix' => '1 000', 'apport' => '950', 'duree' => '12', 'taux' => '5']))->errors));
        self::assertSame(['apport'], array_keys(CreditForm::fromRequest(self::request('fr', ['prix' => '1 000', 'apport' => 'beaucoup', 'duree' => '12', 'taux' => '5']))->errors));
        $form = CreditForm::fromRequest(self::request('fr', ['prix' => '1 000', 'apport' => '1 200', 'duree' => '12', 'taux' => '5']));
        self::assertSame(-200_00, $form->borrowed, 'shown as "—"');
        self::assertSame(100_00, CreditForm::fromRequest(self::request('fr', ['prix' => '1 000', 'apport' => '900', 'duree' => '12', 'taux' => '5']))->purchase?->credit->amount);
    }

    /** The fields of a purchase, ready to be changed: euros without useless cents, rates without useless zeros. */
    public function testTheFieldsOfAPurchase(): void
    {
        self::assertSame(['prix' => '300000', 'apport' => '', 'duree' => '240', 'taux' => '3,5', 'valeur' => '0', 'nom' => ''], CreditForm::of(new Purchase(300_000_00, 0, 240, 350, 0), 'fr')->values);
        self::assertSame(['prix' => '34500', 'apport' => '4500', 'duree' => '60', 'taux' => '6', 'valeur' => '-15', 'nom' => 'Voiture'], CreditForm::of(new Purchase(34_500_00, 4_500_00, 60, 600, -1_500), 'en', 'Voiture')->values);
        $appliances = CreditForm::of(new Purchase(2_900_50, 100_05, 24, 25), 'en');
        self::assertSame(['2900.50', '100.05', '0.25', ''], [$appliances->values['prix'], $appliances->values['apport'], $appliances->values['taux'], $appliances->values['valeur']]);
        self::assertSame('2900,50', CreditForm::of(new Purchase(2_900_50, 0, 24, 25), 'fr')->values['prix']);
        self::assertSame(2_800_45, $appliances->borrowed);
    }

    /** Saving needs a name: 60 characters at most, without control characters. */
    public function testSavingNeedsAName(): void
    {
        $fields = ['prix' => '24 000', 'duree' => '48', 'taux' => '5'];
        $named = CreditForm::fromRequest(self::request('fr', $fields + ['nom' => ' Voiture de Sam ']))->withNameChecked();
        self::assertSame('Voiture de Sam', $named->scenario(3)?->name);
        self::assertSame(3, $named->scenario(3)->id);
        foreach (['', str_repeat('a', 61), "Voiture\u{0007}"] as $name) {
            $form = CreditForm::fromRequest(self::request('fr', $fields + ['nom' => $name]))->withNameChecked();
            self::assertSame(['nom'], array_keys($form->errors), $name);
            self::assertNotNull($form->purchase, 'the results are still shown');
            self::assertNull($form->scenario(0));
        }
        self::assertNull(CreditForm::fromRequest(self::request('fr', ['prix' => '50'] + $fields + ['nom' => 'Petit']))->withNameChecked()->scenario(0), 'a wrong field');
    }

    /** @param array<string, string> $fields */
    private static function request(string $locale, array $fields): Request
    {
        $request = new Request(request: $fields);
        $request->setLocale($locale);

        return $request;
    }
}
