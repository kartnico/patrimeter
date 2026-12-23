<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Settings\InstanceSettings;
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

/**
 * Subscription mode seen by the administrator: its settings, the activation key a live Stripe key asks for, and the access they
 * offer to some users.
 */
final class AdminSubscriptionTest extends FunctionalTestCase
{
    private const string PAGE = '/admin/reglages';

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
        $this->save(['SUBSCRIPTION_ENABLED' => '1']);
        self::assertStringContainsString('l\'accès reste gratuit. Saisissez la clé secrète de votre compte Stripe', $this->state());
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => 'not a key']);
        self::assertStringContainsString('elle commence par rk_ ou sk_', $this->state());
        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY]);
        self::assertStringContainsString('Fixez un prix', $this->state());
        self::assertSame(Access::Full, self::service(Subscriptions::class)->access(self::owner()));

        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'SUBSCRIPTION_PRICE_MONTH' => '2,50']);
        self::assertStringContainsString('Le compte déjà créé garde un accès offert', $this->flashes());
        self::assertStringContainsString('en test : aucun paiement n\'est réel', $this->state());
        self::assertSame(['month' => 250], self::service(SubscriptionMode::class)->prices());
        self::assertSame(SubscriptionStatus::Free, self::service(Subscriptions::class)->of(self::owner())->status, 'nobody loses the access they had');
        self::assertStringNotContainsString(FakeStripe::TEST_KEY, $this->body(), 'a secret is never shown again');
    }

    /** Stopped, the mode warns that Stripe goes on; started again, it offers nothing to those who had not paid yet. */
    public function testStoppingAndStartingAgain(): void
    {
        $this->charge();
        $this->save(['SUBSCRIPTION_ENABLED' => '0']);
        self::assertStringContainsString('Stripe continue de prélever les abonnés', $this->flashes());
        $newcomer = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        $this->charge();
        self::assertStringNotContainsString('accès offert', $this->flashes());
        self::assertSame(Access::None, self::service(Subscriptions::class)->access($newcomer));
        self::assertSame(Access::Full, self::service(Subscriptions::class)->access(self::owner()));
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
        self::assertStringContainsString('est celle de patrimoine.example.org, pas de localhost', $this->state());
        self::assertFalse(self::service(SubscriptionMode::class)->isActive());

        $this->save(['SUBSCRIPTION_ENABLED' => '1', 'SUBSCRIPTION_KEY' => FakeStripe::activationKey('localhost')]);
        self::assertStringContainsString('les nouveaux utilisateurs paient leur accès', $this->state());
        self::assertStringContainsString('Clé d\'activation n° 0123456789, valable à vie pour localhost', $this->state());
        self::assertTrue(self::service(SubscriptionMode::class)->isActive());
        self::assertFalse(self::service(SubscriptionMode::class)->isTest());
    }

    public function testTheStripeKeyIsChecked(): void
    {
        $this->save(['STRIPE_SECRET_KEY' => 'rk_test_unknown_key']);
        $this->client->submit($this->client->getCrawler()->selectButton('Vérifier la clé Stripe')->form());
        $this->client->followRedirect();
        self::assertStringContainsString('Réponse : Invalid API Key provided', $this->flashes());

        $this->save(['STRIPE_SECRET_KEY' => FakeStripe::TEST_KEY]);
        $this->client->submit($this->client->getCrawler()->selectButton('Vérifier la clé Stripe')->form());
        $this->client->followRedirect();
        self::assertStringContainsString('Stripe répond, en mode test', $this->flashes());
        self::assertSame('Connexion à Stripe vérifiée', self::service(AdminJournal::class)->latest()[0]['label']);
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
        self::service(\Patrimeter\Infrastructure\Persistence\SubscriptionRepository::class)->save($user, new Subscription(SubscriptionStatus::Active, 'cus_1', $subscription), '2026-11-15T11:00:00Z');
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

    /** @param array<string, string> $settings */
    private function save(array $settings): void
    {
        $this->submit(self::PAGE, ['group' => 'subscription', 'settings' => $settings], self::PAGE);
        self::service(InstanceSettings::class)->reset();
        $this->client->followRedirect();
    }

    /** What the page says under the settings of the mode. */
    private function state(): string
    {
        return $this->client->getCrawler()->filter('section[aria-labelledby="settings-subscription"]')->text();
    }
}
