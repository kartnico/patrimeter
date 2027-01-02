<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Reminder\EntryReminders;
use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Domain\ReminderRhythm;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\SubscriptionRepository;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Infrastructure\Supervision\Heartbeats;
use Patrimeter\Subscription\Access;
use Patrimeter\Subscription\StripeFailure;
use Patrimeter\Subscription\Subscription;
use Patrimeter\Subscription\Subscriptions;
use Patrimeter\Subscription\SubscriptionStatus;
use Patrimeter\Tests\Support\FakeStripe;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\DomCrawler\Crawler;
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
        foreach (['payer' => ['period' => 'month'], 'gerer' => []] as $action => $fields) {
            $this->submit("/securite/abonnement/$action", $fields);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, $action);
        }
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
        self::assertSelectorTextContains('.subscription', "Par mois 3,00\u{A0}€");
        self::assertSelectorTextContains('.subscription', "Par an 30,00\u{A0}€");
        self::assertSelectorTextContains('.subscription', 'Les 14 premiers jours sont gratuits');
        self::assertSelectorTextContains('.subscription', "soit 2,50\u{A0}€ par mois −16\u{A0}%");
        self::assertSelectorNotExists('nav.nav', 'no menu before the subscription');
        self::assertSame([], $this->stripe->calls(), 'nothing to ask Stripe about a user who never paid');

        $this->client->submit($page->selectButton('S\'abonner avec obligation de paiement')->form(['period' => 'year']));
        self::assertStringContainsString('acceptez les conditions de vente', $this->followedFlashes());

        $page = $this->client->getCrawler();
        $this->client->submit($page->selectButton('S\'abonner avec obligation de paiement')->form(['period' => 'year', 'terms' => '1']));
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('meta[http-equiv="refresh"][content="0; url=https://checkout.stripe.com/c/pay/cs_test_1"]');
        $sent = $this->stripe->requests[0]['parameters'];
        self::assertSame(self::EMAIL, $sent['customer_email']);
        self::assertSame(['trial_period_days' => '14'], $sent['subscription_data']);
        self::assertIsArray($sent['line_items']);
        self::assertSame([['quantity' => '1', 'price_data' => ['currency' => 'eur', 'unit_amount' => '3000', 'recurring' => ['interval' => 'year'], 'product_data' => ['name' => 'Patrimeter']]]], $sent['line_items']);
        self::assertSame('http://localhost/securite/abonnement/retour', $sent['success_url']);
        // Beside the button of Stripe, whose words are its own: what the order commits to.
        self::assertSame(['submit' => ['message' => "Commande avec obligation de paiement\u{A0}: 30,00\u{A0}€ par an, jusqu'à ce que vous résiliiez. Les 14 premiers jours sont gratuits\u{A0}: si vous arrêtez avant leur fin, vous ne payez rien."]], $sent['custom_text']);
        self::assertSame(['enabled' => 'false'], $sent['managed_payments'], 'the seller collects, whatever the default of their Stripe account');

        // Not paid yet: still nothing but this page.
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/securite/abonnement');

        $this->stripe->pay('trialing', '2026-11-29T12:00:00Z');
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Essai gratuit');
        self::assertSelectorTextContains('.subscription', "3,00\u{A0}€ par mois Premier paiement le 29/11/2026");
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
        $this->client->submit($page->selectButton('S\'abonner avec obligation de paiement')->form());
        self::assertResponseRedirects('/securite/abonnement');
        self::assertCount(2, $this->stripe->checkouts);
    }

    /** Paid in another tab at the very moment the page is closed here: known at once, and no second page opens. */
    public function testAPagePaidWhileItIsBeingClosedIsNotPaidTwice(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->meanwhile = function (string $path): void {
            if ($path === 'checkout/sessions/cs_test_1/expire') {
                $this->stripe->pay();
            }
        };
        $page = $this->client->request('GET', '/securite/abonnement');
        $this->client->submit($page->selectButton('S\'abonner avec obligation de paiement')->form());
        self::assertResponseRedirects('/securite/abonnement');
        self::assertCount(1, $this->stripe->checkouts);
    }

    /** A page that Stripe fails to close could still be paid: no other one opens, the user is asked to try again. */
    public function testNoSecondPageOpensWhileTheFirstOneMayBePaid(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->failing = ['POST checkout/sessions/cs_test_1/expire'];
        $page = $this->client->request('GET', '/securite/abonnement');
        $this->client->submit($page->selectButton('S\'abonner avec obligation de paiement')->form());
        self::assertStringContainsString('Le service de paiement ne répond pas', $this->followedFlashes());
        self::assertCount(1, $this->stripe->checkouts);
    }

    /** Stripe closes a page by itself after a day: nothing more to read again every hour. */
    public function testAPageThatExpiredIsForgotten(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->checkouts['cs_test_1']['status'] = 'expired';
        $subscriptions = self::service(Subscriptions::class);
        self::assertNull($subscriptions->refresh(self::owner())->checkout);
        self::clock()->sleep(2 * 3600);
        self::assertSame(0, $subscriptions->refreshDue());
    }

    /**
     * Regression of 2027-01-02: on an account where Stripe collects in its own name by default (Managed Payments), no payment
     * page opened. The administrator chooses, and each page says it.
     */
    public function testTheAdministratorChoosesWhoCollectsThePayments(): void
    {
        $this->stripe->managedByDefault = true;
        self::charge();
        $this->logIn();
        $this->client->request('GET', '/securite/abonnement');
        self::assertStringNotContainsString('LINK.COM', $this->body());
        $this->pay();
        self::assertSelectorExists('meta[http-equiv="refresh"][content*="checkout.stripe.com"]', 'you collect');

        self::charge(['STRIPE_MANAGED_PAYMENTS' => '1']);
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('.subscription', 'votre relevé bancaire affiche LINK.COM. Conditions de Link');
        $this->pay();
        self::assertSelectorExists('meta[http-equiv="refresh"][content*="checkout.stripe.com"]', 'Stripe collects');
        $sent = array_column($this->stripe->requests, 'parameters');
        $sent = $sent === [] ? [] : $sent[count($sent) - 1];
        self::assertSame(['enabled' => 'true'], $sent['managed_payments'] ?? null);
        self::assertSame([['quantity' => '1', 'price_data' => [
            'currency' => 'eur', 'unit_amount' => '300', 'recurring' => ['interval' => 'month'],
            'product_data' => ['name' => 'Patrimeter', 'tax_code' => 'txcd_10103000'], 'tax_behavior' => 'inclusive',
        ]]], $sent['line_items'] ?? null, 'the VAT is taken from the price announced');

        $this->stripe->pay();
        $this->client->request('GET', '/securite/abonnement');
        self::assertEmailTextBodyContains(self::getMailerMessage() ?? throw new \LogicException('No e-mail.'), "Encaissement\u{A0}: par Link");
    }

    public function testStripeSpeaksTheLanguageOfTheUser(): void
    {
        self::charge();
        $this->logIn();
        $this->submit('/langue', ['locale' => 'en', '_return' => '/securite/abonnement'], '/securite/abonnement');
        $page = $this->client->request('GET', '/securite/abonnement');
        $this->client->submit($page->selectButton('Subscribe with obligation to pay')->form());
        $sent = $this->stripe->requests[0]['parameters'];
        self::assertSame('en', $sent['locale'] ?? null);
        self::assertSame(['submit' => ['message' => 'Order with obligation to pay: €3.00 a month, until you cancel.']], $sent['custom_text'] ?? null);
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

        // Two ways for Stripe to say that it stops, according to the billing mode of the account.
        $this->stripe->subscriptions[$subscription]['cancel_at'] = 1_797_336_000;
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('.subscription', 'Votre accès s\'arrête le 15/12/2026');
        $this->stripe->subscriptions[$subscription] = ['cancel_at' => null, 'cancel_at_period_end' => true] + $this->stripe->subscriptions[$subscription];
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('.subscription', 'Votre accès s\'arrête le 15/12/2026');
        self::assertSelectorTextContains('.subscription', 'Reprendre mon abonnement');
        self::assertSelectorNotExists('a[href="/securite/abonnement/resilier"]');

        $this->stripe->subscriptions[$subscription]['status'] = 'canceled';
        $page = $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Votre abonnement est terminé');
        self::assertCount(1, $page->selectButton('Voir mes factures'));
        self::assertSelectorTextNotContains('.subscription', 'gratuit', 'the free trial is for a first subscription only');

        $this->client->request('GET', "/comptes/$account");
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash-error', 'Sans abonnement, vos données restent consultables');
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
        self::assertSelectorTextContains('#subscription-title', 'Paiement refusé');
        $this->client->request('GET', '/saisie');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash-error', 'Réglez-le, avec une autre carte si besoin');

        // Straight to the late invoice: after a new card alone, Stripe tries again days later only.
        $crawler = $this->client->request('GET', '/securite/abonnement');
        self::assertSame(['Payer maintenant', 'Résilier mon contrat'], $crawler->filter('.subscription form .actions .btn')->each(static fn(Crawler $button): string => $button->text()));
        self::assertSame('https://billing.stripe.com/p/session/home', $this->portal('Payer maintenant'));
    }

    /** A day of end chosen by the administrator at Stripe: said as it is, and nothing more once it comes before the next payment. */
    public function testAnEndOnAnotherDayIsSaid(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $id = $this->stripe->pay(until: '2026-12-15T12:00:00Z');
        foreach (['2026-12-01T08:00:00Z' => 'Votre accès s\'arrête le 01/12/2026. Aucun autre paiement n\'est prévu.', '2027-06-30T08:00:00Z' => 'Prochain paiement le 15/12/2026.'] as $day => $sentence) {
            $this->stripe->subscriptions[$id] = ['cancel_at' => (new \DateTimeImmutable($day))->getTimestamp()] + $this->stripe->subscriptions[$id];
            $this->client->request('GET', '/securite/abonnement');
            self::assertStringContainsString($sentence, $this->client->getCrawler()->filter('.subscription')->text());
        }
    }

    /** One button for the card and one for the invoices, straight to its page of Stripe, then back here. */
    public function testTheCardAndTheInvoicesEachHaveTheirButton(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay();
        self::assertSame('https://billing.stripe.com/p/session/home', $this->portal('Voir mes factures'));
        self::assertSame('https://billing.stripe.com/p/session/payment_method_update', $this->portal('Changer de carte'));
        $asked = end($this->stripe->requests)['parameters'] ?? [];
        self::assertSame('fr', $asked['locale'] ?? null);
        self::assertSame([
            'type' => 'payment_method_update',
            'after_completion' => ['type' => 'redirect', 'redirect' => ['return_url' => 'http://localhost/securite/abonnement/retour']],
        ], $asked['flow_data'] ?? null);
    }

    /** The portal that Stripe makes by itself lets a user put the subscription on hold, or stop it without any e-mail: never the one opened here. */
    public function testThePortalOffersNothingMoreThanThePage(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay();
        $this->portal('Voir mes factures');
        $asked = end($this->stripe->requests)['parameters'] ?? [];
        self::assertSame('bpc_1', $asked['configuration'] ?? null);
        self::assertSame(['payment_method_update', 'invoice_history'], array_keys((array) ($this->stripe->portals[1]['features'] ?? [])));

        // Made once, whoever opens it.
        $this->portal('Changer de carte');
        self::assertCount(2, $this->stripe->portals);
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

    /** A payment page left open is closed; paid without coming back here, its subscription ends too. */
    public function testDeletingTheAccountLeavesNothingToPay(): void
    {
        self::charge();
        $subscriptions = self::service(Subscriptions::class);
        $this->logIn();
        $this->pay();
        $subscriptions->reset();
        $subscriptions->stop(self::owner());
        self::assertSame('expired', $this->stripe->checkouts['cs_test_1']['status']);

        $subscriptions->reset();
        $this->pay();
        $paid = $this->stripe->pay();
        $subscriptions->reset();
        $subscriptions->stop(self::owner());
        self::assertSame('canceled', $this->stripe->subscriptions[$paid]['status']);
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

    /** Another Stripe key entered for a while, or by mistake: the subscriptions are over, then known again with the right one. */
    public function testASubscriptionUnknownToStripeIsOverButNotForgotten(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay();
        $subscriptions = self::service(Subscriptions::class);
        self::assertSame(SubscriptionStatus::Active, $subscriptions->refresh(self::owner())->status);
        $known = $this->stripe->subscriptions;
        $this->stripe->subscriptions = [];
        self::assertSame(SubscriptionStatus::Ended, $subscriptions->refresh(self::owner())->status);

        $this->stripe->subscriptions = $known;
        self::clock()->sleep(24 * 3600);
        $subscriptions->reset();
        self::assertSame(1, $subscriptions->refreshDue(), 'without waiting for the user to come back');
        self::assertSame(Access::Full, $subscriptions->access(self::owner()));
    }

    /** The mode switched off, Stripe goes on charging: the user keeps the page where they can stop, and only then. */
    public function testWithTheModeOffWhoeverIsStillChargedCanStop(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $subscription = $this->stripe->pay();
        $this->client->request('GET', '/securite/abonnement');
        self::assertNull(self::service(InstanceSettings::class)->save('SUBSCRIPTION_ENABLED', '0'));

        $this->client->request('GET', '/securite');
        self::assertSelectorExists('.account-tabs a[href="/securite/abonnement"]');
        self::assertSelectorNotExists('.flash');
        $this->client->request('GET', '/securite/abonnement/resilier');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('.subscription', 'L\'accès est devenu gratuit, mais votre abonnement court toujours');

        // Stopped for the end of the period: nothing more to pay, nor to see there.
        $this->stripe->subscriptions[$subscription]['cancel_at_period_end'] = true;
        $this->client->request('GET', '/securite/abonnement');
        self::assertResponseRedirects('/securite');
        self::assertStringContainsString('Votre abonnement est résilié', $this->followedFlashes());
        self::assertSelectorNotExists('.account-tabs a[href="/securite/abonnement"]');
        $this->client->request('GET', '/securite/abonnement');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /** Mode started on an instance in use, or an offered access taken back: what was entered is never out of reach. */
    public function testDataEnteredBeforeTheModeCanStillBeReadAndExported(): void
    {
        $account = self::createAccount('Livret A', 'livret_a');
        self::charge();
        $this->logIn();
        $this->client->request('GET', '/donnees');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav.nav');
        self::assertSelectorTextContains('.flash-error', 'Sans abonnement');
        $this->submit("/comptes/$account/releves", ['month' => '2026-11', 'amount' => '100'], '/comptes');
        self::assertResponseRedirects('/securite/abonnement', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#subscription-title', 'Choisissez votre formule');
        self::assertSame(Access::ReadOnly, self::service(Subscriptions::class)->access(self::owner()));

        // A budget is enough, without any account.
        self::service(AccountRepository::class)->delete(self::owner(), $account);
        self::assertSame(Access::None, self::service(Subscriptions::class)->access(self::owner()));
        self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 100_000, '2026-11');
        self::assertSame(Access::ReadOnly, self::service(Subscriptions::class)->access(self::owner()));
    }

    /** Left unpaid or paused at Stripe, the last subscription could be charged again: it ends before another one starts. */
    public function testAnUnpaidSubscriptionEndsBeforeAnotherStarts(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $first = $this->stripe->pay('unpaid');
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Votre abonnement est terminé');
        // Nobody is charged for it any more: if Stripe fails to end it, that does not prevent from subscribing.
        $this->stripe->failing = ["DELETE subscriptions/$first"];
        $this->pay();
        self::assertSame('unpaid', $this->stripe->subscriptions[$first]['status']);
        $this->stripe->failing = [];
        $this->pay();
        self::assertSame('canceled', $this->stripe->subscriptions[$first]['status']);
        $this->stripe->pay();
        $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Abonnement actif');
    }

    public function testAUserWhoseCustomerWasDeletedAtStripeSubscribesAgain(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay('canceled');
        $this->client->request('GET', '/securite/abonnement');
        $this->stripe->deleted = ['cus_1'];
        $this->pay();
        $sent = end($this->stripe->requests)['parameters'] ?? [];
        self::assertSame(self::EMAIL, $sent['customer_email'] ?? null);
        self::assertArrayNotHasKey('customer', $sent);
    }

    /** Without the scheduled tasks, an access does not outlive what was paid: Stripe is asked when the user comes back. */
    public function testTheAccessEndsEvenWithoutTheScheduledTasks(): void
    {
        self::createAccount('Livret A', 'livret_a');
        self::charge();
        $this->logIn();
        $this->pay();
        $subscription = $this->stripe->pay(until: '2026-11-15T14:00:00Z');
        $subscriptions = self::service(Subscriptions::class);
        self::assertSame(Access::Full, $subscriptions->refresh(self::owner())->status->access());
        $this->stripe->subscriptions[$subscription]['status'] = 'canceled';
        $this->stripe->calls();
        // 13:30 UTC, then 15:30: the scheduled task still has time to do it.
        foreach ([9000, 7200] as $seconds) {
            self::clock()->sleep($seconds);
            $subscriptions->reset();
            self::assertSame(Access::Full, $subscriptions->access(self::owner()));
        }
        self::assertSame([], $this->stripe->calls(), 'nothing to ask before the end of the period');

        // Stripe does not answer: the access stays, and the next pages do not wait for it.
        self::clock()->sleep(3600);
        $this->stripe->down = true;
        $subscriptions->reset();
        self::assertSame(Access::Full, $subscriptions->access(self::owner()));
        $subscriptions->reset();
        self::assertSame(Access::Full, $subscriptions->access(self::owner()));
        self::assertCount(1, $this->stripe->calls());

        self::clock()->sleep(3601);
        $this->stripe->down = false;
        $subscriptions->reset();
        self::assertSame(Access::ReadOnly, $subscriptions->access(self::owner()));
    }

    public function testASubscriptionThatFailsDoesNotHoldUpTheOthers(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->failing = ['GET subscriptions/' . $this->stripe->pay()];
        $subscriptions = self::service(Subscriptions::class);
        $repository = self::service(SubscriptionRepository::class);
        $other = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        $this->stripe->subscriptions['sub_2'] = ['id' => 'sub_2', 'status' => 'canceled'] + $this->stripe->subscriptions['sub_1'];
        $repository->save($other, new Subscription(SubscriptionStatus::Active, 'cus_2', 'sub_2'), '2026-11-13T12:00:00Z');
        $repository->save(self::owner(), new Subscription(SubscriptionStatus::Active, 'cus_1', 'sub_1'), '2026-11-13T11:00:00Z');
        $subscriptions->reset();

        self::assertSame(1, $subscriptions->refreshDue());
        self::assertSame(SubscriptionStatus::Ended, $repository->find($other)?->status);
        self::assertSame(SubscriptionStatus::Active, $repository->find(self::owner())?->status);
    }

    /** Three failures in a row: Stripe itself. The run stops there, and does not count as a reading. */
    public function testARunGivesUpWhenStripeItselfFails(): void
    {
        self::charge();
        $heartbeats = self::service(Heartbeats::class);
        $repository = self::service(SubscriptionRepository::class);
        $this->stripe->subscriptions['sub_ok'] = ['id' => 'sub_ok', 'customer' => 'cus_1', 'status' => 'active'];
        // In the order they were last read: failure, success, failure, failure, success, then three failures and a success.
        foreach (['sub_a', 'sub_ok', 'sub_b', 'sub_c', 'sub_ok', 'sub_d', 'sub_e', 'sub_f', 'sub_ok'] as $rank => $id) {
            $user = TestUsers::create(static::getContainer(), "abonne-$rank@example.test");
            $repository->save($user, new Subscription(SubscriptionStatus::Active, 'cus_1', $id), "2026-11-13T12:00:0{$rank}Z");
            $this->stripe->failing[] = $id === 'sub_ok' ? '' : "GET subscriptions/$id";
        }
        $before = $heartbeats->last(Heartbeats::SUBSCRIPTIONS);
        self::clock()->sleep(60);
        self::assertSame(2, self::service(Subscriptions::class)->refreshDue());
        self::assertSame($before, $heartbeats->last(Heartbeats::SUBSCRIPTIONS));

        $this->stripe->failing = [];
        self::service(Subscriptions::class)->refreshDue();
        self::assertSame(self::clock()->now()->getTimestamp(), $heartbeats->last(Heartbeats::SUBSCRIPTIONS));
    }

    /** The scheduled task reads a subscription at Stripe while its user opens a payment page: the page stays known. */
    public function testAPaymentPageOpenedMeanwhileIsNotForgotten(): void
    {
        self::charge();
        $repository = self::service(SubscriptionRepository::class);
        $repository->save(self::owner(), new Subscription(SubscriptionStatus::Ended, 'cus_1', 'sub_gone', 'cs_test_old'), '2026-11-15T10:00:00Z');
        $this->stripe->meanwhile = static function (string $path) use ($repository): void {
            if ($path === 'subscriptions/sub_gone') {
                $repository->save(self::owner(), new Subscription(SubscriptionStatus::Ended, 'cus_1', 'sub_gone', 'cs_test_new'), '2026-11-15T12:00:01Z');
            }
        };
        self::assertSame('cs_test_new', self::service(Subscriptions::class)->refresh(self::owner())->checkout);
        self::assertSame('cs_test_new', $repository->find(self::owner())?->checkout);

        // The same with an access offered by the administrator meanwhile, the payment page being the same.
        $this->stripe->meanwhile = static function () use ($repository): void {
            $repository->save(self::owner(), new Subscription(SubscriptionStatus::Free, 'cus_1', 'sub_gone'), '2026-11-15T12:00:02Z');
        };
        $repository->save(self::owner(), new Subscription(SubscriptionStatus::Ended, 'cus_1', 'sub_gone'), '2026-11-15T10:00:00Z');
        self::service(Subscriptions::class)->reset();
        self::assertSame(SubscriptionStatus::Free, self::service(Subscriptions::class)->refresh(self::owner())->status);
    }

    /** An identifier can only lead to the resource it names, whatever the database holds. */
    public function testAnUnexpectedIdentifierIsNeverSentToStripe(): void
    {
        self::charge();
        self::service(SubscriptionRepository::class)->save(self::owner(), new Subscription(SubscriptionStatus::Active, 'cus_1', '../customers/cus_2'), '2026-11-15T10:00:00Z');
        try {
            self::service(Subscriptions::class)->refresh(self::owner());
            self::fail('sent');
        } catch (StripeFailure $failure) {
            self::assertSame('Unexpected identifier.', $failure->getMessage());
        }
        self::assertSame([], $this->stripe->calls());
    }

    /** Access offered to a former subscriber: nothing to read at Stripe; taken back, the data stays within reach. */
    public function testAnAccessOfferedToAFormerSubscriber(): void
    {
        self::charge();
        $repository = self::service(SubscriptionRepository::class);
        $repository->save(self::owner(), new Subscription(SubscriptionStatus::Ended, 'cus_1', 'sub_1'), '2026-11-15T10:00:00Z');
        $subscriptions = self::service(Subscriptions::class);
        $subscriptions->offer(self::owner(), true);
        self::assertSame(SubscriptionStatus::Free, $subscriptions->refresh(self::owner())->status);
        self::assertSame([], $this->stripe->calls());
        $subscriptions->offer(self::owner(), false);
        self::assertSame(SubscriptionStatus::Ended, $repository->find(self::owner())?->status);
    }

    /** Ended at once: the date kept is that of the end, not of the period that was paid. */
    public function testASubscriptionEndedAtOnceIsNotReadAgainEveryDay(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $subscription = $this->stripe->pay();
        $subscriptions = self::service(Subscriptions::class);
        $subscriptions->refresh(self::owner());
        $this->stripe->subscriptions[$subscription] = ['status' => 'canceled', 'ended_at' => 1_794_740_400] + $this->stripe->subscriptions[$subscription];
        self::assertSame('2026-11-15T11:00:00Z', $subscriptions->refresh(self::owner())->periodEnd);
        self::clock()->sleep(2 * 24 * 3600);
        self::assertSame(0, $subscriptions->refreshDue());
    }

    /** What Stripe allows is shared by the whole instance: nobody can use it up. */
    public function testTheCallsOfAUserToStripeAreLimited(): void
    {
        self::charge();
        $this->logIn();
        $this->pay();
        $this->stripe->pay();
        for ($page = 0; $page < 20; ++$page) {
            $this->client->request('GET', '/securite/abonnement');
        }
        $this->stripe->calls();
        $page = $this->client->request('GET', '/securite/abonnement');
        self::assertSelectorTextContains('#subscription-title', 'Abonnement actif');
        $this->client->submit($page->selectButton('Voir mes factures')->form());
        self::assertStringContainsString('Trop de demandes', $this->followedFlashes());
        self::assertSame([], $this->stripe->calls());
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

    public function testAnUnpaidUserGetsNoEntryReminder(): void
    {
        $reminders = self::service(EntryReminders::class);
        self::createAccount('Livret A', 'livret_a');
        $reminders->choose(self::owner(), ReminderRhythm::tryFrom('date:15', 18), 'fr');
        self::charge();
        self::clock()->modify('2026-11-15 18:00:00');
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
        $accounts = self::queryInt('SELECT COUNT(*) FROM accounts');
        $this->submit('/comptes/nouveau', ['name' => 'Livret jeune', 'type_id' => '3', 'opened_on' => '2026-01-01'], '/comptes/nouveau');
        self::assertSame($accounts + 1, self::queryInt('SELECT COUNT(*) FROM accounts'), 'everything can be tried');
        $this->client->request('GET', '/comptes');
        self::assertSelectorNotExists('a[href="/securite/abonnement"]', 'nor any tab about it');
    }

    public function testTheRegistrationPageSaysThePrice(): void
    {
        self::charge(['SUBSCRIPTION_TRIAL_DAYS' => '14']);
        $this->client->request('GET', '/inscription');
        self::assertSelectorTextContains('.flash', "L'accès à cette instance est payant : 3,00\u{A0}€ par mois ou 30,00\u{A0}€ par an. Les 14 premiers jours sont gratuits.");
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
        $this->client->submit($page->filter('form[action="/securite/abonnement/payer"]')->form());
        self::assertResponseIsSuccessful();
    }

    /** Page of Stripe opened by a button of the subscription page. */
    private function portal(string $button): string
    {
        $page = $this->client->request('GET', '/securite/abonnement');
        $this->client->submit($page->selectButton($button)->form());
        self::assertResponseIsSuccessful();

        return substr((string) $this->client->getCrawler()->filter('meta[http-equiv="refresh"]')->attr('content'), strlen('0; url='));
    }

    private function followedFlashes(): string
    {
        $this->client->followRedirect();

        return $this->flashes();
    }
}
