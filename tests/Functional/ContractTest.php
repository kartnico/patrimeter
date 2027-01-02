<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Doctrine\DBAL\Connection;
use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Infrastructure\Persistence\SubscriptionRepository;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Subscription\Access;
use Patrimeter\Subscription\Subscriptions;
use Patrimeter\Subscription\SubscriptionStatus;
use Patrimeter\Tests\Support\FakeStripe;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\ReadingBrowser;
use Patrimeter\Tests\Support\TestAdmin;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the French consumer code asks a seller of subscriptions: an order that says it must be paid, a contract confirmed in
 * full by e-mail, fourteen days to go back on it, an online cancellation with its receipt, and a notice before a yearly
 * renewal. Stripe is simulated (FakeStripe); the clock is frozen on Sunday 15 November 2026.
 */
final class ContractTest extends FunctionalTestCase
{
    private const string TERMS = "CONDITIONS DE VENTE\n\n1. Qui vend\n\nFormulaire de rétractation";
    private const string PAGE = '/securite/abonnement';

    private FakeStripe $stripe;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->stripe = self::service(FakeStripe::class);
    }

    public function testTheTermsAreReadBeforeSubscribingEvenWithoutAnAccount(): void
    {
        $this->client->request('GET', '/inscription/conditions');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, 'nothing is sold');
        self::charge(['SUBSCRIPTION_TERMS' => "  CONDITIONS DE VENTE\r\n\r\n1. Qui vend <KARTZONE>  "]);

        $page = $this->client->request('GET', '/inscription');
        $this->client->click($page->selectLink('Lire les conditions de vente')->link());
        self::assertResponseIsSuccessful();
        self::assertSame("CONDITIONS DE VENTE\n\n1. Qui vend <KARTZONE>", $this->client->getCrawler()->filter('.plain-text')->text(normalizeWhitespace: false));
        self::assertSelectorNotExists('.plain-text[lang]');
        self::assertSelectorTextSame('.page-head a[href="/inscription"]', '‹ Créer un compte', 'back to where they are read');

        // No English text: the French one, said to be in French; then the English one.
        $this->submit('/langue', ['locale' => 'en', '_return' => '/connexion'], '/connexion');
        $this->client->request('GET', '/inscription/conditions');
        self::assertSelectorExists('.plain-text[lang="fr"]');
        self::assertNull(self::service(InstanceSettings::class)->save('SUBSCRIPTION_TERMS_EN', 'TERMS OF SALE'));
        $this->client->request('GET', '/inscription/conditions');
        self::assertSelectorTextSame('.plain-text', 'TERMS OF SALE');
    }

    /** At the foot of every page, signed in or not, as long as the instance sells something and says on what terms. */
    public function testTheTermsAreWithinReachOfEveryPage(): void
    {
        $terms = fn(string $path): array => $this->client->request('GET', $path)->filter('.app-footer a')->reduce(static fn(Crawler $link): bool => $link->text() === 'Conditions de vente')->extract(['href']);
        self::assertSame([], $terms('/connexion'), 'nothing is sold');
        self::charge();
        self::assertSame([], $terms('/connexion'), 'no terms yet');
        self::charge(['SUBSCRIPTION_TERMS_URL' => 'https://example.org/cgv']);
        self::assertSame(['https://example.org/cgv'], $terms('/connexion'));

        self::charge(['SUBSCRIPTION_TERMS' => self::TERMS]);
        foreach (['/connexion', '/inscription', '/mot-de-passe-oublie'] as $path) {
            self::assertSame(['/inscription/conditions'], $terms($path), $path);
        }
        $this->logIn();
        self::assertSame(['/inscription/conditions'], $terms(self::PAGE));
        $this->client->request('GET', '/inscription/conditions');
        self::assertSelectorTextSame('.page-head a[href="' . self::PAGE . '"]', '‹ Abonnement');
    }

    public function testTheOrderAsksToAcceptTheTermsAndSaysItMustBePaid(): void
    {
        self::charge(['SUBSCRIPTION_TERMS' => self::TERMS]);
        $this->logIn();
        $page = $this->client->request('GET', self::PAGE);
        self::assertSelectorTextContains('.plans-terms', 'J\'accepte les conditions de vente et je demande que l\'accès commence tout de suite. Lire les conditions de vente');
        self::assertSelectorExists('.plans-terms a[href="/inscription/conditions"]');
        self::assertSelectorTextContains('.subscription', 'Vous l\'arrêtez en ligne quand vous voulez');
        $this->client->submit($page->selectButton('S\'abonner avec obligation de paiement')->form());
        $this->client->followRedirect();
        self::assertStringContainsString('acceptez les conditions de vente', $this->flashes());
        self::assertSame([], $this->stripe->calls());
    }

    public function testTheContractIsConfirmedByEmailWithTheWholeTermsOnce(): void
    {
        $this->subscribe(['SUBSCRIPTION_TERMS' => self::TERMS, 'SUBSCRIPTION_TRIAL_DAYS' => '14'], 'trialing', '2026-11-29T11:00:00Z');

        $email = $this->onlyEmail('Patrimeter : votre abonnement est confirmé', self::EMAIL);
        foreach ([
            'Contrat : accès à Patrimeter sur localhost', 'Conclu le : 15/11/2026', 'Référence : sub_1', "Prix : 3,00\u{A0}€ par mois",
            'Premier paiement : le 29/11/2026, à la fin de l\'essai gratuit', 'Durée : payé chaque mois, jusqu\'à ce que vous résiliiez',
            // Fourteen days lead to Sunday 29: the next working day.
            'Jusqu\'au 30/11/2026 inclus, renoncez à ce contrat sans donner de raison',
            'http://localhost/securite/abonnement/renoncer', 'http://localhost/securite/abonnement/resilier', self::TERMS,
        ] as $sentence) {
            self::assertStringContainsString($sentence, $email);
        }

        $this->client->request('GET', self::PAGE);
        self::assertEmailCount(0, message: 'once for each contract');
    }

    /** Paid, but the browser never came back: the scheduled task reads the payment, and confirms the contract. */
    public function testTheContractIsConfirmedEvenIfTheUserDoesNotComeBack(): void
    {
        self::charge(['SUBSCRIPTION_TERMS_URL' => 'https://example.org/cgv']);
        self::service(UserRepository::class)->saveEmailLocale(self::owner(), 'en');
        $this->logIn();
        $this->pay();
        $this->stripe->pay(interval: 'year', until: '2027-11-15T11:00:00Z');
        self::clock()->sleep(3601);
        $subscriptions = self::service(Subscriptions::class);
        $subscriptions->reset();
        self::assertSame(1, $subscriptions->refreshDue());

        $email = $this->onlyEmail('Patrimeter: your subscription is confirmed', self::EMAIL);
        self::assertStringContainsString("Price: €30.00 a year\nNext payment: on 15 Nov 2027\nDuration: one year, renewed until you cancel", $email);
        self::assertStringContainsString('Terms of sale: https://example.org/cgv', $email);
    }

    /** Nowhere to write to for now: the contract is confirmed as soon as the e-mail can leave. */
    public function testAConfirmationThatCannotLeaveIsTriedAgain(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay();
        $owner = self::owner();
        $connection = self::service(Connection::class);
        $subscriptions = self::service(Subscriptions::class);
        foreach (['proprietaire' => 0, self::EMAIL => 1] as $address => $emails) {
            $connection->executeStatement('UPDATE users SET email = ? WHERE id = ?', [$address, $owner->value]);
            $subscriptions->reset();
            $subscriptions->refresh($owner);
            self::assertCount($emails, $this->sent('Patrimeter : votre abonnement est confirmé'), $address);
        }
    }

    public function testCancellingTakesANameASummaryAndAConfirmation(): void
    {
        $this->subscribe();
        $page = $this->client->request('GET', self::PAGE);
        $page = $this->client->click($page->selectLink('Résilier mon contrat')->link());
        self::assertSelectorTextSame('h1', 'Résilier mon contrat');
        $facts = $page->filter('.contract-facts')->text();
        self::assertStringContainsString('Accès à Patrimeter sur localhost, depuis le 15/11/2026', $facts);
        self::assertStringContainsString('Référence sub_1 Fin du contrat le 15/12/2026 Confirmation envoyée à ' . self::EMAIL, $facts);

        $this->client->submit($page->selectButton('Continuer')->form());
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#end-name[aria-invalid="true"]');
        $page = $this->client->submit($this->client->getCrawler()->selectButton('Continuer')->form(['name' => '  Camille <Martin>  ']));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.contract-facts', 'Nom et prénom Camille <Martin>');

        // The summary can be corrected, and nothing is done before the last button.
        $page = $this->client->submit($page->selectButton('Modifier')->form());
        self::assertInputValueSame('name', 'Camille <Martin>');
        $page = $this->client->submit($page->selectButton('Continuer')->form(['name' => 'Camille Martin']));
        self::assertFalse($this->atStripe('cancel_at_period_end'));
        $this->client->submit($page->selectButton('Notifier la résiliation')->form());
        self::assertResponseRedirects(self::PAGE, Response::HTTP_SEE_OTHER);

        $email = $this->onlyEmail('Patrimeter : votre résiliation est enregistrée', self::EMAIL);
        self::assertStringContainsString('envoyée le 15/11/2026 à 12:00', $email);
        self::assertStringContainsString("Référence : sub_1\nNom : Camille Martin\nFin du contrat : 15/12/2026", $email);
        self::assertTrue($this->atStripe('cancel_at_period_end'));
        $this->client->followRedirect();
        self::assertStringContainsString('Votre résiliation est enregistrée : un e-mail vous la confirme.', $this->flashes());
        self::assertSelectorTextContains('.subscription', 'Vous avez résilié le 15/11/2026 à 12:00. Votre accès s\'arrête le 15/12/2026. Aucun autre paiement n\'est prévu.');
        self::assertSame(Access::Full, self::service(Subscriptions::class)->access(self::owner()));

        // Only once; and the user may go on after all.
        $this->client->request('GET', '/securite/abonnement/resilier');
        self::assertResponseRedirects(self::PAGE);
        $page = $this->client->request('GET', self::PAGE);
        $this->client->submit($page->selectButton('Reprendre mon abonnement')->form());
        self::assertResponseRedirects(self::PAGE, Response::HTTP_SEE_OTHER);
        self::assertFalse($this->atStripe('cancel_at_period_end'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.subscription', 'Prochain paiement le 15/12/2026.');
        self::assertSelectorExists('a[href="/securite/abonnement/resilier"]');
    }

    /** The other way for Stripe to say that a subscription stops: a day of end, which going on takes away. */
    public function testGoingOnTakesAwayADayOfEnd(): void
    {
        $this->subscribe();
        $this->stripe->subscriptions['sub_1']['cancel_at'] = (new \DateTimeImmutable('2026-12-15T12:00:00Z'))->getTimestamp();
        $page = $this->client->request('GET', self::PAGE);
        $this->client->submit($page->selectButton('Reprendre mon abonnement')->form());
        self::assertNull($this->atStripe('cancel_at'));
        $this->stripe->down = true;
        $this->submit('/securite/abonnement/reprendre', [], self::PAGE);
        $this->client->followRedirect();
        self::assertStringContainsString('Le service de paiement ne répond pas', $this->flashes());
    }

    /** What a subscriber asks counts at once: Stripe, out of reach, learns it from the scheduled task. */
    public function testStripeIsToldLaterIfItDoesNotAnswer(): void
    {
        $this->subscribe();
        $this->stripe->down = true;
        $this->end('resilier', 'Notifier la résiliation');
        $this->onlyEmail('Patrimeter : votre résiliation est enregistrée', self::EMAIL);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.subscription', 'Votre accès s\'arrête le 15/12/2026');
        self::assertFalse($this->atStripe('cancel_at_period_end'));

        $this->stripe->down = false;
        $subscriptions = self::service(Subscriptions::class);
        $subscriptions->reset();
        self::assertSame(0, $subscriptions->refreshDue(), 'asked a moment ago');
        // Even with the mode switched off in the meantime.
        self::assertNull(self::service(InstanceSettings::class)->save('SUBSCRIPTION_ENABLED', '0'));
        self::clock()->sleep(3601);
        $subscriptions->reset();
        self::assertSame(1, $subscriptions->refreshDue());
        self::assertTrue($this->atStripe('cancel_at_period_end'));
        self::clock()->sleep(3601);
        $subscriptions->reset();
        self::assertSame(0, $subscriptions->refreshDue());
    }

    public function testGoingBackOnTheContractStopsItAtOnce(): void
    {
        self::createAccount('Livret A', 'livret_a');
        $this->subscribe(['ADMIN_EMAIL' => 'vendeur@example.test']);
        $page = $this->client->request('GET', self::PAGE);
        self::assertSelectorTextContains('.contract-withdrawal', 'Jusqu\'au 30/11/2026 inclus');
        self::assertCount(1, $page->selectLink('Renoncer au contrat ici'));
        $this->end('renoncer', 'Confirmer la rétractation');

        self::assertEmailCount(2);
        $emails = $this->emails();
        $toSeller = $emails['vendeur@example.test'] ?? self::fail('the seller is not told');
        self::assertSame('Patrimeter : un abonné a renoncé à son contrat', $toSeller['subject']);
        foreach (['Compte : ' . self::EMAIL, 'Nom : Camille Martin', 'Rétractation envoyée le : 15/11/2026 à 12:00', 'À faire au plus tard le 29/11/2026', 'https://dashboard.stripe.com/test/customers/cus_1'] as $sentence) {
            self::assertStringContainsString($sentence, $toSeller['body']);
        }
        $receipt = $emails[self::EMAIL] ?? self::fail('no receipt');
        self::assertSame('Patrimeter : votre rétractation est enregistrée', $receipt['subject']);
        foreach (['envoyée le 15/11/2026 à 12:00', 'Je renonce à mon contrat d\'accès à Patrimeter sur localhost.', 'Nom : Camille Martin', 'Contrat conclu le : 15/11/2026', 'Référence : sub_1', 'remboursé au plus tard le 29/11/2026'] as $sentence) {
            self::assertStringContainsString($sentence, $receipt['body']);
        }
        self::assertSame('canceled', $this->atStripe('status'));
        self::assertSame(Access::ReadOnly, self::service(Subscriptions::class)->access(self::owner()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.subscription', 'Vous avez renoncé à votre contrat le 15/11/2026 à 12:00.');
        self::assertSelectorNotExists('.contract-withdrawal');

        // The administrator sees what to pay back, for a month.
        $secret = TestAdmin::create(static::getContainer());
        $this->adminLogIn($secret);
        $this->client->request('GET', '/admin/reglages/abonnement');
        self::assertSelectorTextContains('.mode-withdrawals', self::EMAIL . ' · rembourser avant le 29/11/2026');
        self::assertSelectorExists('.mode-withdrawals a[href="https://dashboard.stripe.com/test/customers/cus_1"]');
        self::clock()->sleep(31 * 86_400);
        self::assertSame([], self::service(Subscriptions::class)->withdrawals());
    }

    /** Without any e-mail to confirm it, the page says to keep it: the request counts all the same. */
    public function testAReceiptThatCannotLeaveIsSaid(): void
    {
        $this->subscribe();
        foreach (['resilier' => ['Notifier la résiliation', 'Votre résiliation est enregistrée, mais'], 'renoncer' => ['Confirmer la rétractation', 'Votre rétractation est enregistrée, mais']] as $page => [$button, $message]) {
            $this->client->request('GET', "/securite/abonnement/$page");
            $summary = $this->client->submitForm('Continuer', ['name' => 'Camille Martin']);
            self::service(Connection::class)->executeStatement("UPDATE users SET email = 'proprietaire'");
            $this->client->submit($summary->selectButton($button)->form());
            self::service(Connection::class)->executeStatement('UPDATE users SET email = ?', [self::EMAIL]);
            self::assertResponseRedirects(self::PAGE);
            $this->client->followRedirect();
            self::assertStringContainsString($message, $this->flashes());
        }
    }

    /** Stripe out of reach: no access left here, and it is told until it has stopped the payments. */
    public function testAWithdrawalIsToldToStripeUntilItAnswers(): void
    {
        $this->subscribe();
        $this->stripe->failing = ['DELETE subscriptions/sub_1'];
        $this->end('renoncer', 'Confirmer la rétractation');
        $subscriptions = self::service(Subscriptions::class);
        self::assertSame(SubscriptionStatus::Ended, $subscriptions->of(self::owner())->status);
        self::clock()->sleep(3601);
        $subscriptions->reset();
        self::assertSame(0, $subscriptions->refreshDue());
        self::assertSame('active', $this->atStripe('status'));

        $this->stripe->failing = [];
        self::clock()->sleep(3601);
        $subscriptions->reset();
        self::assertSame(1, $subscriptions->refreshDue());
        self::assertSame('canceled', $this->atStripe('status'));
    }

    public function testTheTimeToGoBackComesToAnEnd(): void
    {
        $this->subscribe();
        // Monday 30 November, 23:00 in Paris, then an hour and a minute later.
        foreach ([15 * 86_400 + 11 * 3600 => true, 3660 => false] as $seconds => $open) {
            self::clock()->sleep($seconds);
            $this->logIn();
            $this->client->request('GET', self::PAGE);
            self::assertCount($open ? 1 : 0, $this->client->getCrawler()->filter('a[href="/securite/abonnement/renoncer"]'));
        }
        $this->client->request('GET', '/securite/abonnement/renoncer');
        self::assertResponseRedirects(self::PAGE);
        $this->client->followRedirect();
        self::assertStringContainsString('Le délai pour renoncer à ce contrat est passé. Vous pouvez toujours le résilier.', $this->flashes());
    }

    public function testAYearlyRenewalIsAnnouncedOnceAMonthAndAHalfBefore(): void
    {
        $this->subscribe(interval: 'year', until: '2027-11-15T11:00:00Z');
        $this->forgetEmails();
        $subscriptions = self::service(Subscriptions::class);
        // 46 days before, then 45, then the day after.
        foreach ([319 => null, 1 => '14/11/2027', 2 => null] as $days => $deadline) {
            self::clock()->sleep($days * 86_400);
            $subscriptions->reset();
            self::assertSame(1, $subscriptions->refreshDue());
            self::assertCount($deadline === null ? 0 : 1, $this->sent('Patrimeter : votre abonnement annuel se renouvelle bientôt'));
            if ($deadline !== null) {
                $email = $this->sent('Patrimeter : votre abonnement annuel se renouvelle bientôt')[0];
                self::assertStringContainsString("se renouvelle le 15/11/2027 pour un an, à 30,00\u{A0}€.", $email);
                self::assertStringContainsString("+-------------------------------------------------+\n| Date limite pour ne pas renouveler : $deadline |\n+-------------------------------------------------+", $email);
                self::assertStringContainsString('http://localhost/securite/abonnement/resilier', $email);
            }
            $this->forgetEmails();
        }

        // Renewed: the next year has its own notice; stopped, or paid every month, there is none.
        $this->stripe->subscriptions['sub_1']['items'] = ['data' => [['current_period_end' => (new \DateTimeImmutable('2027-10-20T11:00:00Z'))->getTimestamp(), 'price' => ['unit_amount' => 3000, 'recurring' => ['interval' => 'year']]]]];
        $subscriptions->refresh(self::owner());
        self::assertCount(1, $this->sent('Patrimeter : votre abonnement annuel se renouvelle bientôt'));
        foreach (['cancel_at_period_end' => true, 'status' => 'past_due'] as $field => $value) {
            self::service(SubscriptionRepository::class)->releaseRenewalNotice(self::owner());
            $before = $this->stripe->subscriptions['sub_1'];
            $this->stripe->subscriptions['sub_1'] = [$field => $value] + $before;
            $subscriptions->refresh(self::owner());
            self::assertCount(1, $this->sent('Patrimeter : votre abonnement annuel se renouvelle bientôt'), $field);
            $this->stripe->subscriptions['sub_1'] = $before;
        }
    }

    public function testTheAdministratorIsToldWhatTheLawAsks(): void
    {
        $secret = TestAdmin::create(static::getContainer());
        $this->adminLogIn($secret);
        self::charge(['STRIPE_SECRET_KEY' => FakeStripe::LIVE_KEY, 'SUBSCRIPTION_KEY' => FakeStripe::activationKey('localhost'), 'SMTP_ENABLED' => '0']);
        $this->client->request('GET', '/admin/reglages/abonnement');
        self::assertSelectorTextContains('section[aria-labelledby="mode-state"]', 'Les e-mails ne partent pas');
        self::assertSelectorTextContains('section[aria-labelledby="mode-state"]', 'Collez le texte de vos conditions de vente, à l\'étape 3');

        self::assertNull(self::service(InstanceSettings::class)->save('SMTP_ENABLED', '1'));
        $page = $this->client->request('GET', '/admin/reglages/abonnement');
        $this->client->submit($page->selectButton('Enregistrer')->form(['settings[SUBSCRIPTION_TERMS]' => "Première ligne\r\nDeuxième ligne"]));
        $this->client->followRedirect();
        self::assertSelectorNotExists('section[aria-labelledby="mode-state"] .flash-error');
        self::assertSame("Première ligne\nDeuxième ligne", self::service(InstanceSettings::class)->value('SUBSCRIPTION_TERMS'));
        $this->client->request('GET', '/admin');
        self::assertStringContainsString('Première ligne Deuxième ligne', $this->client->getCrawler()->filter('main')->text());
    }

    /** @param array<string, string> $settings */
    private function subscribe(array $settings = [], string $status = 'active', string $until = '2026-12-15T12:00:00Z', string $interval = 'month'): void
    {
        self::charge($settings);
        $this->logIn();
        $this->pay();
        $this->stripe->pay($status, $until, $interval);
        $this->client->request('GET', self::PAGE);
        self::assertResponseIsSuccessful();
    }

    /** @param array<string, string> $settings */
    private static function charge(array $settings = []): void
    {
        foreach ($settings + ['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY, 'SUBSCRIPTION_PRICE_MONTH' => '3', 'SUBSCRIPTION_PRICE_YEAR' => '30'] as $name => $value) {
            self::assertNull(self::service(InstanceSettings::class)->save($name, $value), $name);
        }
    }

    private function pay(): void
    {
        $page = $this->client->request('GET', self::PAGE);
        $form = $page->filter('form[action="/securite/abonnement/payer"]')->form();
        if ($form->has('terms')) {
            $form->setValues(['terms' => '1']);
        }
        $this->client->submit($form);
        self::assertResponseIsSuccessful();
    }

    /** The two pages of a way out, up to its last button. */
    private function end(string $page, string $button): void
    {
        $this->client->request('GET', "/securite/abonnement/$page");
        $summary = $this->client->submitForm('Continuer', ['name' => 'Camille Martin']);
        $this->client->submit($summary->selectButton($button)->form());
        self::assertResponseRedirects(self::PAGE, Response::HTTP_SEE_OTHER);
    }

    /** Text of the only e-mail of the last request. */
    private function onlyEmail(string $subject, string $to): string
    {
        self::assertEmailCount(1);
        $emails = $this->emails();
        self::assertSame([$to], array_keys($emails));
        self::assertSame($subject, $emails[$to]['subject']);

        return $emails[$to]['body'];
    }

    /** @return array<string, array{subject: string, body: string}> by recipient */
    private function emails(): array
    {
        $emails = [];
        foreach (self::getMailerMessages() as $message) {
            self::assertInstanceOf(TemplatedEmail::class, $message);
            $emails[$message->getTo()[0]->getAddress()] = ['subject' => (string) $message->getSubject(), 'body' => ReadingBrowser::plain((string) $message->getTextBody())];
        }

        return $emails;
    }

    private function forgetEmails(): void
    {
        static::getContainer()->get('mailer.message_logger_listener')->reset();
    }

    /** What Stripe knows of the subscription. */
    private function atStripe(string $field): mixed
    {
        return $this->stripe->subscriptions['sub_1'][$field] ?? null;
    }

    /** @return list<string> texts of the e-mails sent with this subject */
    private function sent(string $subject): array
    {
        $texts = [];
        foreach (self::getMailerMessages() as $message) {
            if ($message instanceof TemplatedEmail && $message->getSubject() === $subject) {
                $texts[] = ReadingBrowser::plain((string) $message->getTextBody());
            }
        }

        return $texts;
    }
}
