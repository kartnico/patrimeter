<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\DemoAccountRepository;
use Patrimeter\Infrastructure\Persistence\SubscriptionRepository;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Subscription\Access;
use Patrimeter\Subscription\Subscription;
use Patrimeter\Subscription\SubscriptionMode;
use Patrimeter\Subscription\Subscriptions;
use Patrimeter\Subscription\SubscriptionStatus;
use Patrimeter\Tests\Support\FakeStripe;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestAdmin;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\Uid\Uuid;

/**
 * Subscription mode seen by the administrator: its settings, the activation key a live Stripe key asks for, and the access they
 * offer to some users.
 */
final class AdminSubscriptionTest extends FunctionalTestCase
{
    private const string PAGE = '/admin/reglages/abonnement';

    /** @var non-empty-string */
    private string $secret = 'A';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = TestAdmin::create(static::getContainer());
        $this->adminLogIn($this->secret);
    }

    public function testTheModeSaysWhatItLacksThenStarts(): void
    {
        $this->client->request('GET', self::PAGE);
        self::assertStringContainsString('Éteint L\'accès est gratuit.', $this->state());
        $this->save(['SUBSCRIPTION_ENABLED' => '1']);
        self::assertStringContainsString('L\'accès reste gratuit. Saisissez la clé secrète de votre compte Stripe', $this->state());
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => 'not a key']);
        self::assertStringContainsString('elle commence par rk_ ou sk_', $this->state());
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY]);
        self::assertStringContainsString('Fixez un prix', $this->state());
        self::assertSame(Access::Full, self::service(Subscriptions::class)->access(self::owner()));

        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'SUBSCRIPTION_PRICE_MONTH' => '2,50']);
        self::assertStringContainsString('Le compte déjà créé garde un accès offert', $this->flashes());
        self::assertStringContainsString('Stripe répond, en mode test', $this->flashes(), 'checked at once');
        self::assertStringContainsString('En test Aucun paiement n\'est réel', $this->state());
        self::assertStringContainsString('1 accès offert', $this->state());
        self::assertStringNotContainsString('ne sont pas relus', $this->state());
        self::assertSame(['month' => 250], self::service(SubscriptionMode::class)->prices());
        self::assertSame(SubscriptionStatus::Free, self::service(Subscriptions::class)->of(self::owner())->status, 'nobody loses the access they had');
        self::assertStringNotContainsString(FakeStripe::TEST_KEY, $this->body(), 'a secret is never shown again');
    }

    /**
     * The payments go to the account of this key: a session of the administration left open, or stolen, cannot add it nor
     * replace it without a new code of the authenticator app. The other settings are saved all the same.
     */
    public function testANewStripeKeyAsksForACode(): void
    {
        $this->charge();
        foreach (['', '000000'] as $code) {
            $this->save(['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => 'rk_test' . '_of_another_account', 'SUBSCRIPTION_PRICE_YEAR' => '20'], $code);
            self::assertStringContainsString('La clé Stripe n\'a pas été enregistrée', $this->flashes(), $code);
            self::assertSame(FakeStripe::TEST_KEY, self::service(SubscriptionMode::class)->stripeKey(), $code);
        }
        self::assertSame(['month' => 300, 'year' => 2000], self::service(SubscriptionMode::class)->prices());

        // The key already saved, typed again, changes nothing: no code.
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY, 'SUBSCRIPTION_PRICE_YEAR' => '30'], '');
        self::assertStringNotContainsString('n\'a pas été enregistrée', $this->flashes());

        // Attempts are limited, then even the right code waits.
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->save(['STRIPE_SECRET_KEY' => FakeStripe::LIVE_KEY], '000000');
        }
        self::assertStringContainsString('Réessayez dans', $this->flashes());
        $this->save(['STRIPE_SECRET_KEY' => FakeStripe::LIVE_KEY]);
        self::assertSame(FakeStripe::TEST_KEY, self::service(SubscriptionMode::class)->stripeKey());
    }

    /** The page says it beside the field: a code to add the key, to replace it and to remove it, and for nothing else. */
    public function testTheKeyIsRemovedWithACodeOnly(): void
    {
        $page = $this->client->request('GET', self::PAGE);
        self::assertSelectorTextContains('#mode-code-hint', 'Demandé pour ajouter, remplacer ou retirer la clé');
        self::assertCount(1, $page->selectButton('Enregistrer la clé'));
        self::assertCount(0, $page->selectButton('Retirer la clé'));
        $this->charge();
        $page = $this->client->request('GET', self::PAGE);
        self::assertSelectorTextSame('.mode-key-state', 'Clé de test enregistrée : aucun paiement n\'est réel.');
        self::assertCount(1, $page->selectButton('Remplacer la clé'));

        foreach (['', '000000'] as $code) {
            $this->remove($code);
            self::assertStringContainsString('La clé Stripe n\'a pas été retirée', $this->flashes(), $code);
            self::assertSame(FakeStripe::TEST_KEY, self::service(SubscriptionMode::class)->stripeKey(), $code);
        }
        // The general settings have no other way to it.
        $this->submit('/admin/reglages/STRIPE_SECRET_KEY/environnement', [], self::PAGE);
        self::assertResponseStatusCodeSame(404);
        $this->client->submit($this->client->request('GET', '/admin/reglages')->filter('#restore-all-settings button[type="submit"]')->form());
        self::service(InstanceSettings::class)->reset();
        self::assertTrue(self::service(SubscriptionMode::class)->isActive());

        $this->remove();
        self::assertStringContainsString('Clé Stripe retirée. Supprimez-la aussi chez Stripe', $this->flashes());
        self::assertSame('', self::service(SubscriptionMode::class)->stripeKey());
        self::assertSelectorNotExists('.mode-key-state');
    }

    public function testNothingToSaveIsSaid(): void
    {
        $this->charge();
        $this->client->submit($this->client->request('GET', self::PAGE)->selectButton('Remplacer la clé')->form());
        $this->client->followRedirect();
        self::assertSame('Rien à enregistrer : aucun réglage n\'a changé.', trim($this->flashes()));
    }

    /** You by default, as before the choice existed; checked at once with Stripe, which may refuse it for this account. */
    public function testTheAdministratorSaysWhoCollectsThePayments(): void
    {
        $this->charge();
        $page = $this->client->request('GET', self::PAGE);
        self::assertSelectorExists('input[name="settings[STRIPE_MANAGED_PAYMENTS]"][value="0"][checked]');
        self::assertSelectorTextContains('#mode-collector-hint', 'Dans les deux cas, vous restez le vendeur');
        $this->client->submit($page->selectButton('Enregistrer')->form(['settings[STRIPE_MANAGED_PAYMENTS]' => '1']));
        self::service(InstanceSettings::class)->reset();
        $this->client->followRedirect();
        self::assertStringContainsString('Stripe répond, en mode test', $this->flashes());
        self::assertSelectorExists('input[name="settings[STRIPE_MANAGED_PAYMENTS]"][value="1"][checked]');
        self::assertTrue(self::service(SubscriptionMode::class)->isManaged());
    }

    /** A demonstration in progress is no account to offer anything to. */
    public function testTheDemonstrationsAreNotOfferedAnything(): void
    {
        self::service(DemoAccountRepository::class)->create(UserId::fromString(Uuid::v7()->toRfc4122()), 'demo-1@demo.invalid', '2026-11-15T10:30:00Z', '2026-11-15T12:30:00Z');
        $this->charge();
        self::assertStringContainsString('Le compte déjà créé garde un accès offert', $this->flashes());
        self::assertSame([self::owner()->value], array_keys(self::service(Subscriptions::class)->statuses()));
    }

    /** Stopped, the mode warns if Stripe goes on charging; started again, it offers nothing to those who had not paid yet. */
    public function testStoppingAndStartingAgain(): void
    {
        $this->charge();
        $this->save(['SUBSCRIPTION_ENABLED' => '0']);
        self::assertStringContainsString('Mode abonnement arrêté : l\'accès est gratuit.', $this->flashes());
        $newcomer = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        $this->charge();
        self::assertStringNotContainsString('accès offert', $this->flashes());
        self::assertSame(Access::None, self::service(Subscriptions::class)->access($newcomer));
        self::assertSame(Access::Full, self::service(Subscriptions::class)->access(self::owner()));
    }

    /** Whatever stops the mode, the subscriptions that Stripe goes on charging are not forgotten. */
    public function testRemovingTheStripeKeyWarnsOfTheSubscriptionsStillCharged(): void
    {
        $this->charge();
        self::service(SubscriptionRepository::class)->save(self::owner(), new Subscription(SubscriptionStatus::Active, 'cus_1', 'sub_1'), '2026-11-15T11:00:00Z');
        $this->remove();
        self::assertStringContainsString('Stripe continue de prélever un abonné', $this->flashes());
        self::assertStringContainsString('Saisissez la clé secrète', $this->state());
    }

    /** Nothing read from Stripe for hours (scheduled tasks stopped, key revoked): the administrator is told. */
    public function testTheAdministratorIsToldWhenTheSubscriptionsAreNoLongerRead(): void
    {
        $this->charge();
        self::clock()->sleep(3 * 3600);
        $this->adminLogIn($this->secret);
        $this->client->request('GET', self::PAGE);
        self::assertStringContainsString('Les abonnements ne sont pas relus chez Stripe depuis plus de deux heures', $this->state());
        self::service(Subscriptions::class)->refreshDue();
        $this->client->request('GET', self::PAGE);
        self::assertStringNotContainsString('ne sont pas relus', $this->state());
    }

    /** The settings of the mode are saved on its own page only: there, what starts or stops is said. */
    public function testTheGeneralSettingsLeadToThePageOfTheMode(): void
    {
        $this->client->request('GET', '/admin/reglages');
        self::assertSelectorExists('section[aria-labelledby="settings-subscription"] a[href="' . self::PAGE . '"]');
        self::assertSelectorNotExists('[name="settings[SUBSCRIPTION_ENABLED]"]');
        $this->submit('/admin/reglages', ['group' => 'subscription', 'settings' => ['SUBSCRIPTION_ENABLED' => '1']], '/admin/reglages');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin');
        self::assertSelectorExists('.admin-config a[href="' . self::PAGE . '#setting-SUBSCRIPTION_PRICE_MONTH"]');
    }

    public function testPricesAndTrialAreChecked(): void
    {
        $this->save(['SUBSCRIPTION_PRICE_MONTH' => 'gratuit']);
        self::assertStringContainsString('Prix invalide', $this->flashes());
        $this->save(['SUBSCRIPTION_PRICE_YEAR' => '0,50']);
        self::assertStringContainsString('Prix invalide', $this->flashes());
        $this->save(['SUBSCRIPTION_TRIAL_DAYS' => '731']);
        self::assertStringContainsString('Nombre de jours invalide', $this->flashes());
    }

    /** Real payments: an activation key, for the address of this instance (DEFAULT_URI: http://localhost in the tests). */
    public function testALiveStripeKeyNeedsTheActivationKeyOfThisDomain(): void
    {
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => FakeStripe::LIVE_KEY, 'SUBSCRIPTION_PRICE_YEAR' => '30']);
        self::assertStringContainsString('Saisissez votre clé d\'activation', $this->state());
        self::assertSelectorExists('a[href="https://patrimeter.fr/activation.html"]');
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'SUBSCRIPTION_KEY' => 'PMT1.abc.def']);
        self::assertStringContainsString('Cette clé d\'activation n\'est pas valable', $this->state());
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'SUBSCRIPTION_KEY' => FakeStripe::activationKey('patrimoine.example.org')]);
        self::assertStringContainsString('est faite pour patrimoine.example.org, pas pour localhost', $this->state());
        self::assertFalse(self::service(SubscriptionMode::class)->isActive());

        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'SUBSCRIPTION_KEY' => FakeStripe::activationKey('localhost')]);
        self::assertStringContainsString('En service Les nouveaux utilisateurs s\'abonnent avant d\'entrer', $this->state());
        self::assertSelectorTextContains('#mode-key-hint', 'Clé d\'activation n° 0123456789, valable à vie pour localhost');
        self::assertTrue(self::service(SubscriptionMode::class)->isActive());
        self::assertFalse(self::service(SubscriptionMode::class)->isTest());
    }

    /** Everything the users will need: a payment page, closed at once, their subscription, the portal where they cancel. */
    public function testStripeIsCheckedForReal(): void
    {
        $stripe = self::service(FakeStripe::class);
        $this->save(['STRIPE_SECRET_KEY' => 'rk_test_unknown_key', 'SUBSCRIPTION_PRICE_MONTH' => '3']);
        self::assertStringContainsString('Réponse : Invalid API Key provided', $this->check());

        $this->save(['STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY]);
        $stripe->calls();
        self::assertStringContainsString('Stripe répond, en mode test', $this->check());
        self::assertSame(['POST checkout/sessions', 'POST checkout/sessions/cs_test_1/expire', 'GET subscriptions', 'GET billing_portal/configurations', 'POST billing_portal/configurations'], $stripe->calls());
        self::assertSame('expired', $stripe->checkouts['cs_test_1']['status']);
        self::assertSame('Connexion à Stripe vérifiée', self::service(AdminJournal::class)->latest()[0]['label']);

        // Its own portal is made at Stripe, once: nothing to set there, and nothing more than what the pages offer.
        self::assertSame([
            'payment_method_update' => ['enabled' => 'true'], 'invoice_history' => ['enabled' => 'true'],
        ], $stripe->portals[1]['features'] ?? null);
        $this->check();
        self::assertCount(2, $stripe->portals);
        $stripe->failing = ['GET billing_portal/configurations'];
        self::assertStringContainsString('Stripe refuse la demande', $this->check());
    }

    public function testTheAdministratorOffersTheAccessOrTakesItBack(): void
    {
        $this->charge();
        $user = self::owner();
        $this->unlock();
        $this->client->request('GET', '/admin/utilisateurs');
        self::assertSelectorTextContains('.admin-users tbody', 'accès offert');

        $this->submit("/admin/utilisateurs/$user->value/acces-offert", ['offered' => '0'], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.admin-users tbody', 'sans abonnement');
        self::assertSame(Access::None, self::service(Subscriptions::class)->access($user));
        $this->submit("/admin/utilisateurs/$user->value/acces-offert", ['offered' => '1'], '/admin/utilisateurs');
        self::assertSame(Access::Full, self::service(Subscriptions::class)->access($user));
        self::assertSame(['Accès offert à un utilisateur', 'Accès offert retiré'], array_column(array_slice(self::service(AdminJournal::class)->latest(), 0, 2), 'label'));
    }

    /** A user who pays: no free access on top, and the deletion stops the payments first. */
    public function testAPayingUserIsNotDeletedWhileStripeGoesOnCharging(): void
    {
        $this->charge();
        $user = self::owner();
        $stripe = self::service(FakeStripe::class);
        $stripe->checkouts['cs_test_1'] = ['id' => 'cs_test_1', 'status' => 'open', 'subscription' => null];
        $subscription = $stripe->pay();
        self::service(SubscriptionRepository::class)->save($user, new Subscription(SubscriptionStatus::Active, 'cus_1', $subscription), '2026-11-15T11:00:00Z');
        $this->unlock();

        $this->submit("/admin/utilisateurs/$user->value/acces-offert", ['offered' => '1'], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertStringContainsString('Cet utilisateur paie son abonnement', $this->flashes());

        $stripe->down = true;
        $this->submit("/admin/utilisateurs/$user->value/supprimer", ['confirm_identifier' => self::EMAIL], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertStringContainsString('Stripe n\'a pas confirmé l\'arrêt de l\'abonnement', $this->flashes());
        self::assertTrue(self::service(UserRepository::class)->emailExists(self::EMAIL));

        $stripe->down = false;
        $this->submit("/admin/utilisateurs/$user->value/supprimer", ['confirm_identifier' => self::EMAIL], '/admin/utilisateurs');
        self::assertFalse(self::service(UserRepository::class)->emailExists(self::EMAIL));
        self::assertSame('canceled', $stripe->subscriptions[$subscription]['status']);
    }

    private function charge(): void
    {
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY, 'SUBSCRIPTION_PRICE_MONTH' => '3']);
    }

    /** Actions on the users, unlocked with the next code of the administrator's app. */
    private function unlock(): void
    {
        self::clock()->sleep(30);
        $this->submit('/admin/utilisateurs/deverrouiller', ['code' => TestUsers::totpCode(static::getContainer(), 0, $this->secret)], '/admin/utilisateurs');
    }

    /** What the button "Vérifier Stripe" answers. */
    private function check(): string
    {
        $this->client->submit($this->client->request('GET', self::PAGE)->selectButton('Vérifier Stripe')->form());
        $this->client->followRedirect();

        return $this->flashes();
    }

    /**
     * The authenticator app of the administrator gives the code that a new Stripe key asks for, unless another one is given.
     *
     * @param array<string, string> $settings
     */
    private function save(array $settings, ?string $code = null): void
    {
        if (isset($settings['STRIPE_SECRET_KEY']) && $code === null) {
            self::clock()->sleep(30);
            $code = TestUsers::totpCode(static::getContainer(), 0, $this->secret);
        }
        $this->submit(self::PAGE, ['settings' => $settings, 'code' => $code ?? ''], self::PAGE);
        self::service(InstanceSettings::class)->reset();
        $this->client->followRedirect();
    }

    /** The button that removes the Stripe key, with the next code of the administrator's app unless another one is given. */
    private function remove(?string $code = null): void
    {
        if ($code === null) {
            self::clock()->sleep(30);
            $code = TestUsers::totpCode(static::getContainer(), 0, $this->secret);
        }
        $this->client->submit($this->client->request('GET', self::PAGE)->selectButton('Retirer la clé')->form(['code' => $code]));
        self::assertResponseRedirects(self::PAGE);
        self::service(InstanceSettings::class)->reset();
        $this->client->followRedirect();
    }

    /** Where the mode stands, at the top of its page. */
    private function state(): string
    {
        return $this->client->getCrawler()->filter('section[aria-labelledby="mode-state"]')->text();
    }
}
