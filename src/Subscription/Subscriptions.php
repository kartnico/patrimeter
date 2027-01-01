<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Application\Calendar;
use Patrimeter\Domain\UserId;
use Patrimeter\Domain\WithdrawalPeriod;
use Patrimeter\Infrastructure\Persistence\SubscriptionRepository;
use Patrimeter\Infrastructure\Supervision\Heartbeats;
use Patrimeter\Security\User;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Subscriptions of the users of an instance that charges for its access (SubscriptionMode). The user pays on a page of
 * Stripe and manages the card and the invoices on another; they stop here. Is only kept what they may do, read again from
 * Stripe on their subscription page and by the scheduled tasks. No webhook: the instance needs no address that Stripe can
 * reach.
 */
final class Subscriptions implements ResetInterface
{
    private const int HOUR = 3600;
    /** A little less than a day: the hourly task then reads each subscription again at the same hour. */
    private const int DAY = 23 * self::HOUR;
    /** Subscriptions read again by one run of the scheduled task. */
    private const int BATCH = 200;
    /** Failures in a row after which a run gives up: Stripe itself, rather than one subscription. */
    private const int GIVE_UP = 3;

    /** @var array<string, Subscription> subscriptions read during the request, by user */
    private array $known = [];

    public function __construct(
        private readonly SubscriptionRepository $repository,
        private readonly SubscriptionMode $mode,
        private readonly StripeClient $stripe,
        private readonly PaymentPage $payment,
        private readonly CustomerPortal $portal,
        private readonly ContractMails $mails,
        private readonly Calendar $calendar,
        private readonly Heartbeats $heartbeats,
        private readonly LoggerInterface $logger,
    ) {}

    /** What the user may do: everything on an instance that does not charge for its access. */
    public function access(UserId $user): Access
    {
        if (!$this->mode->isActive()) {
            return Access::Full;
        }
        $access = $this->upToDate($user)->status->access();

        // Data entered while the access was free (offered, or before the mode) is never out of reach.
        return $access === Access::None && $this->repository->hasData($user) ? Access::ReadOnly : $access;
    }

    public function of(UserId $user): Subscription
    {
        return $this->known[$user->value] ??= $this->repository->find($user) ?? new Subscription();
    }

    /**
     * The subscription a user sees: none on an instance that does not charge for its access, unless Stripe goes on charging
     * them since the mode was switched off (they must be able to stop).
     */
    public function shownTo(User $user): ?Subscription
    {
        if ($user->isDemo() || $this->mode->stripeKey() === '') {
            return null;
        }
        $current = $this->of($user->id);

        return $this->mode->isActive() || ($current->status->isBilled() && $current->renews) ? $current : null;
    }

    /** @return array<string, SubscriptionStatus> by user; those who never subscribed are missing */
    public function statuses(): array
    {
        return $this->repository->statuses();
    }

    /**
     * Contracts given up in the last month, for the administrator: what was paid is to be paid back in time.
     *
     * @return list<array{email: string, at: string, refund_by: string, url: ?string}>
     */
    public function withdrawals(): array
    {
        return array_map(fn(array $row): array => [
            'email' => $row['email'],
            'at' => $row['at'],
            'refund_by' => WithdrawalPeriod::refundBy((new \DateTimeImmutable($row['at']))->setTimezone($this->calendar->timezone()))->format('Y-m-d'),
            'url' => $row['customer'] === null ? null : $this->mode->customerUrl($row['customer']),
        ], $this->repository->withdrawnSince($this->calendar->timestamp(-30 * 24 * self::HOUR)));
    }

    /**
     * Opens a payment page for this user; its address at Stripe, or null if they already have access (paid in another
     * tab, offered in the meantime): nothing to pay twice.
     *
     * @throws StripeFailure
     */
    public function pay(User $user, Period $period, string $locale): ?string
    {
        // The page opened before is closed first: if it has just been paid, the reading that follows knows it.
        $this->closeCheckout($this->of($user->id));
        $current = $this->refresh($user->id);
        if ($current->status->access() === Access::Full) {
            return null;
        }
        // Never two subscriptions: what may be left of the last one, unpaid or paused, ends first.
        $this->end($current);
        // A trial is for a first subscription only.
        $trialDays = $current->subscription === null ? $this->mode->trialDays() : 0;
        $buyer = ['client_reference_id' => $user->id->value];
        $newcomer = $buyer + ($user->hasEmailAddress() ? ['customer_email' => (string) $user->email] : []);
        try {
            $page = $this->payment->open($period, $locale, $current->customer === null ? $newcomer : $buyer + ['customer' => $current->customer], $trialDays);
        } catch (StripeFailure $failure) {
            if ($current->customer === null || !$failure->isMissing()) {
                throw $failure;
            }
            // Customer deleted at Stripe, or of another account: a new one.
            $page = $this->payment->open($period, $locale, $newcomer, $trialDays);
        }
        $this->save($user->id, $current->withCheckout($page['id']));

        return $page['address'];
    }

