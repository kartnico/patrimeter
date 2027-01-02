<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Game\Game;
use Patrimeter\Application\Reminder\EntryReminders;
use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\ReminderRhythm;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Mail\MailDelivery;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\EntryReminderRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\ReadingBrowser;
use Patrimeter\Tests\Support\TestUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;

/**
 * Email reminder to enter the balances (clock frozen on Sunday 2026-11-15): its rhythm chosen in the profile, sent on its
 * days while the month is not entered, without any amount, and unsubscribed through the link of the email.
 */
final class ReminderTest extends FunctionalTestCase
{
    public function testTheReminderIsChosenInTheProfile(): void
    {
        $this->logIn();
        $crawler = $this->client->request('GET', '/securite');
        self::assertSame('never', $crawler->filter('input[name="rhythm"][checked]')->attr('value'));
        self::assertSame(['25', '1', '1', '9'], $crawler->filter('.reminder-lists option[selected]')->each(static fn($option): string => (string) $option->attr('value')), 'the 25th, the first Monday, at nine');
        self::assertSelectorNotExists('.reminder-next');

        $form = $crawler->filter('.reminder-form')->form();
        $this->client->submit($form, ['rhythm' => 'weekday', 'rank' => '1', 'weekday' => '1', 'hour' => '18']);
        self::assertResponseRedirects('/securite#reminder-title', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Rappel enregistré : un e-mail le 1er lundi de chaque mois, vers 18 h, si les soldes du mois ne sont pas saisis.', $this->flashes());
        self::assertSame('weekday', $crawler->filter('input[name="rhythm"][checked]')->attr('value'));
        self::assertSelectorTextSame('.reminder-next', 'Prochain rappel : lundi 07/12/2026, vers 18 h.');

        $this->client->submit($form, ['rhythm' => 'never']);
        self::assertStringContainsString('Plus de rappel par e-mail.', $this->client->followRedirect()->filter('.flash-success')->text());
        self::assertNull(self::service(EntryReminders::class)->rhythm(self::owner()));
    }

    /** @return iterable<string, array{array<string, string>, string, string, string, string}> what the form sends, the rhythm kept, its sentences, the day of the next reminder */
    public static function rhythms(): iterable
    {
        yield 'a date' => [['rhythm' => 'date', 'date' => '1'], 'date:1', 'le 1er de chaque mois', 'on the 1st of each month', 'mardi 01/12/2026'];
        yield 'another date' => [['rhythm' => 'date', 'date' => '20'], 'date:20', 'le 20 de chaque mois', 'on day 20 of each month', 'vendredi 20/11/2026'];
        yield 'the last day' => [['rhythm' => 'date', 'date' => 'last'], 'date:last', 'le dernier jour de chaque mois', 'on the last day of each month', 'lundi 30/11/2026'];
        yield 'the last Friday' => [['rhythm' => 'weekday', 'rank' => 'last', 'weekday' => '5'], 'weekday:last:5', 'le dernier vendredi de chaque mois', 'on the last Friday of each month', 'vendredi 27/11/2026'];
        yield 'the third Sunday, today but earlier' => [['rhythm' => 'weekday', 'rank' => '3', 'weekday' => '7'], 'weekday:3:7', 'le 3e dimanche de chaque mois', 'on the third Sunday of each month', 'dimanche 20/12/2026'];
        yield 'every Monday' => [['rhythm' => 'week', 'weekday' => '1'], 'week:1', 'tous les lundis', 'every Monday', 'lundi 16/11/2026'];
    }

    /** @param array<string, string> $sent */
    #[DataProvider('rhythms')]
    public function testEachRhythmIsSaidInAFullSentence(array $sent, string $code, string $french, string $english, string $next): void
    {
        $this->logIn();
        $this->submit('/securite/rappel', $sent + ['hour' => '9'], '/securite');
        $this->client->followRedirect();
        self::assertSelectorTextSame('.reminder-next', "Prochain rappel : $next, vers 9 h.");
        self::assertStringContainsString("un e-mail $french, vers 9 h", $this->flashes());
        self::assertSame($code, self::service(EntryReminders::class)->rhythm(self::owner())?->code());

        $this->submit('/langue', ['locale' => 'en', '_return' => '/securite'], '/securite');
        $this->submit('/securite/rappel', $sent + ['hour' => '9'], '/securite');
        $this->client->followRedirect();
        self::assertStringContainsString("an email $english, around 9:00", $this->flashes());
    }

    public function testAChoiceThatIsNotOfferedChangesNothing(): void
    {
        $this->logIn();
        $this->submit('/securite/rappel', ['rhythm' => 'week', 'weekday' => '1', 'hour' => '9'], '/securite');
        foreach ([['rhythm' => 'date', 'date' => '31', 'hour' => '9'], ['rhythm' => 'week', 'weekday' => '1', 'hour' => '3'], ['rhythm' => 'week', 'weekday' => '1'], ['enabled' => '1', 'day' => '10'], []] as $sent) {
            $this->submit('/securite/rappel', $sent, '/securite');
            self::assertStringContainsString('Choisissez quand recevoir le rappel.', $this->client->followRedirect()->filter('.flash-error')->text());
        }
        self::assertSame('week:1', self::service(EntryReminders::class)->rhythm(self::owner())?->code());
    }

    public function testTheNextReminderSkipsAMonthAlreadyEntered(): void
    {
        $account = self::createAccount('Livret', 'livret_a', '2025-01-01');
        self::remind(self::owner(), 'week:1');
        self::service(StatementRepository::class)->save(self::owner(), $account, Month::fromString('2026-11'), 100);

        self::assertSame('2026-12-07 09:00', self::service(EntryReminders::class)->next(self::owner())?->format('Y-m-d H:i'));
        self::assertNull(self::service(EntryReminders::class)->next(TestUsers::create(static::getContainer(), 'sans-rappel@example.test')));
    }

    public function testAnAccountWithALoginIsOfferedNoEmailSetting(): void
    {
        TestUsers::create(static::getContainer(), 'nico');
        $this->logIn('nico');
        $this->client->request('GET', '/securite');

        self::assertSelectorExists('#delete-account-title');
        self::assertSelectorNotExists('#reminder-title', 'no address to send the reminder to');
        self::assertSelectorNotExists('#email-locale-title');
    }

    public function testAServerThatSendsNoEmailOffersNoEmailSetting(): void
    {
        self::getContainer()->set(MailDelivery::class, new MailDelivery(null, self::service(InstanceSettings::class)));
        $this->logIn();
        $this->client->request('GET', '/securite');

        self::assertSelectorExists('#delete-account-title');
        self::assertSelectorNotExists('#reminder-title');
        self::assertSelectorNotExists('#email-locale-title');
    }

    public function testTheReminderLeavesOnceFromItsDayIfTheMonthIsNotEntered(): void
    {
        self::createAccount('Compte courant', 'compte_courant', '2025-01-01');
        $reminders = self::service(EntryReminders::class);
        self::remind(self::owner(), 'date:10');
        self::remind(TestUsers::create(static::getContainer(), 'plus-tard@example.test'), 'date:20');
        $entered = TestUsers::create(static::getContainer(), 'deja-saisi@example.test');
        self::remind($entered, 'date:1', 'en');
        $account = self::createAccount('Livret', 'livret_a', '2025-01-01', $entered);
        self::service(StatementRepository::class)->save($entered, $account, Month::fromString('2026-11'), 123_456);

        self::assertSame(1, $reminders->sendDue());
        $messages = self::getMailerMessages();
        self::assertCount(1, $messages);
        $email = $messages[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(TestUsers::EMAIL, $email->getTo()[0]->getAddress());
        self::assertSame('Patrimeter : vos soldes de novembre 2026 sont à saisir', $email->getSubject());
        $body = (string) $email->getTextBody();
        self::assertStringContainsString('/saisie', $body);
        self::assertMatchesRegularExpression('#/rappel/desabonnement/[A-Za-z0-9_-]{43}#', $body);
        self::assertStringNotContainsString('€', $body, 'no amount');

        self::assertSame(0, $reminders->sendDue(), 'once a month');
        self::clock()->modify('2026-12-09 12:00:00');
        self::assertSame(1, $reminders->sendDue(), 'December: the one of the 1st, whose November was entered');
        self::clock()->modify('2026-12-10 09:00:00');
        self::assertSame(1, $reminders->sendDue(), 'then the one of the 10th again');
    }

    public function testEveryWeekUntilTheMonthIsEntered(): void
    {
        $account = self::createAccount('Compte courant', 'compte_courant', '2025-01-01');
        $reminders = self::service(EntryReminders::class);
        self::remind(self::owner(), 'week:1');
        $sent = [];
        foreach (['2026-11-15 12:00', '2026-11-15 13:00', '2026-11-16 08:00', '2026-11-16 09:00', '2026-11-16 10:00', '2026-11-23 09:00', '2026-11-29 23:00'] as $moment) {
            self::clock()->modify($moment);
            $sent[$moment] = $reminders->sendDue();
        }
        self::assertSame(['2026-11-15 12:00', '2026-11-16 09:00', '2026-11-23 09:00'], array_keys(array_filter($sent, static fn(int $emails): bool => $emails > 0)), 'late for the 9th, then on each Monday');

        self::service(StatementRepository::class)->save(self::owner(), $account, Month::fromString('2026-11'), 100);
        self::clock()->modify('2026-11-30 09:00');
        self::assertSame(0, $reminders->sendDue(), 'November is entered');
        self::clock()->modify('2026-12-01 09:00');
        self::assertSame(0, $reminders->sendDue(), 'the last Monday was in November');
        self::clock()->modify('2026-12-07 09:00');
        self::assertSame(1, $reminders->sendDue());
    }

    /** What is chosen starts now: no email at once for a day already gone. */
    public function testAChoiceSendsNothingForTheDaysBeforeIt(): void
    {
        self::createAccount('Compte courant', 'compte_courant', '2025-01-01');
        $reminders = self::service(EntryReminders::class);
        $reminders->choose(self::owner(), ReminderRhythm::tryFrom('date:10', 9), 'fr');

        self::assertSame(0, $reminders->sendDue());
        self::clock()->modify('2026-12-10 09:30:00');
        self::assertSame(1, $reminders->sendDue());
    }

    public function testAFailedTransportCanBeRetriedWithoutCountingTheFailure(): void
    {
        self::createAccount('Compte courant', 'compte_courant', '2025-01-01');
        $reminders = self::service(EntryReminders::class);
        self::remind(self::owner(), 'date:10');
        $events = self::service(\Symfony\Component\EventDispatcher\EventDispatcherInterface::class);
        $fail = static function (): never {
            throw new \Symfony\Component\Mailer\Exception\TransportException('Test failure');
        };
        $events->addListener(\Symfony\Component\Mailer\Event\MessageEvent::class, $fail);
        try {
            self::assertSame(0, $reminders->sendDue());
        } finally {
            $events->removeListener(\Symfony\Component\Mailer\Event\MessageEvent::class, $fail);
        }
        self::assertSame(1, $reminders->sendDue());
        self::assertSame(0, $reminders->sendDue());
    }

    public function testTheReminderOfTheDayWaitsForItsHour(): void
    {
        self::createAccount('Compte courant', 'compte_courant', '2025-01-01');
        $reminders = self::service(EntryReminders::class);
        self::remind(self::owner(), 'date:15', hour: 18);
        self::clock()->modify('2026-11-15 17:59:00');
        self::assertSame(0, $reminders->sendDue());
        self::clock()->modify('2026-11-15 18:00:00');
        self::assertSame(1, $reminders->sendDue());
    }

    public function testTheReminderOfAnEarlierDayLeavesBeforeNine(): void
    {
        self::createAccount('Compte courant', 'compte_courant', '2025-01-01');
        $reminders = self::service(EntryReminders::class);
        self::remind(self::owner(), 'date:14');
        self::clock()->modify('2026-11-15 07:00:00');
        self::assertSame(1, $reminders->sendDue());
    }

    public function testTheProfileGivesTheSenderOfTheReminder(): void
    {
        $this->logIn();
        $this->client->request('GET', '/securite');
        self::assertSelectorTextContains('#reminder-title ~ .hint', 'Expéditeur : patrimeter@localhost');
    }

    public function testTheLinkOfTheEmailUnsubscribesWithoutSigningIn(): void
    {
        self::createAccount('Compte courant', 'compte_courant', '2025-01-01');
        $reminders = self::service(EntryReminders::class);
        self::remind(self::owner(), 'date:1', 'en');
        $reminders->sendDue();
        $message = self::getMailerMessages()[0] ?? null;
        self::assertInstanceOf(Email::class, $message);
        self::assertSame('Patrimeter: your balances of November 2026 are to be entered', $message->getSubject(), 'in the language chosen');
        self::assertSame(1, preg_match('#(/rappel/desabonnement/[A-Za-z0-9_-]{43})#', (string) $message->getTextBody(), $link));
        $path = $link[1];

        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertNotNull($reminders->rhythm(self::owner()), 'the page alone unsubscribes nobody');
        $this->client->submit($crawler->selectButton('Ne plus recevoir le rappel')->form());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('C\'est fait', $this->client->getCrawler()->filter('main')->text());
        self::assertNull($reminders->rhythm(self::owner()));

        $this->submit($path, [], $path);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->client->request('GET', '/rappel/desabonnement/' . str_repeat('A', 43));
        self::assertStringContainsString('Ce lien n\'est plus valable', $this->client->getCrawler()->filter('main')->text());
    }

    public function testNoReminderWhenNoAccountIsActiveInTheMonth(): void
    {
        $reminders = self::service(EntryReminders::class);
        // Closed in October: nothing to enter in November. Opened in January: nothing yet.
        $closed = self::createAccount('Ancien livret', 'livret_a', '2024-01-01');
        self::service(AccountRepository::class)->archive(self::owner(), $closed, '2026-10-15');
        self::remind(self::owner(), 'date:10');
        $future = TestUsers::create(static::getContainer(), 'futur@example.test');
        self::remind($future, 'date:10');
        self::createAccount('Livret', 'livret_a', '2027-01-04', $future);
        self::remind(TestUsers::create(static::getContainer(), 'sans-compte@example.test'), 'date:10');

        self::assertSame(0, $reminders->sendDue());

        // Reopened: the span follows the change of the account, and the reminder leaves.
        self::service(AccountRepository::class)->unarchive(self::owner(), $closed);
        self::assertSame(1, $reminders->sendDue());
        $email = self::getMailerMessages()[0] ?? null;
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(TestUsers::EMAIL, $email->getTo()[0]->getAddress());
    }

    public function testAReminderChosenBeforeTheSpanWasRecordedStillLeaves(): void
    {
        // A reminder kept from 3.6 (span unknown until the next account change): sent as before.
        self::service(EntryReminderRepository::class)->save(self::owner(), self::rhythm('date:10'), 'fr', new \DateTimeImmutable('2026-11-01'));

        self::assertSame(1, self::service(EntryReminders::class)->sendDue());
    }

    public function testTheWealthPagePointsOutAMonthNotEnteredFromThe20th(): void
    {
        $account = self::createAccount('Livret', 'livret_a', '2025-01-01');
        self::service(StatementRepository::class)->save(self::owner(), $account, Month::fromString('2026-10'), 100_000);
        $this->logIn();
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('.entry-due', 'the 15th: too early');

        // Ten days later: the session has expired, sign in again.
        self::clock()->modify('+10 days');
        $this->client->getCookieJar()->clear();
        $this->logIn();
        $crawler = $this->client->request('GET', '/');
        self::assertStringContainsString('Les soldes de novembre 2026 ne sont pas encore saisis.', $crawler->filter('.entry-due')->text());
        $this->client->request('GET', '/?mois=2026-10');
        self::assertSelectorNotExists('.entry-due', 'only for the current month');

        // Closed in October: nothing to enter in November, neither in the page nor in the navigation.
        self::service(AccountRepository::class)->archive(self::owner(), $account, '2026-10-31');
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('.entry-due');
        self::assertSelectorNotExists('nav.nav a.needs-entry');
    }

    public function testTheReminderGivesTheStreakAndTheNextStarWithoutAnyAmount(): void
    {
        $account = self::createAccount('Livret A', 'livret_a', '2025-01-01');
        foreach (['2026-09', '2026-10'] as $month) {
            self::service(StatementRepository::class)->save(self::owner(), $account, Month::fromString($month), 500_000);
        }
        $reminders = self::service(EntryReminders::class);
        self::remind(self::owner(), 'date:10');

        self::assertSame(1, $reminders->sendDue());
        $body = ReadingBrowser::plain((string) self::lastEmail()->getTextBody());
        self::assertStringContainsString('Série de saisies : 2 mois de suite.', $body);
        self::assertStringContainsString('En saisissant novembre 2026, votre série passe à 3 mois : une nouvelle étoile du défi « Mois de suite ».', $body);
        self::assertStringContainsString('ce n\'est pas un conseil en investissement', $body);
        self::assertStringNotContainsString('5 000', $body, 'no amount');
        self::assertStringNotContainsString('€', $body, 'no amount');
    }

    public function testTheReminderInEnglishCountsTheMonths(): void
    {
        $account = self::createAccount('Livret A', 'livret_a', '2025-01-01');
        self::service(StatementRepository::class)->save(self::owner(), $account, Month::fromString('2026-10'), 500_000);
        self::remind(self::owner(), 'date:10', 'en');

        self::service(EntryReminders::class)->sendDue();
        $body = ReadingBrowser::plain((string) self::lastEmail()->getTextBody());
        self::assertStringContainsString('Entry streak: 1 month in a row.', $body);
        self::assertStringContainsString('By entering November 2026, your streak goes up to 2 months; next star at 3 months in a row.', $body);
    }

    public function testWithoutTheChallengesTheReminderSaysNothingOfThem(): void
    {
        self::createAccount('Compte courant', 'compte_courant', '2025-01-01');
        self::service(Game::class)->setEnabled(self::owner(), false);
        self::remind(self::owner(), 'date:10');

        self::service(EntryReminders::class)->sendDue();
        $body = ReadingBrowser::plain((string) self::lastEmail()->getTextBody());
        self::assertStringNotContainsString('série', $body);
        self::assertStringNotContainsString('conseil en investissement', $body);
    }

    /** A reminder chosen at the beginning of the month: the clock then comes back to the moment of the test. */
    private static function remind(UserId $user, string $code, string $locale = 'fr', int $hour = 9): void
    {
        $now = self::clock()->now()->format('Y-m-d H:i:s');
        self::clock()->modify('2026-11-01 00:00:00');
        self::service(EntryReminders::class)->choose($user, self::rhythm($code, $hour), $locale);
        self::clock()->modify($now);
    }

    private static function rhythm(string $code, int $hour = 9): ReminderRhythm
    {
        return ReminderRhythm::tryFrom($code, $hour) ?? throw new \LogicException($code);
    }

    private static function lastEmail(): Email
    {
        $messages = self::getMailerMessages();
        $email = end($messages);
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }

    public function testADemoAccountNeverReceivesAReminder(): void
    {
        $this->submit('/demo', [], '/connexion');
        $demo = self::queryInt('SELECT COUNT(*) FROM demo_accounts');
        self::assertSame(1, $demo);
        $id = self::service(\Doctrine\DBAL\Connection::class)->fetchOne('SELECT user_id FROM demo_accounts');
        self::assertIsString($id);
        self::remind(UserId::fromString($id), 'date:1');

        self::assertSame(0, self::service(EntryReminders::class)->sendDue());
    }
}
