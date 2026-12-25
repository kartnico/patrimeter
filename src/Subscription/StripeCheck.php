<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Infrastructure\Supervision\Heartbeats;
use Patrimeter\Security\Admin\AdminJournal;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Tries at Stripe everything the users will need, with the administrator's key: a payment page, opened then closed at
 * once, the reading of the subscriptions, and the customer portal.
 */
final class StripeCheck
{
    public function __construct(
        private readonly StripeClient $stripe,
        private readonly SubscriptionMode $mode,
        private readonly PaymentPage $payment,
        private readonly CustomerPortal $portal,
        private readonly AdminJournal $journal,
        private readonly Heartbeats $heartbeats,
    ) {}

    /** @return array{type: string, message: TranslatableInterface} message for the administrator: "success" or "error" */
    public function run(string $locale): array
    {
        try {
            $period = array_key_first($this->mode->prices());
            if ($period !== null) {
                $this->payment->close($this->payment->open(Period::from($period), $locale)['id']);
            }
            $this->stripe->request('GET', 'subscriptions', ['limit' => 1]);
            $problem = $this->portal->problem();
        } catch (StripeFailure $failure) {
            return ['type' => 'error', 'message' => t('Stripe refuse la demande. Réponse : %reason%', ['%reason%' => $failure->getMessage()])];
        }
        $this->journal->record(AdminJournal::STRIPE_TESTED);
        $this->heartbeats->beat(Heartbeats::SUBSCRIPTIONS);

        return $problem !== null ? ['type' => 'error', 'message' => $problem] : ['type' => 'success', 'message' => $this->mode->isTest()
            ? t('Stripe répond, en mode test : aucun paiement ne sera réel.')
            : t('Stripe répond, en mode production : les paiements seront réels.')];
    }
}
