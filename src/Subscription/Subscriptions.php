<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Application\Calendar;
use Patrimeter\Domain\UserId;
use Patrimeter\Http\PublicUrl;
use Patrimeter\Infrastructure\Persistence\SubscriptionRepository;
use Patrimeter\Security\User;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Subscriptions of the users of an instance that charges for its access (SubscriptionMode). The user pays on a page of
 * Stripe and manages the subscription on another (card, invoices, cancellation); here is only kept what they may do,
 * read again from Stripe on their subscription page and by the scheduled tasks. No webhook: the instance needs no
 * address that Stripe can reach.
 */
final class Subscriptions implements ResetInterface
{
    private const int HOUR = 3600;
    /** A little less than a day: the hourly task then reads each subscription again at the same hour. */
    private const int DAY = 23 * self::HOUR;
    /** Subscriptions read again by one run of the scheduled task. */
    private const int BATCH = 200;

    /** @var array<string, Subscription> subscriptions read during the request, by user */
    private array $known = [];

    public function __construct(
        private readonly SubscriptionRepository $repository,
        private readonly SubscriptionMode $mode,
        private readonly StripeClient $stripe,
        private readonly PublicUrl $urls,
        private readonly Calendar $calendar,
        private readonly LoggerInterface $logger,
    ) {}

    /** What the user may do: everything on an instance that does not charge for its access. */
    public function access(UserId $user): Access
    {
        return $this->mode->isActive() ? $this->of($user)->status->access() : Access::Full;
    }

    public function of(UserId $user): Subscription
    {
        return $this->known[$user->value] ??= $this->repository->find($user) ?? new Subscription();
    }

    /** @return array<string, SubscriptionStatus> by user; those who never subscribed are missing */
    public function statuses(): array
    {
        return $this->repository->statuses();
    }

