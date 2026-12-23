<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Reminder\EntryReminders;
use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Subscription\Access;
use Patrimeter\Subscription\Subscriptions;
use Patrimeter\Subscription\SubscriptionStatus;
use Patrimeter\Tests\Support\FakeStripe;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Instance that charges for its access: the user is taken to Stripe before anything else, uses the application while the
 * subscription runs, then keeps their data in read only. Stripe is simulated (FakeStripe).
 */
final class SubscriptionTest extends FunctionalTestCase
{
    private FakeStripe $stripe;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->stripe = self::service(FakeStripe::class);
    }

    public function testWithoutTheModeNothingChanges(): void
    {
        $this->logIn();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/securite/abonnement"]');
        $this->client->request('GET', '/securite/abonnement');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame([], $this->stripe->calls());
    }

    public function testANewUserPaysOnStripeThenUsesTheApplication(): void
    {
        self::charge(['SUBSCRIPTION_TRIAL_DAYS' => '14', 'SUBSCRIPTION_TERMS_URL' => 'https://example.org/cgv']);
        $this->logIn();
        foreach (['/', '/saisie', '/budget', '/donnees'] as $page) {
            $this->client->request('GET', $page);
            self::assertResponseRedirects('/securite/abonnement', Response::HTTP_SEE_OTHER, $page);
        }
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.subscription', "3,00\u{A0}€ par mois");
        self::assertSelectorTextContains('.subscription', "30,00\u{A0}€ par an");
        self::assertSelectorTextContains('.subscription', 'Les 14 premiers jours sont gratuits');
        self::assertSelectorNotExists('nav.nav', 'no menu before the subscription');
        self::assertSame([], $this->stripe->calls(), 'nothing to ask Stripe about a user who never paid');

        $this->client->submit($page->selectButton('Continuer vers le paiement')->form(['period' => 'year']));
        self::assertStringContainsString('acceptez les conditions de vente', $this->followedFlashes());

        $page = $this->client->getCrawler();
        $this->client->submit($page->selectButton('Continuer vers le paiement')->form(['period' => 'year', 'terms' => '1']));
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('meta[http-equiv="refresh"][content="0; url=https://checkout.stripe.com/c/pay/cs_test_1"]');
        $sent = $this->stripe->requests[0]['parameters'];
        self::assertSame(self::EMAIL, $sent['customer_email']);
        self::assertSame(['trial_period_days' => '14'], $sent['subscription_data']);
        self::assertIsArray($sent['line_items']);
        self::assertSame([['quantity' => '1', 'price_data' => ['currency' => 'eur', 'unit_amount' => '3000', 'recurring' => ['interval' => 'year'], 'product_data' => ['name' => 'Patrimeter']]]], $sent['line_items']);
        self::assertSame('http://localhost/securite/abonnement/retour', $sent['success_url']);

        // Not paid yet: still nothing but this page.
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/securite/abonnement');

        $this->stripe->pay('trialing', '2026-11-29T12:00:00Z');
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Essai gratuit');
        self::assertSelectorTextContains('.subscription', 'Premier paiement le 29/11/2026');
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav.nav');
        self::assertSelectorNotExists('.flash');
    }

    /** The cookie of the session does not come along from another site: a page without a session, that leads on. */
    public function testTheWayBackFromStripeNeedsNoSession(): void
    {
        self::charge();
        $this->client->request('GET', '/securite/abonnement/retour');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('meta[http-equiv="refresh"][content="0; url=/securite/abonnement"]');
        self::assertSame([], $this->client->getResponse()->headers->getCookies(), 'the session in progress is not replaced');
    }

    public function testOpeningThePaymentAgainClosesTheFirstPageAndNeverChargesTwice(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->pay();
        self::assertSame(['expired', 'open'], array_column($this->stripe->checkouts, 'status'));

        // Paid in another tab: the button of the first one leads back to the subscription.
        $page = $this->client->request('GET', '/securite/abonnement');
        $this->stripe->pay();
        $this->client->submit($page->selectButton('Continuer vers le paiement')->form());
        self::assertResponseRedirects('/securite/abonnement');
        self::assertCount(2, $this->stripe->checkouts);
    }

    public function testOnceOverTheDataCanStillBeReadAndExportedButNotChanged(): void
    {
        self::charge();
        $account = self::createAccount('Livret A', 'livret_a');
        $this->logIn();
        $this->pay();
        $subscription = $this->stripe->pay();
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('.subscription', 'Prochain paiement le 15/12/2026');

        $this->stripe->subscriptions[$subscription]['cancel_at_period_end'] = true;
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('.subscription', 'Votre accès s\'arrête le 15/12/2026');

        $this->stripe->subscriptions[$subscription]['status'] = 'canceled';
        $page = $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Votre abonnement est terminé');
        self::assertCount(1, $page->selectButton('Voir mes factures'));
        self::assertSelectorTextNotContains('.subscription', 'gratuit', 'the free trial is for a first subscription only');

        $this->client->request('GET', "/comptes/$account");
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash-error', 'vos données restent consultables');
        $this->submit("/comptes/$account/releves", ['month' => '2026-11', 'amount' => '100'], '/comptes');
        self::assertResponseRedirects('/securite/abonnement', Response::HTTP_SEE_OTHER);
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM statements'));

        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/donnees'], '/donnees');
        $this->submit('/donnees/export', [], '/donnees');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Livret A', $this->body());
    }

    public function testAFailedPaymentKeepsTheAccessWhileStripeTriesAgain(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay('past_due');
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Paiement en retard');
        $this->client->request('GET', '/saisie');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash-error', 'Mettez votre carte à jour');

        $page = $this->client->request('GET', '/securite/abonnement');
        $this->client->submit($page->selectButton('Gérer mon abonnement')->form());
        self::assertSelectorExists('meta[http-equiv="refresh"][content="0; url=https://billing.stripe.com/p/session/test"]');
    }

    public function testStripeUnreachableIsSaidWithoutLosingTheAccess(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay();
        $this->client->request('GET', '/securite/abonnement');
        $this->stripe->down = true;
        $this->client->request('GET', '/securite/abonnement');
        self::assertStringContainsString('Le service de paiement ne répond pas', $this->flashes());
        self::assertSelectorTextContains('#subscription-title', 'Abonnement actif');
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
    }

    /** Deleting the account stops the payments first; if Stripe does not answer, nothing is deleted. */
    public function testDeletingTheAccountStopsThePayments(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $subscription = $this->stripe->pay();
        $this->client->request('GET', '/securite/abonnement');
        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/securite'], '/securite');

        $this->stripe->down = true;
        $this->submit('/securite/supprimer-le-compte', ['confirm_email' => self::EMAIL], '/securite');
        self::assertStringContainsString('Votre abonnement n\'a pas pu être arrêté', $this->followedFlashes());
        self::assertTrue(self::service(UserRepository::class)->emailExists(self::EMAIL));

        $this->stripe->down = false;
        $this->submit('/securite/supprimer-le-compte', ['confirm_email' => self::EMAIL], '/securite');
        self::assertFalse(self::service(UserRepository::class)->emailExists(self::EMAIL));
        self::assertSame('canceled', $this->stripe->subscriptions[$subscription]['status']);
    }

    /** Someone who does not want to pay can still leave. */
    public function testAUserWhoNeverPaidCanDeleteTheirAccount(): void
    {
        self::charge();
        $this->logIn();
        $page = $this->client->request('GET', '/securite/abonnement');
        self::assertCount(1, $page->filter('a[href="/securite"]')->reduce(static fn($link): bool => $link->text() === 'Gérer ou supprimer mon compte'));
        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/securite'], '/securite');
        $this->submit('/securite/supprimer-le-compte', ['confirm_email' => self::EMAIL], '/securite');
        self::assertFalse(self::service(UserRepository::class)->emailExists(self::EMAIL));
    }

    public function testTheScheduledTaskReadsTheSubscriptionsAgain(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $subscription = $this->stripe->pay();
        $subscriptions = self::service(Subscriptions::class);
        $this->stripe->calls();
        self::assertSame(0, $subscriptions->refreshDue(), 'the payment page has just been opened');

        // Paid, but the browser never came back: seen within the hour.
        self::clock()->sleep(3601);
        $subscriptions->reset();
        self::assertSame(1, $subscriptions->refreshDue());
        self::assertSame(Access::Full, $subscriptions->access(self::owner()));
        self::assertSame(0, $subscriptions->refreshDue());

        $this->stripe->subscriptions[$subscription]['status'] = 'unpaid';
        self::clock()->sleep(24 * 3600);
        $subscriptions->reset();
        self::assertSame(1, $subscriptions->refreshDue());
        self::assertSame(Access::ReadOnly, $subscriptions->access(self::owner()));
    }

    /** The test key replaced by the live one: the subscriptions of the tests are unknown there, and give nothing. */
    public function testASubscriptionUnknownToStripeIsOver(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay();
        $this->client->request('GET', '/securite/abonnement');
        $this->stripe->subscriptions = [];
        self::assertSame(SubscriptionStatus::Ended, self::service(Subscriptions::class)->refresh(self::owner())->status);
    }

    /** Back on the page before paying: the payment page stays known, next to the subscription that is over. */
    public function testAUserSubscribesAgain(): void
    {
        self::charge(['SUBSCRIPTION_TRIAL_DAYS' => '14']);
        $this->logIn();
        $this->pay();
        $first = $this->stripe->pay('canceled');
        $this->client->request('GET', '/securite/abonnement');
        $this->stripe->calls();
        $this->pay();
        $sent = [];
        foreach ($this->stripe->requests as $request) {
            $sent = $request['path'] === 'checkout/sessions' ? $request['parameters'] : $sent;
        }
        self::assertSame('cus_1', $sent['customer'], 'same customer, whose card and invoices Stripe knows');
        self::assertArrayNotHasKey('customer_email', $sent);
        self::assertArrayNotHasKey('subscription_data', $sent, 'the trial is for a first subscription');
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Votre abonnement est terminé');

        self::assertNotSame($first, $this->stripe->pay());
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Abonnement actif');
    }

    /** Access offered while a payment page was open: if the user pays all the same, the subscription is known. */
    public function testAnOfferedAccessDoesNotHideAPayment(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $subscriptions = self::service(Subscriptions::class);
        $subscriptions->offer(self::owner(), true);
        self::assertSame(SubscriptionStatus::Free, $subscriptions->refresh(self::owner())->status);
        $this->stripe->pay();
        self::assertSame(SubscriptionStatus::Active, $subscriptions->refresh(self::owner())->status);
    }

    public function testAnUnpaidUserGetsNoMonthlyReminder(): void
    {
        $reminders = self::service(EntryReminders::class);
        self::createAccount('Livret A', 'livret_a');
        $reminders->choose(self::owner(), 15, 'fr');
        self::charge();
        self::assertSame(0, $reminders->sendDue());
        self::service(Subscriptions::class)->offer(self::owner(), true);
        self::assertSame(1, $reminders->sendDue());
    }

    public function testTheDemonstrationStaysFree(): void
    {
        self::charge();
        $this->submit('/demo', [], '/connexion');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/securite/abonnement"]');
    }

    public function testTheRegistrationPageSaysThePrice(): void
    {
        self::charge(['SUBSCRIPTION_TRIAL_DAYS' => '14']);
        $this->client->request('GET', '/inscription');
        self::assertSelectorTextContains('.flash', "L'accès à cette instance est payant : 3,00\u{A0}€ par mois, 30,00\u{A0}€ par an. Les 14 premiers jours sont gratuits.");
    }

    /** @param array<string, string> $settings */
    private static function charge(array $settings = []): void
    {
        $service = self::service(InstanceSettings::class);
        foreach ($settings + ['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY, 'SUBSCRIPTION_PRICE_MONTH' => '3', 'SUBSCRIPTION_PRICE_YEAR' => '30'] as $name => $value) {
            self::assertNull($service->save($name, $value), $name);
        }
    }

    /** Payment page opened from the subscription page, first plan. */
    private function pay(): void
    {
        $page = $this->client->request('GET', '/securite/abonnement');
        $this->client->submit($page->selectButton('Continuer vers le paiement')->form());
        self::assertResponseIsSuccessful();
    }

    private function followedFlashes(): string
    {
        $this->client->followRedirect();

        return $this->flashes();
    }
}
