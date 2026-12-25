<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Http\PublicUrl;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/** Customer portal of Stripe, where users change their card, read their invoices and stop. */
final class CustomerPortal
{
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
        $session = ['customer' => $customer, 'locale' => $locale === 'en' ? 'en' : 'fr', 'return_url' => $back];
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
                // Page closed by the settings of the portal, or subscription already stopped: its home page says more.
                if ($failure->getCode() !== 400) {
                    throw $failure;
                }
            }
        }

        return $this->stripe->request('POST', 'billing_portal/sessions', $session)->address();
    }

    /**
     * What the administrator still has to set at Stripe for the portal to open and let users stop, or null.
     *
     * @throws StripeFailure
     */
    public function problem(): ?TranslatableInterface
    {
        $settings = $this->stripe->request('GET', 'billing_portal/configurations', ['active' => 'true', 'is_default' => 'true', 'limit' => 1])
            ->object('data')?->object(0);

        return match (true) {
            $settings === null => t('Il reste une étape chez Stripe : ouvrez Paramètres > Billing > Portail client et enregistrez-le une fois. Sans cela, vos utilisateurs ne peuvent ni changer de carte ni résilier.'),
            $settings->object('features')?->object('subscription_cancel')?->isTrue('enabled') !== true => t('Le portail client de Stripe ne permet pas de résilier : autorisez-le dans Paramètres > Billing > Portail client.'),
            default => null,
        };
    }
}
