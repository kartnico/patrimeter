<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Http\PublicUrl;

/** Payment page of Stripe (Checkout), where a subscription starts. */
final class PaymentPage
{
    public function __construct(
        private readonly StripeClient $stripe,
        private readonly SubscriptionMode $mode,
        private readonly PublicUrl $urls,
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
        $page = $this->stripe->request('POST', 'checkout/sessions', $buyer + [
            'mode' => 'subscription',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $this->mode->price($period) ?? throw new \InvalidArgumentException('Period not on sale.'),
                    'recurring' => ['interval' => $period->value],
                    'product_data' => ['name' => 'Patrimeter'],
                ],
            ]],
            'locale' => $locale === 'en' ? 'en' : 'fr',
            'success_url' => $back,
            'cancel_url' => $back,
        ] + ($trialDays > 0 ? ['subscription_data' => ['trial_period_days' => $trialDays]] : []));

        return ['id' => $page->required('id'), 'address' => $page->address()];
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
