<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Domain\Money;
use Patrimeter\Http\PublicUrl;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/** Payment page of Stripe (Checkout), where a subscription starts. */
final class PaymentPage
{
    /** Tax category of the access, which Stripe asks for to work out the VAT: software online, for personal use. */
    private const string TAX_CODE = 'txcd_10103000';

    public function __construct(
        private readonly StripeClient $stripe,
        private readonly SubscriptionMode $mode,
        private readonly PublicUrl $urls,
        private readonly TranslatorInterface $translator,
    ) {}

    /**
     * Opens a page to subscribe for this period, at its price of the day.
     *
     * @param array<string, string> $buyer who pays: customer, or customer_email, and client_reference_id
     *
     * @return array{id: string, address: string}
     *
     * @throws StripeFailure
     */
    public function open(Period $period, string $locale, array $buyer = [], int $trialDays = 0): array
    {
        $back = $this->urls->generate('app_subscription_return');
        $price = $this->mode->price($period) ?? throw new \InvalidArgumentException('Period not on sale.');
        $managed = $this->mode->isManaged();
        $page = $this->stripe->request('POST', 'checkout/sessions', $buyer + [
            'mode' => 'subscription',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $price,
                    'recurring' => ['interval' => $period->value],
                    'product_data' => ['name' => 'Patrimeter'] + ($managed ? ['tax_code' => self::TAX_CODE] : []),
                    // The price announced is the one paid: Stripe takes the VAT from it instead of adding it.
                ] + ($managed ? ['tax_behavior' => 'inclusive'] : []),
            ]],
            'locale' => $locale === 'en' ? 'en' : 'fr',
            'success_url' => $back,
            'cancel_url' => $back,
            // Always said: an account of Stripe may have it on by default.
            'managed_payments' => ['enabled' => $managed ? 'true' : 'false'],
            // Stripe allows no sentence of ours on its own page: the button that leads there already says it.
        ] + ($managed ? [] : ['custom_text' => ['submit' => ['message' => $this->commitment($period, $price, $trialDays, $locale)]]])
          + ($trialDays > 0 ? ['subscription_data' => ['trial_period_days' => $trialDays]] : []));

        return ['id' => $page->required('id'), 'address' => $page->address()];
    }

    /** Beside the button of Stripe, whose words are its own: what the order commits to (French consumer code, L. 221-14). */
    private function commitment(Period $period, int $price, int $trialDays, string $locale): string
    {
        $facts = ['%price%' => Money::format($price, locale: $locale), '%count%' => $trialDays];

        return ($period === Period::Month
            ? t('Commande avec obligation de paiement : %price% par mois, jusqu\'à ce que vous résiliiez.', $facts)
            : t('Commande avec obligation de paiement : %price% par an, jusqu\'à ce que vous résiliiez.', $facts))->trans($this->translator, $locale)
            . ($trialDays === 0 ? '' : ' ' . t('Le premier jour est gratuit.|Les %count% premiers jours sont gratuits : si vous arrêtez avant leur fin, vous ne payez rien.', $facts)->trans($this->translator, $locale));
    }

    /**
     * Closes a page left open, which could still be paid.
     *
     * @throws StripeFailure if it may still be open
     */
    public function close(string $id): void
    {
        try {
            $this->stripe->request('POST', "checkout/sessions/$id/expire");
        } catch (StripeFailure $failure) {
            // 400: paid or expired already. Unknown to Stripe: another key was entered since. Nothing left to close.
            if ($failure->getCode() !== 400 && !$failure->isMissing()) {
                throw $failure;
            }
        }
    }
}
