<?php

declare(strict_types=1);

namespace Patrimeter\Security\Admin;

use Patrimeter\Http\Flash;
use Patrimeter\Http\Sentences;
use Patrimeter\Security\LoginThrottledException;
use Patrimeter\Security\PasswordLoginAuthenticator;
use Patrimeter\Security\RetryDelay;
use Patrimeter\Security\Throttle\AuthThrottle;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Csrf\TokenStorage\ClearableTokenStorageInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\CustomCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Twig\Environment;

use function Symfony\Component\Translation\t;

/**
 * Sign-in of the administrator (admin firewall), in two steps.
 *
 * 1. /admin/connexion: login and password (checkPassword(), called by AdminController). When right, the session
 *    (renewed) remembers the admin for 5 minutes, without any secret, and the code page follows.
 * 2. /admin/connexion/code: a code of the authenticator app, checked here; only then is the admin signed in. A code is
 *    never accepted twice.
 *
 * Attempts are limited by IP and by login at each step (AuthThrottle, under "admin:" and "admin-code:" identifiers); a
 * wrong login and a wrong password get the same answer, after the same delay.
 */
final class AdminLoginAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public const string LOGIN_ROUTE = 'app_admin_login';
    public const string CODE_ROUTE = 'app_admin_login_code';
    public const string LOGIN_AT_KEY = '_patrimeter_admin_login_at';
    private const string PENDING_ACCOUNT_KEY = '_patrimeter_admin_pending_account';
    private const string PENDING_UNTIL_KEY = '_patrimeter_admin_pending_until';
    /** Time left to type the code after the password. */
    private const int PENDING_LIFETIME = 300;
    private const string CSRF_TOKEN_ID = 'patrimeter';
    private const int MAX_PASSWORD_BYTES = 4096;

    public function __construct(
        private readonly AdminAccounts $accounts,
        private readonly AdminProvider $provider,
        private readonly AdminJournal $journal,
        private readonly AuthThrottle $throttle,
        private readonly PasswordHasherFactoryInterface $hashers,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        #[Autowire(service: 'security.csrf.token_storage')]
        private readonly ClearableTokenStorageInterface $csrfTokens,
        private readonly UrlGeneratorInterface $urls,
        private readonly Environment $twig,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * Step 1: the login and the password. Right, the code page (303); wrong or throttled, the sign-in page again with
     * the reason.
     */
    public function checkPassword(Request $request): Response
    {
        $login = self::login($request);
        $ip = PasswordLoginAuthenticator::clientIp($request);
        $wait = $this->throttle->passwordRetryAfter($ip, 'admin:' . $login);
        if ($wait > 0) {
            return $this->page('admin/login.html.twig', ['error' => Sentences::of(t('Trop de tentatives.'), RetryDelay::sentence($wait)), 'last_login' => $login], Response::HTTP_TOO_MANY_REQUESTS, $wait);
        }
        $password = $request->request->getString('password');
        $admin = $this->passwordHolder($login, strlen($password) > self::MAX_PASSWORD_BYTES ? '' : $password);
        if ($admin === null) {
            $this->throttle->recordPasswordFailure($ip, 'admin:' . $login);
            $wait = $this->throttle->passwordRetryAfter($ip, 'admin:' . $login);

            return $this->page('admin/login.html.twig', ['error' => Sentences::of(t('Identifiant ou mot de passe incorrect.'), $wait > 0 ? RetryDelay::sentence($wait) : null), 'last_login' => $login], Response::HTTP_UNAUTHORIZED, $wait);
        }
        $this->throttle->recordPasswordSuccess($ip, 'admin:' . $login);
        $session = $request->getSession();
        $session->migrate(true);
        $session->set(self::PENDING_ACCOUNT_KEY, new AdminUser($admin->uuid, $admin->login, null, $admin->sessionStamp));
        $session->set(self::PENDING_UNTIL_KEY, $this->now() + self::PENDING_LIFETIME);

        return new RedirectResponse($this->urls->generate(self::CODE_ROUTE), Response::HTTP_SEE_OTHER);
    }

    /** Login of the admin whose password was right a moment ago, waiting for the code; null otherwise. */
    public function pendingLogin(SessionInterface $session): ?string
    {
        $pending = self::pendingAccount($session->get(self::PENDING_ACCOUNT_KEY));
        $until = self::number($session->get(self::PENDING_UNTIL_KEY));

        return $until !== null && $until >= $this->now() ? $pending?->login : null;
    }

    #[\Override]
    public function supports(Request $request): bool
    {
        return $request->isMethod('POST') && $request->attributes->get('_route') === self::CODE_ROUTE;
    }

    /** Step 2: the code of the authenticator app, for the admin of step 1. */
    #[\Override]
    public function authenticate(Request $request): Passport
    {
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $request->request->getString('_csrf')))) {
            throw new InvalidCsrfTokenException();
        }
        $login = $this->pendingLogin($request->getSession())
            ?? throw new CustomUserMessageAuthenticationException('Session de connexion expirée.');
        $wait = $this->throttle->passwordRetryAfter(PasswordLoginAuthenticator::clientIp($request), 'admin-code:' . $login);
        if ($wait > 0) {
            throw new LoginThrottledException($wait);
        }
        $code = $request->request->getString('code');

        return new Passport(
            new UserBadge($login, function (string $identifier) use ($request): AdminUser {
                $session = $request->getSession();
                $pending = self::pendingAccount($session->get(self::PENDING_ACCOUNT_KEY));
                $admin = $this->provider->loadUserByIdentifier($identifier);
                if ($pending === null || !$pending->isEqualTo($admin)) {
                    $session->remove(self::PENDING_ACCOUNT_KEY);
                    throw new CustomUserMessageAuthenticationException('Session de connexion expirée.');
                }

                return $admin;
            }),
            new CustomCredentials(fn(mixed $unused, UserInterface $admin): bool => $admin instanceof AdminUser && $this->accounts->verifyLoginCode($admin, $code), null),
        );
    }

    #[\Override]
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        $session = $request->getSession();
        $login = (string) $this->pendingLogin($session);
        $this->throttle->recordPasswordSuccess(PasswordLoginAuthenticator::clientIp($request), 'admin-code:' . $login);
        $session->remove(self::PENDING_ACCOUNT_KEY);
        $session->remove(self::PENDING_UNTIL_KEY);
        $this->csrfTokens->clear();
        $session->set(self::LOGIN_AT_KEY, $this->now());
        $this->journal->record(AdminJournal::SIGN_IN);

        return new RedirectResponse($this->urls->generate('app_admin'), Response::HTTP_SEE_OTHER);
    }

    #[\Override]
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        if ($exception instanceof InvalidCsrfTokenException) {
            Flash::add($request, 'error', t('Le formulaire a expiré : rien n\'a été enregistré. Veuillez réessayer.'));

            return new RedirectResponse($this->urls->generate(self::CODE_ROUTE), Response::HTTP_SEE_OTHER);
        }
        $login = $this->pendingLogin($request->getSession());
        if ($login === null) {
            Flash::add($request, 'error', t('Connexion expirée : saisissez de nouveau votre identifiant et votre mot de passe.'));

            return new RedirectResponse($this->urls->generate(self::LOGIN_ROUTE), Response::HTTP_SEE_OTHER);
        }
        if ($exception instanceof LoginThrottledException) {
            return $this->page('admin/login_code.html.twig', ['error' => Sentences::of(t('Trop de tentatives.'), RetryDelay::sentence($exception->retryAfter))], Response::HTTP_TOO_MANY_REQUESTS, $exception->retryAfter);
        }
        $ip = PasswordLoginAuthenticator::clientIp($request);
        $this->throttle->recordPasswordFailure($ip, 'admin-code:' . $login);
        $wait = $this->throttle->passwordRetryAfter($ip, 'admin-code:' . $login);

        return $this->page('admin/login_code.html.twig', ['error' => Sentences::of(t('Code incorrect ou déjà utilisé.'), $wait > 0 ? RetryDelay::sentence($wait) : null)], Response::HTTP_UNAUTHORIZED, $wait);
    }

    #[\Override]
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse($this->urls->generate(self::LOGIN_ROUTE), Response::HTTP_SEE_OTHER);
    }

    /** The admin whose password this is; otherwise null, after a hash computed all the same (same delay). */
    private function passwordHolder(string $login, #[\SensitiveParameter] string $password): ?AdminUser
    {
        $hasher = $this->hashers->getPasswordHasher(AdminUser::class);
        try {
            $admin = $this->provider->loadUserByIdentifier($login === '' ? '-' : $login);
        } catch (UserNotFoundException) {
            if ($password !== '') {
                $hasher->hash($password);
            }

            return null;
        }
        $hash = $admin->getPassword();

        return $hash !== null && $password !== '' && $hasher->verify($hash, $password) ? $admin : null;
    }

    /** @param array<string, mixed> $context */
    private function page(string $template, array $context, int $status, int $retryAfter = 0): Response
    {
        $response = new Response($this->twig->render($template, $context), $status);
        if ($retryAfter > 0) {
            $response->headers->set('Retry-After', (string) $retryAfter);
        }

        return $response;
    }

    private static function pendingAccount(mixed $value): ?AdminUser
    {
        return $value instanceof AdminUser ? $value : null;
    }

    private static function number(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private static function login(Request $request): string
    {
        return mb_strtolower(mb_substr(trim($request->request->getString('login')), 0, AdminAccounts::LOGIN_MAX_LENGTH));
    }
}
