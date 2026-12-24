<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Application\Settings\SettingEnvVarProcessor;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestAdmin;
use Symfony\Component\HttpFoundation\Response;

/**
 * Settings of the instance: a value saved in the administration overrides the environment (%env(setting:…)%), goes
 * back to it on demand, is validated, encrypted in the database, and the SMTP password is never shown again.
 */
final class AdminSettingsTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $secret = TestAdmin::create(static::getContainer());
        $this->adminLogIn($secret);
        self::assertResponseRedirects('/admin', Response::HTTP_SEE_OTHER);
    }

    public function testMailSettingsAreTheLastSection(): void
    {
        $page = $this->client->request('GET', '/admin/reglages');
        self::assertSame('settings-mail', $page->filter('.settings-group h2')->last()->attr('id'));
    }

    public function testIntroductionNamesOnlyTheEnvironmentFileForThisInstallation(): void
    {
        $page = $this->client->request('GET', '/admin/reglages');
        $intro = $page->filter('.settings-intro p')->text();
        $container = InstanceSettings::environment('PATRIMETER_INSTALL') === 'container';
        self::assertStringContainsString($container ? 'patrimeter.env' : '.env.local', $intro);
        self::assertStringNotContainsString($container ? '.env.local' : 'patrimeter.env', $intro);
    }

    public function testTheInterfaceOverridesTheEnvironmentUntilRestored(): void
    {
        $processor = new SettingEnvVarProcessor(static fn(): InstanceSettings => self::service(InstanceSettings::class));
        $environment = static fn(string $name): string => 'env:' . $name;
        self::assertSame('env:API_ENABLED', $processor->getEnv('setting', 'API_ENABLED', $environment));

        $this->submit('/admin/reglages', ['group' => 'api', 'settings' => ['API_ENABLED' => '0', 'MCP_ENABLED' => '1', 'MCP_ALLOWED_ORIGINS' => 'https://Claude.ai  https://example.test:8443']], '/admin/reglages');
        self::assertResponseRedirects('/admin/reglages', Response::HTTP_SEE_OTHER);
        $settings = self::service(InstanceSettings::class);
        $settings->reset();
        self::assertSame('false', $processor->getEnv('setting', 'API_ENABLED', $environment), 'the tests enable the API in the environment');
        self::assertSame('https://claude.ai,https://example.test:8443', $settings->value('MCP_ALLOWED_ORIGINS'));
        self::assertNull($settings->override('MCP_ENABLED'), 'a value equal to the environment\'s stays with the environment');
        self::assertSame('env:APP_SECRET', $processor->getEnv('setting', 'APP_SECRET', $environment), 'secrets are never read from the database');

        $this->client->request('GET', '/admin/reglages');
        self::assertSelectorTextContains('#setting-API_ENABLED-source', 'true');
        self::assertSelectorTextContains('.settings-table td:last-child button[form="restore-API_ENABLED"]', 'Rétablir la valeur système');
        self::assertSelectorNotExists('.settings-table [form="restore-MCP_ENABLED"]');
        self::assertSelectorNotExists('.settings-table .badge-entered');
        self::assertSelectorNotExists('#setting-API_ENABLED:checked');

        $this->submit('/admin/reglages/API_ENABLED/environnement', [], '/admin/reglages');
        $settings->reset();
        self::assertNull($settings->override('API_ENABLED'));
    }

    public function testGlobalRestoreClearsOverridesAcrossGroupsOnlyAfterConfirmation(): void
    {
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_PASSWORD' => 'private-mail-password']], '/admin/reglages');
        $this->submit('/admin/reglages', ['group' => 'api', 'settings' => ['API_ENABLED' => '0']], '/admin/reglages');
        $page = $this->client->request('GET', '/admin/reglages');
        self::assertCount(1, $page->filter('button[type="button"][popovertarget="restore-all-settings"]:not([popovertargetaction])'));
        self::assertSelectorTextContains('.settings-intro button', 'Rétablir les valeurs système');
        self::assertSelectorTextContains('header a[title="Aller à l\'application"] + a[rel="help"]', 'Documentation');
        self::assertSelectorNotExists('main a[rel="help"]');
        self::assertSame('false', self::service(InstanceSettings::class)->value('API_ENABLED'));
        $this->client->submit($page->filter('#restore-all-settings button[type="submit"]')->form());
        self::assertResponseRedirects('/admin/reglages', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        $settings = self::service(InstanceSettings::class);
        self::assertNull($settings->override('SMTP_PASSWORD'));
        self::assertNull($settings->override('API_ENABLED'));
        self::assertSame(InstanceSettings::environment('API_ENABLED'), $settings->value('API_ENABLED'));
        self::assertSelectorNotExists('form[id^="restore-"]');
    }

    public function testInvalidValuesAreRefused(): void
    {
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_HOST' => 'mail.example.test', 'SMTP_PORT' => '99999', 'ADMIN_EMAIL' => 'pas une adresse']], '/admin/reglages');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Port invalide');
        self::assertNull(self::service(InstanceSettings::class)->override('SMTP_PORT'));
        self::assertNull(self::service(InstanceSettings::class)->override('SMTP_HOST'));
        self::assertSelectorNotExists('.flash-success');
        self::assertNotContains('SMTP_HOST', array_column(self::service(\Patrimeter\Security\Admin\AdminJournal::class)->latest(), 'target'));
    }

    /** Without email, the domain list stays editable: clearing it is the way to open a login-based registration. */
    public function testRegistrationDomainListStaysEditableWithoutEmail(): void
    {
        $url = '/admin/reglages';
        $this->submit($url, ['group' => 'mail', 'settings' => ['SMTP_HOST' => 'smtp.example.test']], $url);
        $this->submit($url, ['group' => 'registration', 'settings' => ['REGISTRATION_ALLOWED_DOMAINS' => 'example.test']], $url);
        $this->submit($url, ['group' => 'mail', 'settings' => ['SMTP_ENABLED' => '0']], $url);
        $this->client->followRedirect();
        self::assertSelectorExists('#setting-REGISTRATION_ALLOWED_DOMAINS[value="example.test"]');
        self::assertSelectorTextContains('section[aria-labelledby="settings-registration"]', 'reste donc fermée tant qu\'une liste de domaines est définie');
        $this->submit($url, ['group' => 'mail', 'settings' => ['SMTP_ENABLED' => '1', 'SMTP_HOST' => '']], $url);
        $this->client->followRedirect();
        self::assertSelectorExists('#setting-REGISTRATION_ALLOWED_DOMAINS[value="example.test"]', 'SMTP enabled but no host');
        $this->submit($url, ['group' => 'mail', 'settings' => ['SMTP_HOST' => 'smtp.example.test']], $url);
        $this->client->followRedirect();
        self::assertSelectorExists('#setting-REGISTRATION_ALLOWED_DOMAINS[value="example.test"]');
        self::assertSelectorNotExists('section[aria-labelledby="settings-registration"] .hint');
    }

    /** Without SMTP_ENABLED in the environment, sending is on: the switch and the status page say so. */
    public function testAbsentSmtpEnabledShowsSendingOn(): void
    {
        $saved = [$_SERVER['SMTP_ENABLED'] ?? null, $_ENV['SMTP_ENABLED'] ?? null, getenv('SMTP_ENABLED')];
        unset($_SERVER['SMTP_ENABLED'], $_ENV['SMTP_ENABLED']);
        putenv('SMTP_ENABLED');
        try {
            self::assertTrue(self::service(InstanceSettings::class)->smtpEnabled());
            $this->client->request('GET', '/admin/reglages');
            self::assertSelectorExists('#setting-SMTP_ENABLED:checked');
            self::assertSame('true', self::service(InstanceSettings::class)->overview('https://patrimeter.example')['SMTP_ENABLED']['value']);
        } finally {
            [$server, $env, $process] = $saved;
            if ($server !== null) {
                $_SERVER['SMTP_ENABLED'] = $server;
            }
            if ($env !== null) {
                $_ENV['SMTP_ENABLED'] = $env;
            }
            if (is_string($process)) {
                putenv('SMTP_ENABLED=' . $process);
            }
        }
    }

    public function testDisablingSmtpPreservesMailSettingsAndPreventsDelivery(): void
    {
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_HOST' => 'smtp.example.test', 'SMTP_PASSWORD' => 'old-secret']], '/admin/reglages');
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_ENABLED' => '0', 'SMTP_HOST' => 'smtp.example.test', 'SMTP_PORT' => 'invalid']], '/admin/reglages');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.smtp-warning[role="note"]', 'Aucun e-mail ne peut être envoyé, y compris pour réinitialiser un mot de passe.');
        self::assertSelectorNotExists('#setting-SMTP_ENABLED:checked');
        self::assertSelectorNotExists('.admin-test-email');
        $settings = self::service(InstanceSettings::class);
        self::assertSame('', $settings->value('SMTP_HOST'));
        self::assertSame('smtp.example.test', $settings->configuredValue('SMTP_HOST'));
        self::assertNull($settings->override('SMTP_PORT'));
        self::assertSelectorExists('#setting-SMTP_HOST[value="smtp.example.test"]');
        $this->client->request('GET', '/admin');
        self::assertSelectorNotExists('a[href$="#setting-SMTP_HOST"]', 'a paused mail field is not editable');
        self::assertSelectorExists('a[href$="#setting-REGISTRATION_ALLOWED_DOMAINS"]', 'the domain list stays editable without email');
        self::assertSelectorTextContains('.admin-config', 'smtp.example.test');
        $this->submit('/admin/reglages/e-mail-de-test', ['test_to' => 'test@example.test'], '/admin/reglages');
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'désactivés');
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_ENABLED' => '1']], '/admin/reglages');
        $settings = self::service(InstanceSettings::class);
        self::assertTrue($settings->smtpEnabled());
        self::assertSame('smtp.example.test', $settings->value('SMTP_HOST'));
        self::assertSame('old-secret', $settings->value('SMTP_PASSWORD'));
    }

    public function testMailPasswordCannotFollowAChangeOfRelayOrASeparateRestore(): void
    {
        $original = $_SERVER;
        try {
            $_SERVER['SMTP_HOST'] = 'system.example.test';
            $_SERVER['SMTP_USER'] = 'mailer';
            $_SERVER['SMTP_PASSWORD'] = 'system-password';
            $url = '/admin/reglages';
            $this->submit($url, ['group' => 'mail', 'settings' => ['SMTP_HOST' => 'other.example.test']], $url);
            $this->client->followRedirect();
            self::assertSelectorTextContains('.flash-error', 'Saisissez le mot de passe du relais');
            self::assertNull(self::service(InstanceSettings::class)->override('SMTP_HOST'));
            $this->submit($url, ['group' => 'mail', 'settings' => ['SMTP_HOST' => 'other.example.test', 'SMTP_PASSWORD' => 'new-password']], $url);
            $settings = self::service(InstanceSettings::class);
            self::assertSame('new-password', $settings->value('SMTP_PASSWORD'));
            $settings->restore('SMTP_HOST');
            self::assertSame('', $settings->value('SMTP_PASSWORD'));
            $settings->save('SMTP_HOST', 'other.example.test');
            $settings->restore('SMTP_PASSWORD');
            self::assertSame('', $settings->value('SMTP_PASSWORD'));
            $settings->restore('SMTP_HOST');
            self::assertSame('system-password', $settings->value('SMTP_PASSWORD'));
        } finally {
            $_SERVER = $original;
        }
    }

    public function testTheSmtpPasswordIsEncryptedAndNeverShown(): void
    {
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_PASSWORD' => 'mot-de-passe-smtp']], '/admin/reglages');
        $stored = self::service(\Doctrine\DBAL\Connection::class)->fetchOne("SELECT value FROM instance_settings WHERE name = 'SMTP_PASSWORD'");
        self::assertIsString($stored);
        self::assertStringNotContainsString('mot-de-passe-smtp', $stored);

        $this->client->request('GET', '/admin/reglages');
        self::assertStringNotContainsString('mot-de-passe-smtp', (string) $this->client->getResponse()->getContent());
        self::assertSelectorExists('section[aria-labelledby="settings-mail"] table tr.smtp-field input[type="password"]');
        self::assertSelectorTextContains('section[aria-labelledby="settings-mail"] td:last-child button[form="restore-SMTP_PASSWORD"]', 'Rétablir la valeur système');
        // Left empty, it is kept.
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_PASSWORD' => '']], '/admin/reglages');
        $settings = self::service(InstanceSettings::class);
        $settings->reset();
        self::assertSame('mot-de-passe-smtp', $settings->override('SMTP_PASSWORD'));
    }

    public function testATestEmailGoesToTheAddressTyped(): void
    {
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['ADMIN_EMAIL' => 'alertes@example.test']], '/admin/reglages');
        $crawler = $this->client->request('GET', '/admin/reglages');
        self::assertSame('alertes@example.test', $crawler->filter('#test-to')->attr('value'), 'the alert address proposed');
        $this->submit('/admin/reglages/e-mail-de-test', ['test_to' => 'Destinataire@Example.test'], '/admin/reglages');
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage() ?? throw new \LogicException(), 'To', 'destinataire@example.test');

        $this->submit('/admin/reglages/e-mail-de-test', ['test_to' => 'pas une adresse'], '/admin/reglages');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Adresse du destinataire invalide');
    }

    public function testAnInvalidSenderIsRefused(): void
    {
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['MAIL_FROM' => 'Patrimeter <pas une adresse>']], '/admin/reglages');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Expéditeur invalide');
        self::assertNull(self::service(InstanceSettings::class)->override('MAIL_FROM'));

        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['MAIL_FROM' => 'Patrimeter <alertes@example.test>']], '/admin/reglages');
        self::service(InstanceSettings::class)->reset();
        self::assertSame('Patrimeter <alertes@example.test>', self::service(InstanceSettings::class)->override('MAIL_FROM'));
    }
}
