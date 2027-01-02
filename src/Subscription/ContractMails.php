<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Application\Calendar;
use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Domain\UserId;
use Patrimeter\Domain\WithdrawalPeriod;
use Patrimeter\Http\PublicUrl;
use Patrimeter\Infrastructure\Mail\AccountMailer;
use Patrimeter\Infrastructure\Persistence\SubscriptionRepository;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Security\User;
use Patrimeter\Twig\AppExtension;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * E-mails about a contract, which the law asks a seller to send to consumers (French consumer code): its confirmation, with
 * the whole terms of sale (L. 221-13), the notice before a yearly renewal (L. 215-1), the receipt of a cancellation
 * (L. 215-1-1) or of a withdrawal (D. 221-5). A last one tells the seller what to pay back.
 */
final class ContractMails
{
    /** A yearly renewal is announced between three months and one month before: in the middle, with two weeks to try again. */
    private const int NOTICE_DAYS = 45;
    private const int DAY = 86_400;

    public function __construct(
        private readonly SubscriptionMode $mode,
        private readonly SubscriptionRepository $subscriptions,
        private readonly UserRepository $users,
        private readonly AccountMailer $mailer,
        private readonly PublicUrl $urls,
        private readonly Calendar $calendar,
        private readonly TranslatorInterface $translator,
        private readonly InstanceSettings $settings,
    ) {}

    /** What has to leave for the subscription just read from Stripe, once for each contract and for each renewal. */
    public function afterReading(UserId $user, Subscription $subscription): void
    {
        if ($subscription->subscription === null || $subscription->price === null || $subscription->period === null || !$subscription->status->isBilled()) {
            return;
        }
        $email = $this->users->find($user)['email'] ?? '';
        if ($this->subscriptions->claimConfirmation($user, $subscription->subscription, $this->calendar->timestamp())
            && !$this->send($email, t('Patrimeter : votre abonnement est confirmé'), 'subscription_confirmed', $subscription)) {
            $this->subscriptions->releaseConfirmation($user);
        }
        if ($subscription->periodEnd !== null && $this->renewsSoon($subscription, $subscription->periodEnd)
            && $this->subscriptions->claimRenewalNotice($user, $subscription->periodEnd)
            && !$this->send($email, t('Patrimeter : votre abonnement annuel se renouvelle bientôt'), 'subscription_renewal', $subscription, ['deadline' => $this->deadline($subscription->periodEnd, $this->locale($email))])) {
            $this->subscriptions->releaseRenewalNotice($user);
        }
    }

    /** Last day to refuse the renewal, the eve of it, in a frame that stands out in an e-mail without formatting. */
    private function deadline(string $periodEnd, string $locale): string
    {
        $day = AppExtension::dateFr($this->day($periodEnd)->sub(new \DateInterval('P1D'))->format('Y-m-d'), $locale);
        $sentence = $this->translator->trans('Date limite pour ne pas renouveler : %date%', ['%date%' => $day], null, $locale);
        $line = '+' . str_repeat('-', mb_strwidth($sentence) + 2) . '+';

        return "$line\n| $sentence |\n$line";
    }

    /**
     * Receipt of what the user has just asked, sent at once; for a withdrawal, the seller also learns what to pay back.
     *
     * @return bool whether the receipt has left
     */
    public function ending(User $user, Subscription $subscription, string $name): bool
    {
        $ending = $subscription->ending ?? throw new \LogicException('Nothing was asked.');
        $email = (string) $user->email;
        $facts = ['name' => $name, 'account' => $email, 'asked_at' => $ending->at, 'customer_url' => $subscription->customer === null ? null : $this->mode->customerUrl($subscription->customer)];
        if ($ending->what === ContractEnd::Cancellation) {
            return $this->send($email, t('Patrimeter : votre résiliation est enregistrée'), 'subscription_cancelled', $subscription, $facts);
        }
        $facts['refund_by'] = WithdrawalPeriod::refundBy($this->day($ending->at))->format('Y-m-d');
        $seller = $this->seller();
        if ($seller !== null) {
            $this->send($seller, t('Patrimeter : un abonné a renoncé à son contrat'), 'subscription_to_refund', $subscription, $facts);
        }

        return $this->send($email, t('Patrimeter : votre rétractation est enregistrée'), 'subscription_withdrawn', $subscription, $facts);
    }

    private function renewsSoon(Subscription $subscription, string $periodEnd): bool
    {
        return $subscription->period === Period::Year && $subscription->status === SubscriptionStatus::Active && $subscription->renews
            && $periodEnd > $this->calendar->timestamp() && $periodEnd <= $this->calendar->timestamp(self::NOTICE_DAYS * self::DAY);
    }

    /** @param array<string, mixed> $facts */
    private function send(string $to, TranslatableInterface $subject, string $template, Subscription $subscription, array $facts = []): bool
    {
        $locale = $this->locale($to);
        $contract = $subscription->startedAt === null ? null : $this->day($subscription->startedAt);

        return $this->mailer->sendNow($to, $subject, $template, $facts + [
            'host' => $this->mode->host(),
            'subscription' => $subscription,
            'contract_day' => $contract?->format('Y-m-d'),
            'period_end' => $subscription->periodEnd === null ? null : $this->day($subscription->periodEnd)->format('Y-m-d'),
            'withdrawal_until' => $contract === null ? null : WithdrawalPeriod::lastDay($contract)->format('Y-m-d'),
            'managed' => $this->mode->isManaged(),
            'terms' => $this->mode->terms($locale),
            'terms_url' => $this->mode->termsUrl(),
            'subscription_url' => $this->urls->generate('app_subscription'),
            'cancel_url' => $this->urls->generate('app_subscription_cancel'),
            'withdraw_url' => $this->urls->generate('app_subscription_withdraw'),
        ], $locale);
    }

    /** Language of the e-mails of this account, otherwise that of the page in progress. */
    private function locale(string $email): string
    {
        return $this->users->emailLocaleOf($email) ?? $this->translator->getLocale();
    }

    /** Where the seller reads what concerns the instance; failing that, where the answers to its e-mails arrive. */
    private function seller(): ?string
    {
        $admin = trim($this->settings->value('ADMIN_EMAIL') ?? '');
        if ($admin !== '') {
            return $admin;
        }
        try {
            return Address::create($this->settings->value('MAIL_FROM') ?? '')->getAddress();
        } catch (\Symfony\Component\Mime\Exception\InvalidArgumentException|\Symfony\Component\Mime\Exception\RfcComplianceException) {
            return null;
        }
    }

    /** Day of a UTC timestamp, in the time zone of the application. */
    private function day(string $timestamp): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($timestamp))->setTimezone($this->calendar->timezone());
    }
}