    /**
     * Address, at Stripe, of the page where the user changes their card or reads their invoices.
     *
     * @throws StripeFailure
     */
    public function manage(UserId $user, PortalPage $page, string $locale): ?string
    {
        $current = $this->of($user);

        return $current->customer === null || $current->subscription === null ? null : $this->portal->address($current->customer, $page, $locale);
    }

    /** Last day, included, when the user may go back on their contract; null once it is over, or without a contract. */
    public function withdrawalDeadline(Subscription $subscription): ?\DateTimeImmutable
    {
        if ($subscription->startedAt === null || !$subscription->status->isBilled()) {
            return null;
        }
        $last = WithdrawalPeriod::lastDay((new \DateTimeImmutable($subscription->startedAt))->setTimezone($this->calendar->timezone()));

        return $last->format('Y-m-d') < $this->calendar->today() ? null : $last;
    }

    public function mayEnd(Subscription $subscription, ContractEnd $what): bool
    {
        return match ($what) {
            ContractEnd::Cancellation => $subscription->status->isBilled() && $subscription->renews,
            ContractEnd::Withdrawal => $this->withdrawalDeadline($subscription) !== null,
        };
    }

    /**
     * The user stops at the end of the period, or goes back on the contract. It counts at once, whatever Stripe answers:
     * the scheduled tasks tell it again as long as it fails.
     *
     * @param string $name first and last name given by the user: in the e-mails only, never kept
     *
     * @return bool|null whether the e-mail that confirms it has left; null if there is nothing to end (any more)
     */
    public function askToEnd(User $user, ContractEnd $what, string $name): ?bool
    {
        $current = $this->readIfPossible($user->id);
        $now = $this->calendar->timestamp();
        $asked = $current->withEnding(new EndingRequest($what, $now));
        if (!$this->mayEnd($current, $what) || !$this->repository->replace($user->id, $current, $asked, $now)) {
            return null;
        }
        $this->known[$user->id->value] = $asked->withCheckedAt($now);
        $sent = $this->mails->ending($user, $asked, $name);
        $this->readIfPossible($user->id);

        return $sent;
    }

    /**
     * The user goes on after all, before the end of the period.
     *
     * @throws StripeFailure
     */
    public function resume(UserId $user): void
    {
        $current = $this->refresh($user);
        if ($current->subscription === null || $current->renews || !$current->status->isBilled()) {
            return;
        }
        // Two ways for Stripe to say that it stops, according to the billing mode of the account.
        $stopsAtPeriodEnd = $this->stripe->request('GET', 'subscriptions/' . $current->subscription)->isTrue('cancel_at_period_end');
        $answer = $this->stripe->request('POST', 'subscriptions/' . $current->subscription, $stopsAtPeriodEnd ? ['cancel_at_period_end' => 'false'] : ['cancel_at' => '']);
        $this->update($user, $current, self::fromStripe($answer, $current));
    }

    /**
     * Reads the subscription again from Stripe: the one just paid for if a payment page is open, otherwise the known one.
     *
     * @throws StripeFailure
     */
    public function refresh(UserId $user): Subscription
    {
        $current = $this->tellStripe($user, $this->of($user));
        if ($current->checkout !== null) {
            $page = $this->read('checkout/sessions/' . $current->checkout, ['expand' => ['subscription']]);
            $paid = $page?->text('status') === 'complete' ? $page->object('subscription') : null;
            if ($paid !== null) {
                return $this->mailed($user, $this->update($user, $current, self::fromStripe($paid, $current)));
            }
            if ($page?->text('status') !== 'open') {
                $current = $this->update($user, $current, $current->withCheckout(null));
            }
        }
        // Access offered: only a payment made since then changes it (page left open, above).
        if ($current->subscription === null || $current->status === SubscriptionStatus::Free) {
            return $current;
        }
        $subscription = $this->read('subscriptions/' . $current->subscription);

        // Unknown to Stripe: another key was entered (test mode, other account). Over, but known again if the key comes back.
        return $this->mailed($user, $this->update($user, $current, $subscription === null
            ? $current->withStatus(SubscriptionStatus::Ended)
            : self::fromStripe($subscription, $current, $current->checkout)));
    }