    /**
     * Opens a payment page for this user; its address at Stripe, or null if they already have access (paid in another
     * tab, offered in the meantime): nothing to pay twice.
     *
     * @throws StripeFailure
     */
    public function pay(User $user, Period $period, string $locale): ?string
    {
        $price = $this->mode->price($period) ?? throw new \InvalidArgumentException('Period not on sale.');
        $current = $this->refresh($user->id);
        if ($current->status->access() === Access::Full) {
            return null;
        }
        $this->closeCheckout($current);
        // A trial is for a first subscription only.
        $trial = $current->subscription === null ? $this->mode->trialDays() : 0;
        $back = $this->urls->generate('app_subscription_return');
        $session = $this->stripe->request('POST', 'checkout/sessions', array_filter([
            'mode' => 'subscription',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $price,
                    'recurring' => ['interval' => $period->value],
                    'product_data' => ['name' => 'Patrimeter'],
                ],
            ]],
            'subscription_data' => $trial > 0 ? ['trial_period_days' => $trial] : null,
            'client_reference_id' => $user->id->value,
            'customer' => $current->customer,
            'customer_email' => $current->customer === null && $user->hasEmailAddress() ? $user->email : null,
            'locale' => $locale === 'en' ? 'en' : 'fr',
            'success_url' => $back,
            'cancel_url' => $back,
        ], static fn(mixed $value): bool => $value !== null));
        $this->save($user->id, new Subscription($current->status, $current->customer, $current->subscription, self::required($session, 'id'), $current->periodEnd, $current->renews));

        return self::address($session);
    }

    /**
     * Address, at Stripe, of the page where the user changes their card, reads their invoices or stops.
     *
     * @throws StripeFailure
     */
    public function manage(UserId $user, string $locale): ?string
    {
        $customer = $this->of($user)->customer;

        return $customer === null ? null : self::address($this->stripe->request('POST', 'billing_portal/sessions', [
            'customer' => $customer,
            'locale' => $locale === 'en' ? 'en' : 'fr',
            'return_url' => $this->urls->generate('app_subscription_return'),
        ]));
    }

    /**
     * Reads the subscription again from Stripe: the one just paid for if a payment page is open, otherwise the known one.
     *
     * @throws StripeFailure
     */
    public function refresh(UserId $user): Subscription
    {
        $current = $this->of($user);
        if ($current->checkout !== null) {
            $session = $this->read('checkout/sessions/' . $current->checkout, ['expand' => ['subscription']]);
            $paid = $session?->text('status') === 'complete' ? $session->object('subscription') : null;
            if ($paid !== null) {
                return $this->save($user, self::fromStripe($paid, $current));
            }
            if ($session?->text('status') !== 'open') {
                $current = $this->save($user, new Subscription($current->status, $current->customer, $current->subscription, null, $current->periodEnd, $current->renews));
            }
        }
        // Access offered: only a payment made since then changes it (page left open, above).
        if ($current->subscription === null || $current->status === SubscriptionStatus::Free) {
            return $current;
        }
        $subscription = $this->read('subscriptions/' . $current->subscription);

        // Unknown to Stripe: the administrator changed account, or left the test mode.
        return $this->save($user, $subscription === null
            ? new Subscription(SubscriptionStatus::Ended, checkout: $current->checkout, periodEnd: $current->periodEnd, renews: false)
            : self::fromStripe($subscription, $current, $current->checkout));
    }

    /** Reads again the subscriptions due (scheduled task); how many. Stripe unreachable: the next run goes on. */
    public function refreshDue(): int
    {
        if (!$this->mode->isActive()) {
            return 0;
        }
        $done = 0;
        foreach ($this->repository->due($this->calendar->timestamp(), $this->calendar->timestamp(-self::HOUR), $this->calendar->timestamp(-self::DAY), self::BATCH) as $user) {
            try {
                $this->refresh($user);
                ++$done;
            } catch (StripeFailure $failure) {
                $this->logger->warning('Subscriptions not read again from Stripe: {reason}', ['reason' => $failure->getMessage()]);
                break;
            }
        }

        return $done;
    }

    /**
     * Stops the payments at once, before the account is deleted. Even with the mode switched off since: what Stripe was
     * asked to charge goes on until told otherwise.
     *
     * @throws StripeFailure the account must then stay: it is the only way back to this subscription
     */
    public function stop(UserId $user): void
    {
        $current = $this->of($user);
        if ($this->mode->stripeKey() === '') {
            // Mode given up, key removed: nothing can be asked to Stripe any more.
            if ($current->status->isBilled()) {
                $this->logger->warning('Account deleted without a Stripe key: end the subscription {subscription} at Stripe.', ['subscription' => $current->subscription]);
            }

            return;
        }
        // A payment page left open may have been paid without coming back here.
        $current = $current->checkout === null ? $current : $this->refresh($user);
        $this->closeCheckout($current);
        if ($current->subscription !== null && $current->status->isBilled()) {
            try {
                $this->stripe->request('DELETE', 'subscriptions/' . $current->subscription);
            } catch (StripeFailure $failure) {
                if (!$failure->isMissing()) {
                    throw $failure;
                }
            }
        }
    }

    /** Access offered by the administrator to this user, or taken back; false if they pay for it. */
    public function offer(UserId $user, bool $offered): bool
    {
        $current = $this->of($user);
        if ($current->status->isBilled()) {
            return false;
        }
        $without = $current->subscription === null ? SubscriptionStatus::None : SubscriptionStatus::Ended;
        $this->save($user, new Subscription($offered ? SubscriptionStatus::Free : $without, $current->customer, $current->subscription, $current->checkout, $current->periodEnd, $current->renews));

        return true;
    }

    /**
     * The mode has just started: nobody loses an access they had. The first time only: started again later, it gives
     * nothing to those who had not paid yet. How many accounts are concerned.
     */
    public function offerToExisting(): int
    {
        $this->known = [];

        return $this->repository->statuses() === [] ? $this->repository->offerToExisting($this->calendar->timestamp()) : 0;
    }

    #[\Override]
    public function reset(): void
    {
        $this->known = [];
    }

    /** A payment page left open could still be paid: closed before another one opens, or before the account goes. */
    private function closeCheckout(Subscription $subscription): void
    {
        if ($subscription->checkout === null) {
            return;
        }
        try {
            $this->stripe->request('POST', "checkout/sessions/$subscription->checkout/expire");
        } catch (StripeFailure $failure) {
            // Already paid, expired or unknown: nothing left to close. Without an answer, better not go on.
            if ($failure->getCode() === 0) {
                throw $failure;
            }
        }
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return Fields|null null if Stripe does not know it
     */
    private function read(string $path, array $parameters = []): ?Fields
    {
        try {
            return $this->stripe->request('GET', $path, $parameters);
        } catch (StripeFailure $failure) {
            return $failure->isMissing() ? null : throw $failure;
        }
    }

    private function save(UserId $user, Subscription $subscription): Subscription
    {
        $this->repository->save($user, $subscription, $this->calendar->timestamp());

        return $this->known[$user->value] = $subscription;
    }

    /** @param string|null $checkout payment page still open, for a subscription that will follow this one */
    private static function fromStripe(Fields $data, Subscription $current, ?string $checkout = null): Subscription
    {
        $status = SubscriptionStatus::fromStripe(self::required($data, 'status')) ?? $current->status;
        $end = $data->number('ended_at') ?? $data->object('items')?->object('data')?->object(0)?->number('current_period_end');

        return new Subscription(
            $status,
            self::required($data, 'customer'),
            self::required($data, 'id'),
            $checkout,
            $end === null ? $current->periodEnd : gmdate('Y-m-d\TH:i:s\Z', $end),
            !$data->isTrue('cancel_at_period_end') && $data->number('cancel_at') === null && $status !== SubscriptionStatus::Ended,
        );
    }

    /** Page of Stripe to send the user to. */
    private static function address(Fields $data): string
    {
        $url = self::required($data, 'url');

        return str_starts_with($url, 'https://') ? $url : throw new StripeFailure('Unexpected answer: address without HTTPS.');
    }

    private static function required(Fields $data, string $name): string
    {
        return $data->text($name) ?? throw new StripeFailure("Unexpected answer: no $name.");
    }
}
