<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Domain\EmailAddress;
use Patrimeter\Domain\PasswordPolicy;
use Patrimeter\Http\InstallationChecks;
use Patrimeter\Security\Admin\AdminAccounts;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Security\PasswordRules;
use Patrimeter\Security\TwoFactor\TotpEnrollment;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Installation wizard: creates the admin account of the instance, as long as there is none.
 *
 * 1. The setup code printed on the server (app:admin:setup-code, never in a log), a login and a password:
 *    the account is saved waiting for its authenticator app.
 * 2. The QR code, then a first TOTP code: the account becomes usable, the setup code is spent, and the admin signs in
 *    on /admin/connexion.
 *
 * Whoever does not hold the code cannot go further than the first page; once an admin exists, the wizard answers 404.
 * The users come afterwards from the administration, from registration or from app:user:create.
 */
final class SetupController extends AbstractController
{
    private const string PENDING_KEY = '_patrimeter_admin_setup';

    public function __construct(
        private readonly AdminAccounts $accounts,
        private readonly PasswordRules $passwordRules,
        private readonly InstallationChecks $checks,
    ) {}

    #[Route('/installation', name: 'app_setup', methods: ['GET'])]
    public function form(Request $request): Response
    {
        $this->denyUnlessNeeded();

        return $this->renderForm($request, '', []);
    }

    #[Route('/installation', name: 'app_setup_submit', methods: ['POST'])]
    public function submit(Request $request): Response
    {
        $this->denyUnlessNeeded();
        $typedLogin = mb_substr(trim($request->request->getString('login')), 0, AdminAccounts::LOGIN_MAX_LENGTH);
        $login = EmailAddress::normalizeLogin($typedLogin);
        $password = $request->request->getString('password');
        $errors = [];
        if (!$this->accounts->isSetupCodeValid($request->request->getString('code'))) {
            $errors['code'] = t('Code d\'installation incorrect ou expiré : affichez-en un nouveau avec la commande app:admin:setup-code.');
        }
        if ($login === null) {
            $errors['login'] = t('Identifiant invalide : 3 à 40 caractères, lettres minuscules, chiffres, point, tiret ou tiret bas.');
        }
        $passwordError = $this->passwordRules->violation($password, $login);
        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        } elseif (!hash_equals($password, $request->request->getString('password_confirmation'))) {
            $errors['password_confirmation'] = t('Les deux mots de passe ne correspondent pas.');
        }
        if ($login === null || $errors !== []) {
            return $this->renderForm($request, $typedLogin, $errors, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $uuid = $this->accounts->startSetup($login, $password, $request->request->getString('code')) ?? throw $this->createNotFoundException();
        $request->getSession()->migrate(true);
        $request->getSession()->set(self::PENDING_KEY, $uuid);

        return $this->redirectToRoute('app_setup_totp', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/installation/application', name: 'app_setup_totp', methods: ['GET'])]
    public function totp(Request $request): Response
    {
        return $this->renderTotp($request, null);
    }

    #[Route('/installation/application', name: 'app_setup_totp_submit', methods: ['POST'])]
    public function confirmTotp(Request $request, AdminJournal $journal): Response
    {
        $uuid = $this->pendingUuid($request);
        if (!$this->accounts->isPendingSetupCurrent($uuid)) {
            // A newer setup code was printed, or this one expired: the attempt ends, start again with the code in force.
            $request->getSession()->remove(self::PENDING_KEY);
            $this->addFlash('error', t('Le code d\'installation a été remplacé ou a expiré : recommencez avec le code en vigueur.'));

            return $this->redirectToRoute('app_setup', status: Response::HTTP_SEE_OTHER);
        }
        if (!$this->accounts->confirmSetup($uuid, $request->request->getString('code'))) {
            return $this->renderTotp($request, t('Code incorrect : vérifiez l\'heure de votre téléphone et saisissez le code affiché.'), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $request->getSession()->remove(self::PENDING_KEY);
        $journal->record(AdminJournal::SETUP, $this->accounts->login());
        $this->addFlash('success', t('Compte d\'administration créé. Connectez-vous avec votre identifiant, votre mot de passe et un code de l\'application.'));

        return $this->redirectToRoute('app_admin_login', status: Response::HTTP_SEE_OTHER);
    }

    /** Once the instance has an admin, the wizard is gone. */
    private function denyUnlessNeeded(): void
    {
        if ($this->accounts->exists()) {
            throw $this->createNotFoundException();
        }
    }

    /** Account started by this browser at step 1; otherwise back to step 1. */
    private function pendingUuid(Request $request): string
    {
        $this->denyUnlessNeeded();
        $uuid = $request->getSession()->get(self::PENDING_KEY);
        if (!is_string($uuid) || $this->accounts->pendingSecret($uuid) === null) {
            throw $this->createNotFoundException();
        }

        return $uuid;
    }

    private function renderTotp(Request $request, ?TranslatableInterface $error, int $status = Response::HTTP_OK): Response
    {
        $uuid = $this->pendingUuid($request);
        if (!$this->accounts->isPendingSetupCurrent($uuid)) {
            return $this->redirectToRoute('app_setup', status: Response::HTTP_SEE_OTHER);
        }
        $secret = (string) $this->accounts->pendingSecret($uuid);
        $login = (string) $this->accounts->login();

        return $this->render('setup/totp.html.twig', [
            'checks' => $this->checks->of($request),
            'provisioning_uri' => $this->accounts->provisioningUri($login, $secret),
            'secret' => TotpEnrollment::formatSecret($secret),
            'error' => $error,
        ], new Response(status: $status));
    }

    /** @param array<string, string|TranslatableInterface> $errors messages by field, translated on display */
    private function renderForm(Request $request, string $login, array $errors, int $status = Response::HTTP_OK): Response
    {
        return $this->render('setup/index.html.twig', [
            'checks' => [InstallationChecks::https($request)],
            'login' => $login,
            'errors' => $errors,
            'min_length' => PasswordPolicy::MIN_LENGTH,
        ], new Response(status: $status));
    }
}
