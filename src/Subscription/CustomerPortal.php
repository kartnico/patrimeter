<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Http\PublicUrl;

/**
 * Customer portal of Stripe, where users change their card and read their invoices. Patrimeter makes the settings of its own
 * portal at Stripe: those of the account may let users do more, such as putting their subscription on hold, or stopping it
 * without the confirmation that the law asks for (ContractController).
 */
final class CustomerPortal
{
    /** What users can do there. */
    private const array FEATURES = [
        'payment_method_update' => ['enabled' => 'true'],
        'invoice_history' => ['enabled' => 'true'],
    ];
    /** Mark of these settings at Stripe (metadata): to change with FEATURES, so that new ones are made. */
    private const array MARK = ['patrimeter' => '2'];

    public function __construct(
        private readonly StripeClient $stripe,
        private readonly PublicUrl $urls,
    ) {}

    /**
     * Address of a page of the portal, for a short time and for this customer only.
     *
     * @throws StripeFailure
     */
    public function address(string $customer, PortalPage $page, string $locale): string
    {
        $back = $this->urls->generate('app_subscription_return');
        $session = ['customer' => $customer, 'configuration' => $this->settings(), 'locale' => $locale === 'en' ? 'en' : 'fr', 'return_url' => $back];
        if ($page !== PortalPage::Home) {
            $session['flow_data'] = ['type' => $page->value, 'after_completion' => ['type' => 'redirect', 'redirect' => ['return_url' => $back]]];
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
