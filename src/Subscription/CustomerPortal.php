<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Http\PublicUrl;

/**
 * Customer portal of Stripe, where users change their card, read their invoices and stop. Patrimeter makes the settings
 * of its own portal at Stripe: those of the account may let users do more, such as putting their subscription on hold.
 */
final class CustomerPortal
{
    /** What users can do there: a subscription stopped runs until the end of the period paid. */
    private const array FEATURES = [
        'payment_method_update' => ['enabled' => 'true'],
        'invoice_history' => ['enabled' => 'true'],
        'subscription_cancel' => ['enabled' => 'true', 'mode' => 'at_period_end'],
    ];
    /** Mark of these settings at Stripe (metadata): to change with FEATURES, so that new ones are made. */
    private const array MARK = ['patrimeter' => '1'];

    public function __construct(
        private readonly StripeClient $stripe,
        private readonly PublicUrl $urls,
    ) {}

    /**
     * Address of a page of the portal, for a short time and for this customer only.
     *
     * @throws StripeFailure
     */
    public function address(string $customer, string $subscription, PortalPage $page, string $locale): string
    {
        $back = $this->urls->generate('app_subscription_return');
        $session = ['customer' => $customer, 'configuration' => $this->settings(), 'locale' => $locale === 'en' ? 'en' : 'fr', 'return_url' => $back];
        $flow = match ($page) {
            PortalPage::Home => null,
            PortalPage::Card => [],
            PortalPage::Cancel => ['subscription_cancel' => ['subscription' => $subscription]],
        };
        if ($flow !== null) {
            $flow += ['type' => $page->value, 'after_completion' => ['type' => 'redirect', 'redirect' => ['return_url' => $back]]];
            try {
                return $this->stripe->request('POST', 'billing_portal/sessions', $session + ['flow_data' => $flow])->address();
            } catch (StripeFailure $failure) {
                // Subscription already stopped, in another tab: the home page of the portal says it.
                if ($failure->getCode() !== 400) {
                    throw $failure;
                }
            }
        }

        return $this->stripe->request('POST', 'billing_portal/sessions', $session)->address();
    }

    /**
     * Identifier of these settings at Stripe, made the first time, for each account and for each mode (test, live).
     *
     * @throws StripeFailure
     */
    public function settings(): string
    {
        foreach ($this->stripe->request('GET', 'billing_portal/configurations', ['active' => 'true', 'limit' => 100])->all('data') as $settings) {
            if ($settings->object('metadata')?->text('patrimeter') === self::MARK['patrimeter']) {
                return $settings->required('id');
            }
        }

        return $this->stripe->request('POST', 'billing_portal/configurations', ['features' => self::FEATURES, 'metadata' => self::MARK])->required('id');
    }
}
