<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Application\Admin\UserAdministration;
use Patrimeter\Domain\PasswordPolicy;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Security\OneTimeTokens;
use Patrimeter\Security\PasswordRules;
use Patrimeter\Security\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Activation of an account created by the administrator: the link (single use, 7 days) lets the user choose their
 * password; the authenticator app comes at the first sign-in, as for any new account. A link of an account that already
 * has a password, expired or already used is refused.
 */
final class ActivationController extends AbstractController
{
    private const string TOKEN = '[A-Za-z0-9_-]{22}\.[A-Za-z0-9_-]{43}';

    public function __construct(
        private readonly OneTimeTokens $tokens,
        private readonly UserRepository $users,
        private readonly PasswordRules $passwordRules,
    ) {}

    #[Route('/activation/{token}', name: 'app_activation', requirements: ['token' => self::TOKEN], methods: ['GET'])]
    public function form(#[\SensitiveParameter] string $token): Response
    {
        return $this->renderForm($token, null);
    }

    #[Route('/activation/{token}', name: 'app_activation_submit', requirements: ['token' => self::TOKEN], methods: ['POST'])]
    public function submit(Request $request, #[\SensitiveParameter] string $token, PasswordHasherFactoryInterface $hashers): Response
    {
        $user = $this->pendingUser($token);
        if ($user === null) {
            return $this->renderForm($token, null);
        }
        $password = $request->request->getString('password');
        $identifier = $this->users->find($user)['email'] ?? null;
        $error = $this->passwordRules->violation($password, $identifier);
        if ($error === null && !hash_equals($password, $request->request->getString('password_confirmation'))) {
            $error = t('Les deux mots de passe ne correspondent pas.');
        }
        if ($error !== null) {
            return $this->renderForm($token, $error, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($this->tokens->consume($token, UserAdministration::ACTIVATION) === null
            || !$this->users->setFirstPassword($user, $hashers->getPasswordHasher(User::class)->hash($password))) {
            return $this->renderForm($token, null);
        }
        $this->addFlash('success', t('Compte activé. Connectez-vous : vous configurerez ensuite votre application d\'authentification.'));

        return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
    }

    /** Account of a valid link, still without password. */
    private function pendingUser(#[\SensitiveParameter] string $token): ?UserId
    {
        $user = $this->tokens->peek($token, UserAdministration::ACTIVATION);
        $account = $user === null ? null : $this->users->find($user);

        return $account === null || $account['password_hash'] !== null ? null : $user;
    }

    private function renderForm(#[\SensitiveParameter] string $token, string|TranslatableInterface|null $error, int $status = Response::HTTP_OK): Response
    {
        $user = $this->pendingUser($token);
        if ($user === null) {
            return $this->render('activation/invalid.html.twig', [], new Response(status: Response::HTTP_NOT_FOUND));
        }

        return $this->render('activation/form.html.twig', [
            'token' => $token,
            'identifier' => $this->users->find($user)['email'] ?? '',
            'error' => $error,
            'min_length' => PasswordPolicy::MIN_LENGTH,
        ], new Response(status: $status));
    }
}
