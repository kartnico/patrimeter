<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Infrastructure\Mail\MailDelivery;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestAdmin;
use Symfony\Component\HttpFoundation\Response;

/**
 * Without SMTP, the mailer would accept a message and drop it: the test email of the administration says that no
 * server is set instead of announcing a sending (regression of the 3.14.0 review).
 */
final class AdminTestEmailWithoutSmtpTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        self::getContainer()->set(MailDelivery::class, new MailDelivery(null, self::service(InstanceSettings::class)));
        $secret = TestAdmin::create(static::getContainer());
        $this->adminLogIn($secret);
        self::assertResponseRedirects('/admin', Response::HTTP_SEE_OTHER);
    }

    public function testNoTestEmailIsAnnouncedWithoutSmtp(): void
    {
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['ADMIN_EMAIL' => 'alertes@example.test']], '/admin/reglages');
        $this->submit('/admin/reglages/e-mail-de-test', ['test_to' => 'alertes@example.test'], '/admin/reglages');
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Aucun serveur d\'envoi');
    }
}
