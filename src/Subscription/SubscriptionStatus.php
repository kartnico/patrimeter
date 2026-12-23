<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/** State of a user's subscription, as last read from Stripe (or decided by the administrator: Free). */
enum SubscriptionStatus: string
{
    case None = 'none';
    case Free = 'free';
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Ended = 'ended';

    /**
     * From the status of a Stripe subscription; null when it says nothing yet (first payment in progress or refused:
     * the state already known stays).
     */
    public static function fromStripe(string $status): ?self
    {
        return match ($status) {
            'trialing' => self::Trialing,
            'active' => self::Active,
            // Stripe tries the payment again for a few days, then ends the subscription: the access stays meanwhile.
            'past_due' => self::PastDue,
            'canceled', 'unpaid', 'paused' => self::Ended,
            default => null,
        };
    }

    public function access(): Access
    {
        return match ($this) {
            self::Free, self::Trialing, self::Active, self::PastDue => Access::Full,
            self::Ended => Access::ReadOnly,
            self::None => Access::None,
        };
    }

    /** Stripe is charging, or about to: to stop before the account disappears. */
    public function isBilled(): bool
    {
        return $this === self::Trialing || $this === self::Active || $this === self::PastDue;
    }

    public function label(): TranslatableInterface
    {
        return match ($this) {
            self::None => t('sans abonnement'),
            self::Free => t('accès offert'),
            self::Trialing => t('essai gratuit'),
            self::Active => t('abonné'),
            self::PastDue => t('paiement en retard'),
            self::Ended => t('abonnement terminé'),
        };
    }
}
