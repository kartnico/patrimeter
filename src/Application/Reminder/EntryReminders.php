<?php

declare(strict_types=1);

namespace Patrimeter\Application\Reminder;

use Patrimeter\Application\Calendar;
use Patrimeter\Application\Game\Game;
use Patrimeter\Domain\AccountActivity;
use Patrimeter\Domain\AccountsChanged;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\ReminderRhythm;
use Patrimeter\Domain\UserId;
use Patrimeter\Http\PublicUrl;
use Patrimeter\Infrastructure\Mail\AccountMailer;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\EntryReminderRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Subscription\Access;
use Patrimeter\Subscription\Subscriptions;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * Email reminder to enter the balances, chosen by each user (off by default). The email holds no amount and no status:
 * outside a session, the server cannot read the data. With the challenges on, it gives the entry streak and the next star
 * within reach, worked out from the months entered (in clear) and the stars kept. It leaves at the rhythm of the user
 * (ReminderRhythm: a date, the first Monday, every Monday…, from an hour of the application's time zone), only while no
 * balance of the current month is entered and an account is active in it (span of the accounts, recorded in session at each
 * account change). Each email carries a single-use unsubscribe link, which works without signing in; only its fingerprint
 * is kept.
 */
final class EntryReminders
{
    public function __construct(
        private readonly EntryReminderRepository $reminders,
        private readonly AccountRepository $accounts,
        private readonly StatementRepository $statements,
        private readonly AccountMailer $mailer,
        private readonly PublicUrl $urls,
        private readonly Calendar $calendar,
        private readonly TranslatorInterface $translator,
        private readonly Game $game,
        private readonly Subscriptions $subscriptions,
        #[Autowire('%env(setting:MAIL_FROM)%')]
        private readonly string $from,
    ) {}

    /** Address the reminders come from (MAIL_FROM, already shown in every email), or null if it is not readable. */
    public function sender(): ?string
    {
        try {
            return Address::create($this->from)->getAddress();
        } catch (\Throwable) {
            return null;
        }
    }

    /** When the user is reminded, or null if they receive nothing. */
    public function rhythm(UserId $user): ?ReminderRhythm
    {
        return $this->reminders->find($user);
    }

    /** When the next reminder leaves, unless its month is entered by then; null without any reminder. */
    public function next(UserId $user): ?\DateTimeImmutable
    {
        $rhythm = $this->rhythm($user);
        if ($rhythm === null) {
            return null;
        }
        $entered = array_map(static fn(Month $month): string => $month->toString(), $this->statements->months($user));
        $time = $this->calendar->now();
        do {
            $time = $rhythm->nextAfter($time);
        } while (in_array($time->format('Y-m'), $entered, true));

        return $time;
    }

    /** Receives the reminder at this rhythm from now on, in this language; null: no more reminder. */
    public function choose(UserId $user, ?ReminderRhythm $rhythm, string $locale): void
    {
        if ($rhythm === null) {
            $this->reminders->delete($user);

            return;
        }
        $this->reminders->save($user, $rhythm, $locale === 'en' ? 'en' : 'fr', $this->calendar->now());
        $this->recordActivity($user);
    }

    /** An account changed: the span of the active accounts follows, if this owner receives the reminder. */
    #[AsEventListener]
    public function onAccountsChanged(AccountsChanged $event): void
    {
        if ($this->reminders->find($event->owner) !== null) {
            $this->recordActivity($event->owner);
        }
    }

    /** Span of the active accounts, read in session (they are encrypted) and kept for the reminders sent without it. */
    private function recordActivity(UserId $user): void
    {
        $activity = AccountActivity::of($this->accounts->all($user));
        $this->reminders->saveActivity($user, $activity->from, $activity->until);
    }

    public function canUnsubscribe(string $token): bool
    {
        return $this->reminders->existsWithUnsubscribeHash(self::hash($token));
    }

    /** Unsubscribes with the link of the last email; false if the link is unknown (already used, or replaced). */
    public function unsubscribe(string $token): bool
    {
        return $this->reminders->deleteByUnsubscribeHash(self::hash($token));
    }

    /** Sends the reminders due today; returns how many left. */
    public function sendDue(): int
    {
        $now = $this->calendar->now();
        $month = $this->calendar->currentMonth();
        $sent = 0;
        foreach ($this->reminders->waitingFor($month->toString()) as $due) {
            // The last time it came, if it was in this month: after a stop of the server, a single email, however late.
            $time = $due['rhythm']?->lastUntil($now);
            if ($time === null || !Month::fromDateTime($time)->equals($month) || $time->format(EntryReminderRepository::MOMENT) <= $due['handled_until']) {
                continue;
            }
            if ($this->subscriptions->access($due['user']) !== Access::Full) {
                continue;
            }
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $hash = self::hash($token);
            if (!$this->reminders->claim($due['user'], $time, $hash, $this->calendar->now()->getTimestamp())) {
                continue;
            }
            try {
                $delivered = $this->inLocale($due['locale'], fn(): bool => $this->mailer->sendNow($due['email'], t('Patrimeter : vos soldes %of_month% sont à saisir', ['%of_month%' => $month->ofLabel($due['locale'])]), 'entry_reminder', [
                    'month' => $month->label($due['locale']),
                    'of_month' => $month->ofLabel($due['locale']),
                    'entry_url' => $this->urls->generate('app_entry'),
                    'unsubscribe_url' => $this->urls->generate('app_reminder_unsubscribe', ['token' => $token]),
                    'streak' => $this->game->streakNudge($due['user'], $month),
                ], $due['locale']));
                if ($delivered) {
                    $this->reminders->markSent($due['user'], $time, $hash);
                    ++$sent;
                }
            } finally {
                $this->reminders->release($due['user'], $hash);
            }
        }

        return $sent;
    }

    /** @param callable(): bool $send */
    private function inLocale(string $locale, callable $send): bool
    {
        if (!$this->translator instanceof LocaleAwareInterface) {
            return $send();
        }
        $previous = $this->translator->getLocale();
        $this->translator->setLocale($locale);
        try {
            return $send();
        } finally {
            $this->translator->setLocale($previous);
        }
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
