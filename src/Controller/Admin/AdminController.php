<?php

declare(strict_types=1);

namespace Patrimeter\Controller\Admin;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Http\SecurityHeadersSubscriber;
use Patrimeter\Infrastructure\Mail\MailDelivery;
use Patrimeter\Infrastructure\Persistence\DatabaseMaintenance;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Security\Admin\AdminAccounts;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Security\Admin\AdminLoginAuthenticator;
use Patrimeter\Security\AuthJournal;
use Patrimeter\Twig\VersionExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Administration of the instance (admin firewall, ROLE_ADMIN): its sign-in page, the status of the instance and the
 * journal of the admin's actions. Nothing here reads a portfolio: the admin sees the users' metadata only.
 */
final class AdminController extends AbstractController
{
    /** Step 1 of the sign-in: login and password (AdminLoginAuthenticator::checkPassword). */
    #[Route('/admin/connexion', name: 'app_admin_login', methods: ['GET', 'POST'])]
    public function login(Request $request, AdminAccounts $accounts, AdminLoginAuthenticator $authenticator): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('app_admin', status: Response::HTTP_SEE_OTHER);
        }
        // No admin yet: the installation wizard creates it.
        if (!$accounts->exists()) {
            return $this->redirectToRoute('app_setup', status: Response::HTTP_SEE_OTHER);
        }
        if ($request->isMethod('POST')) {
            return $authenticator->checkPassword($request);
        }

        return $this->render('admin/login.html.twig', ['error' => null, 'last_login' => '']);
    }

    #[Route('/admin/connexion/recuperation', name: 'app_admin_recovery', methods: ['GET'])]
    public function recovery(): Response
    {
        return $this->render('admin/recovery.html.twig');
    }

    /** Step 2: the code of the authenticator app (the POST is handled by AdminLoginAuthenticator). */
    #[Route('/admin/connexion/code', name: 'app_admin_login_code', methods: ['GET', 'POST'])]
    public function loginCode(Request $request, AdminLoginAuthenticator $authenticator): Response
    {
        if ($authenticator->pendingLogin($request->getSession()) === null) {
            return $this->redirectToRoute('app_admin_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/login_code.html.twig', ['error' => null]);
    }

    #[Route('/admin/deconnexion', name: 'app_admin_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par le pare-feu (security.yaml, logout).');
    }

    #[Route('/admin', name: 'app_admin', methods: ['GET'])]
    public function status(
        InstanceSettings $settings,
        MailDelivery $delivery,
        #[Autowire('%env(DEFAULT_URI)%')]
        string $defaultUri,
        UserRepository $users,
        DatabaseMaintenance $database,
        VersionExtension $version,
        #[Autowire('%kernel.project_dir%/var')]
        string $varDirectory,
        #[Autowire('%env(default::PATRIMETER_INSTALL)%')]
        ?string $install = null,
    ): Response {
        $summaries = $users->summaries([AuthJournal::LOGIN, AuthJournal::LOGIN_TRUSTED_BROWSER]);
        $free = @disk_free_space($varDirectory);

        return $this->render('admin/status.html.twig', [
            'admin_section' => 'status',
            'configuration' => $settings->overview($defaultUri, $delivery->isConfigured()),
            'version' => $version->version(),
            'revision' => $version->revision(),
            // Set by the container image (docker/Dockerfile); otherwise the archive installed on Linux.
            'container' => $install === 'container',
            'latest_release_url' => SecurityHeadersSubscriber::LATEST_RELEASE_URL,
            'php_version' => PHP_VERSION,
            'database_size' => $database->size(),
            'free_space' => $free === false ? null : (int) $free,
            'users' => count(array_filter($summaries, static fn(array $user): bool => !$user['demo'])),
            'demo_users' => count(array_filter($summaries, static fn(array $user): bool => $user['demo'])),
        ]);
    }

    #[Route('/admin/journal', name: 'app_admin_journal', methods: ['GET'])]
    public function journal(AdminJournal $journal): Response
    {
        return $this->render('admin/journal.html.twig', ['admin_section' => 'journal', 'lines' => $journal->latest()]);
    }
}