    /**
     * Reads again the subscriptions due (scheduled task); how many. Stripe unreachable: the next run goes on. Even with the
     * mode switched off since, Stripe is told of those that their user has ended.
     */
    public function refreshDue(): int
    {
        $active = $this->mode->isActive();
        if (!$active && $this->mode->stripeKey() === '') {
            return 0;
        }
        $done = 0;
        $failures = 0;
        $hourAgo = $this->calendar->timestamp(-self::HOUR);
        $due = $active
            ? $this->repository->due($this->calendar->timestamp(), $hourAgo, $this->calendar->timestamp(-self::DAY), self::BATCH)
            : $this->repository->unfinished($hourAgo);
        foreach ($due as $user) {
            try {
                $this->refresh($user);
                ++$done;
                $failures = 0;
            } catch (StripeFailure $failure) {
                $this->logger->warning('Subscription not read again from Stripe: {reason}', ['reason' => $failure->getMessage()]);
                if (++$failures === self::GIVE_UP) {
                    break;
                }
            }
        }
        if ($active && $failures === 0) {
            $this->heartbeats->beat(Heartbeats::SUBSCRIPTIONS);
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
        $this->closeCheckout($current);
        // A payment page left open may have been paid without coming back here.
        $this->end($current->checkout === null ? $current : $this->refresh($user));
    }

    /** Access offered by the administrator to this user, or taken back; false if they pay for it. */
    public function offer(UserId $user, bool $offered): bool
    {
        $current = $this->of($user);
        if ($current->status->isBilled()) {
            return false;
        }
        $without = $current->subscription === null ? SubscriptionStatus::None : SubscriptionStatus::Ended;
        $this->save($user, $current->withStatus($offered ? SubscriptionStatus::Free : $without));

        return true;
    }

    /**
     * To call after a change of the settings of the mode. The first time it starts, the accounts that exist keep an access,
     * offered; started again later, it gives nothing to those who had not paid yet. When it stops, Stripe goes on charging.
     *
     * @param bool $before whether the mode was active before the change
     *
     * @return list<array{type: string, message: TranslatableInterface}> what to tell the administrator
     */
    public function modeChanged(bool $before): array
    {
        $this->known = [];
        $active = $this->mode->isActive();
        if ($active === $before) {
            return [];
        }
        $statuses = $this->repository->statuses();
        if (!$active) {
            $billed = count(array_filter($statuses, static fn(SubscriptionStatus $status): bool => $status->isBilled()));

            return [$billed === 0
                ? ['type' => 'info', 'message' => t('Mode abonnement arrêté : l\'accès est gratuit.')]
                : ['type' => 'error', 'message' => t('Mode abonnement arrêté : l\'accès est gratuit, mais Stripe continue de prélever un abonné. Arrêtez son abonnement chez Stripe.|Mode abonnement arrêté : l\'accès est gratuit, mais Stripe continue de prélever %count% abonnés. Arrêtez leurs abonnements chez Stripe.', ['%count%' => $billed])]];
        }
        $offered = $statuses === [] ? $this->repository->offerToExisting($this->calendar->timestamp()) : 0;

        return $offered === 0 ? [] : [['type' => 'info', 'message' => t('Le compte déjà créé garde un accès offert.|Les %count% comptes déjà créés gardent un accès offert.', ['%count%' => $offered])]];
    }

    #[\Override]
    public function reset(): void
    {
        $this->known = [];
    }

    /**
     * Past the end of its period, a subscription that the scheduled tasks have not read again is read when its user comes
     * back, once an hour at most: an access never outlives what is paid.
     */
    private function upToDate(UserId $user): Subscription
    {
        $current = $this->of($user);
        if (!$current->status->isBilled() || $current->periodEnd === null
            || $current->periodEnd > $this->calendar->timestamp(-2 * self::HOUR) || $current->checkedAt > $this->calendar->timestamp(-self::HOUR)) {
            return $current;
        }
        // Noted before asking: one page waits for Stripe, not the others, nor the next ones if it does not answer.
        $now = $this->calendar->timestamp();
        $first = $this->repository->replace($user, $current, $current, $now);
        unset($this->known[$user->value]);
        if ($first) {
            try {
                return $this->refresh($user);
            } catch (StripeFailure $failure) {
                $this->logger->warning('Subscription not read again from Stripe: {reason}', ['reason' => $failure->getMessage()]);
            }
        }

        return $this->of($user);
    }

    /** The state read again from Stripe, or the one known if it does not answer. */
    private function readIfPossible(UserId $user): Subscription
    {
        try {
            return $this->refresh($user);
        } catch (StripeFailure $failure) {
            $this->logger->warning('Subscription not read again from Stripe: {reason}', ['reason' => $failure->getMessage()]);

            return $this->of($user);
        }
    }

    /** The e-mails that the law asks for leave as soon as the state just read calls for them. */
    private function mailed(UserId $user, Subscription $subscription): Subscription
    {
        $this->mails->afterReading($user, $subscription);

        return $subscription;
    }

    /**
     * Tells Stripe what the user has asked, as long as it does not know it.
     *
     * @throws StripeFailure
     */
    private function tellStripe(UserId $user, Subscription $current): Subscription
    {
        $ending = $current->ending;
        if ($ending === null || $ending->done || $current->subscription === null) {
            return $current;
        }
        if ($ending->what === ContractEnd::Withdrawal) {
            $this->end($current, charged: true);
        } else {
            $this->stopRenewal($current->subscription);
        }

        return $this->update($user, $current, $current->withEnding(new EndingRequest($ending->what, $ending->at, done: true)));
    }

    /** @throws StripeFailure */
    private function stopRenewal(string $subscription): void
    {
        try {
            $this->stripe->request('POST', "subscriptions/$subscription", ['cancel_at_period_end' => 'true']);
        } catch (StripeFailure $failure) {
            // Over there already, or unknown there: nothing will be charged.
            if ($failure->getCode() !== 400 && !$failure->isMissing()) {
                throw $failure;
            }
        }
    }

    /** @throws StripeFailure */
    private function closeCheckout(Subscription $subscription): void
    {
        if ($subscription->checkout !== null) {
            $this->payment->close($subscription->checkout);
        }
    }

    /**
     * Ends a subscription at Stripe, at once, whatever its state; nothing to do if it is over there too.
     *
     * @param bool|null $charged whether Stripe may still charge it; null: as its state says
     *
     * @throws StripeFailure if it is still charged
     */
    private function end(Subscription $subscription, ?bool $charged = null): void
    {
        if ($subscription->subscription === null) {
            return;
        }
        try {
            $this->stripe->request('DELETE', 'subscriptions/' . $subscription->subscription);
        } catch (StripeFailure $failure) {
            if (($charged ?? $subscription->status->isBilled()) && !$failure->isMissing()) {
                throw $failure;
            }
        }
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return Fields|null null if Stripe does not know it
     *
     * @throws StripeFailure
     */
    private function read(string $path, array $parameters = []): ?Fields
    {
        try {
            return $this->stripe->request('GET', $path, $parameters);
        } catch (StripeFailure $failure) {
            return $failure->isMissing() ? null : throw $failure;
        }
    }

    private function save(UserId $user, Subscription $subscription): void
    {
        $now = $this->calendar->timestamp();
        $this->repository->save($user, $subscription, $now);
        $this->known[$user->value] = $subscription->withCheckedAt($now);
    }

    /** Keeps what Stripe has just said, unless the row has changed in the meantime (page opened, access offered): that wins. */
    private function update(UserId $user, Subscription $current, Subscription $new): Subscription
    {
        $now = $this->calendar->timestamp();
        if ($this->repository->replace($user, $current, $new, $now)) {
            return $this->known[$user->value] = $new->withCheckedAt($now);
        }
        unset($this->known[$user->value]);

        return $this->of($user);
    }

    /** @param string|null $checkout payment page still open, for a subscription that will follow this one */
    private static function fromStripe(Fields $data, Subscription $current, ?string $checkout = null): Subscription
    {
        $status = SubscriptionStatus::fromStripe($data->required('status')) ?? $current->status;
        $item = $data->object('items')?->object('data')?->object(0);
        $period = $item?->number('current_period_end');
        // When it stops, if Stripe has been told so: at the end of the period, or on another day chosen by the administrator.
        $stop = $data->number('ended_at') ?? ($data->isTrue('cancel_at_period_end') ? $period : $data->number('cancel_at'));
        $renews = $status !== SubscriptionStatus::Ended && ($stop === null || ($period !== null && $stop > $period));
        $end = $renews ? $period : $stop ?? $period;
        $price = $item?->object('price');
        $created = $data->number('created');
        $sameContract = $data->required('id') === $current->subscription;

        return new Subscription(
            $status,
            $data->required('customer'),
            $data->required('id'),
            $checkout,
            $end === null ? $current->periodEnd : gmdate('Y-m-d\TH:i:s\Z', $end),
            $renews,
            price: $price?->number('unit_amount'),
            period: Period::tryFrom($price?->object('recurring')?->text('interval') ?? ''),
            startedAt: $created !== null ? gmdate('Y-m-d\TH:i:s\Z', $created) : ($sameContract ? $current->startedAt : null),
            ending: $sameContract ? $current->ending : null,
        );
    }
}
