<?php

declare(strict_types=1);

namespace Patrimeter\Application\Simulation;

use Patrimeter\Application\Form\GoalForm;
use Patrimeter\Domain\Money;
use Patrimeter\Domain\Simulation\Credit;
use Patrimeter\Domain\Simulation\CreditScenario;
use Patrimeter\Domain\Simulation\Purchase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Purchase entered on the Simulation › Crédit tab (body of a POST, never an address): the price and the down payment
 * in euros, the duration in months, the yearly rate and, optionally, the yearly change of the value in percent. The
 * amount to borrow follows from the first two. The name is only needed to save it. The fields are given back as typed
 * when one of them is wrong.
 */
final class CreditForm
{
    /**
     * @param array{prix: string, apport: string, duree: string, taux: string, valeur: string, nom: string} $values
     * @param array<string, TranslatableInterface>                                          $errors
     */
    private function __construct(
        public readonly ?Purchase $purchase,
        public readonly array $values,
        public readonly array $errors,
        /** Price less the down payment, when both are readable. */
        public readonly ?int $borrowed,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $locale = $request->getLocale();
        $values = [
            'prix' => trim($request->request->getString('prix')),
            'apport' => trim($request->request->getString('apport')),
            'duree' => trim($request->request->getString('duree')),
            'taux' => trim($request->request->getString('taux')),
            'valeur' => trim($request->request->getString('valeur')),
            'nom' => trim($request->request->getString('nom')),
        ];
        $price = self::cents($values['prix'], $locale);
        $downPayment = $values['apport'] === '' ? 0 : self::cents($values['apport'], $locale);
        $months = filter_var($values['duree'], FILTER_VALIDATE_INT);
        $rate = GoalForm::basisPoints($values['taux'], $locale);
        // A minus typed on a phone may be the typographic one, a plus is harmless.
        $change = $values['valeur'] === '' ? null : GoalForm::basisPoints(ltrim(str_replace("\u{2212}", '-', $values['valeur']), '+'), $locale);

        $errors = [];
        $least = Money::formatRounded(Credit::MIN_AMOUNT, $locale);
        if ($price === null || $price < Credit::MIN_AMOUNT || $price > Credit::MAX_AMOUNT) {
            $errors['prix'] = t('Indiquez un prix entre %min% et %max%.', ['%min%' => $least, '%max%' => Money::formatRounded(Credit::MAX_AMOUNT, $locale)]);
        } elseif ($downPayment === null || $downPayment < 0) {
            $errors['apport'] = t('Indiquez un apport en euros, ou laissez le champ vide.');
        } elseif ($price - $downPayment < Credit::MIN_AMOUNT) {
            $errors['apport'] = t('L\'apport doit laisser au moins %min% à emprunter.', ['%min%' => $least]);
        }
        if (!is_int($months) || $months < 1 || $months > Credit::MAX_MONTHS) {
            $errors['duree'] = t('Indiquez une durée de 1 à %max% mois.', ['%max%' => Credit::MAX_MONTHS]);
        }
        if ($rate === null || $rate < 0 || $rate > Credit::MAX_RATE) {
            $errors['taux'] = t('Indiquez un taux de 0 à %max% %.', ['%max%' => intdiv(Credit::MAX_RATE, 100)]);
        }
        if ($values['valeur'] !== '' && ($change === null || $change < Purchase::MIN_VALUE_CHANGE || $change > Purchase::MAX_VALUE_CHANGE)) {
            $errors['valeur'] = t('Indiquez une évolution de %min% à %max% % par an, ou laissez le champ vide.', ['%min%' => intdiv(Purchase::MIN_VALUE_CHANGE, 100), '%max%' => '+' . intdiv(Purchase::MAX_VALUE_CHANGE, 100)]);
        }
        $borrowed = $price !== null && $downPayment !== null ? $price - $downPayment : null;
        $purchase = $errors === [] && $price !== null && $downPayment !== null && is_int($months) && $rate !== null
            ? new Purchase($price, $downPayment, $months, $rate, $change)
            : null;

        return new self($purchase, $values, $errors, $borrowed);
    }

    /** The fields of a purchase, as the form shows them. */
    public static function of(Purchase $purchase, string $locale, string $name = ''): self
    {
        $credit = $purchase->credit;

        return new self($purchase, [
            'prix' => self::euros($purchase->price, $locale),
            'apport' => $purchase->downPayment === 0 ? '' : self::euros($purchase->downPayment, $locale),
            'duree' => (string) $credit->months,
            'taux' => self::percent($credit->rate, $locale),
            'valeur' => $purchase->valueChange === null ? '' : self::percent($purchase->valueChange, $locale),
            'nom' => $name,
        ], [], $credit->amount);
    }

    /** The purchase under its name, to be saved; null when a field or the name is wrong (see withNameChecked()). */
    public function scenario(int $id): ?CreditScenario
    {
        return $this->purchase === null || $this->errors !== [] ? null : new CreditScenario($id, $this->values['nom'], $this->purchase);
    }

    /** The same form, its name required: saving needs one. */
    public function withNameChecked(): self
    {
        $name = $this->values['nom'];
        if (preg_match(CreditScenario::NAME_PATTERN, $name) === 1) {
            return $this;
        }

        return new self($this->purchase, $this->values, $this->errors + ['nom' => t('Donnez un nom au scénario, de 60 caractères au plus.')], $this->borrowed);
    }

    private static function cents(string $input, string $locale): ?int
    {
        try {
            return Money::parse($input, $locale);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** Cents written as the field takes them: 290,000 → "2900", 290,050 → "2900,50" (or "2900.50"). */
    private static function euros(int $cents, string $locale): string
    {
        $rest = $cents % 100;

        return intdiv($cents, 100) . ($rest === 0 ? '' : ($locale === 'en' ? '.' : ',') . sprintf('%02d', $rest));
    }

    /** Basis points written as a percent: 350 → "3,5" (or "3.5"), −1,500 → "-15". */
    private static function percent(int $basisPoints, string $locale): string
    {
        $fraction = rtrim(sprintf('%02d', abs($basisPoints) % 100), '0');

        return ($basisPoints < 0 ? '-' : '') . intdiv(abs($basisPoints), 100) . ($fraction === '' ? '' : ($locale === 'en' ? '.' : ',') . $fraction);
    }
}
