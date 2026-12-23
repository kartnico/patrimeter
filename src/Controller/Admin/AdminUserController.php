<?php

declare(strict_types=1);

namespace Patrimeter\Controller\Admin;

use Patrimeter\Application\Admin\UserAdministration;
use Patrimeter\Application\PasswordReset;
use Patrimeter\Domain\EmailAddress;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Mail\MailDelivery;
use Patrimeter\Security\Admin\AdminAccounts;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Security\Admin\AdminUser;
use Patrimeter\Security\RetryDelay;
use Patrimeter\Security\Throttle\ClientNetwork;
use Patrimeter\Subscription\SubscriptionMode;
use Patrimeter\Subscription\Subscriptions;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Users of the instance, managed by the administrator (UserAdministration): list, creation with an activation link, link
 * for a lost password, suspension, reactivation, TOTP reset and deletion, one account or several ticked at once. The page
 * is read-only until the admin unlocks the actions with a code of their authenticator app (10 minutes); deleting also asks
 * the identifier typed again. The links are shown once, in the message after their creation.
 */
final class AdminUserController extends AbstractController
{
    private const string UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
    public const int UNLOCK_LIFETIME = 600;
    private const string UNLOCKED_UNTIL_KEY = '_patrimeter_admin_unlocked_until';
    /** Actions on several accounts at once, with what they say once done (translation keys). */
    private const array BULK = [
        'suspend' => '%count% compte suspendu : ses sessions sont terminées.|%count% comptes suspendus : leurs sessions sont terminées.',
        'reactivate' => '%count% compte réactivé.|%count% comptes réactivés.',
        'totp' => 'Application d\'authentification retirée de %count% compte : une nouvelle sera demandée à la prochaine connexion.|Application d\'authentification retirée de %count% comptes : une nouvelle sera demandée à la prochaine connexion.',
        'delete' => '%count% compte et ses données supprimés.|%count% comptes et leurs données supprimés.',
    ];

    public function __construct(
        private readonly UserAdministration $administration,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('/admin/utilisateurs', name: 'app_admin_users', methods: ['GET'])]
    public function index(Request $request, SubscriptionMode $mode, Subscriptions $subscriptions): Response
    {
        $until = self::number($request->getSession()->get(self::UNLOCKED_UNTIL_KEY));
        $unlocked = $until !== null && $until > $this->now();

        return $this->render('admin/users.html.twig', [
            'admin_section' => 'users',
            'users' => $this->administration->all(),
            'subscriptions' => $mode->isActive() ? $subscriptions->statuses() : null,
            'unlocked' => $unlocked,
            'unlocked_until' => $unlocked ? gmdate('Y-m-d\TH:i:s\Z', $until) : null,
        ]);
    }

    /** The actions on the users, unlocked for 10 minutes by a code of the admin's authenticator app. */
    #[Route('/admin/utilisateurs/deverrouiller', name: 'app_admin_users_unlock', methods: ['POST'])]
    public function unlock(Request $request, AdminAccounts $accounts, AdminJournal $journal, RateLimiterFactoryInterface $adminUnlockLimiter): Response
    {
        $admin = $this->getUser();
        if (!$admin instanceof AdminUser) {
            throw $this->createAccessDeniedException();
        }
        $request->getSession()->remove(self::UNLOCKED_UNTIL_KEY);
        $ip = $adminUnlockLimiter->create('ip:' . ClientNetwork::of($request));
        $account = $adminUnlockLimiter->create('admin:' . $admin->uuid);
        $limits = [$ip->consume(), $account->consume()];
        foreach ($limits as $limit) {
            if (!$limit->isAccepted()) {
                $wait = RetryDelay::seconds($limit);
                $this->addFlash('error', RetryDelay::sentence($wait));
                $response = $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
                $response->headers->set('Retry-After', (string) $wait);

                return $response;
            }
        }
        if (!$accounts->verifyLoginCode($admin, $request->request->getString('code'))) {
            $this->addFlash('error', t('Code incorrect ou déjà utilisé : les actions restent verrouillées.'));

            return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
        }
        $ip->reset();
        $account->reset();
        $request->getSession()->set(self::UNLOCKED_UNTIL_KEY, $this->now() + self::UNLOCK_LIFETIME);
        $journal->record(AdminJournal::ACTIONS_UNLOCKED);
        $this->addFlash('success', t('Actions déverrouillées pour 10 minutes.'));

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/utilisateurs/verrouiller', name: 'app_admin_users_lock', methods: ['POST'])]
    public function lock(Request $request): Response
    {
        $request->getSession()->remove(self::UNLOCKED_UNTIL_KEY);

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/utilisateurs', name: 'app_admin_user_create', methods: ['POST'])]
    public function create(Request $request, MailDelivery $mail): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        $identifier = UserAdministration::identifier($request->request->getString('identifier'));
        if ($identifier === null) {
            $this->addFlash('error', $mail->isConfigured()
                ? t('Saisissez une adresse e-mail, ou un identifiant de 3 à 40 caractères (lettres minuscules, chiffres, point, tiret ou tiret bas).')
                : t('Identifiant invalide : 3 à 40 caractères, lettres minuscules, chiffres, point, tiret ou tiret bas.'));
        } else {
            $link = $this->administration->create($identifier);
            if ($link === null) {
                $this->addFlash('error', t('Un compte existe déjà avec cet identifiant.'));
            } else {
                $params = ['%identifier%' => $identifier, '%link%' => $link];
                $this->addFlash('success', $mail->isConfigured() && EmailAddress::isEmail($identifier)
                    ? t('Compte « %identifier% » créé. Le lien d\'activation est aussi envoyé par e-mail : %link%', $params)
                    : t('Compte « %identifier% » créé. Transmettez ce lien d\'activation, affiché une seule fois : %link%', $params));
            }
        }

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/utilisateurs/{id}/activation', name: 'app_admin_user_activation', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function activation(Request $request, string $id): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        $link = $this->administration->renewActivation(UserId::fromString($id));
        $this->addFlash($link === null ? 'error' : 'success', $link === null
            ? t('Ce compte a déjà un mot de passe : pas de lien d\'activation.')
            : t('Nouveau lien d\'activation, affiché une seule fois : %link%', ['%link%' => $link]));

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/utilisateurs/{id}/mot-de-passe', name: 'app_admin_user_password_link', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function passwordLink(Request $request, string $id): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        $link = $this->administration->passwordLink(UserId::fromString($id));
        $this->addFlash($link === null ? 'error' : 'success', $link === null
            ? t('Ce compte n\'a pas encore de mot de passe : donnez-lui un lien d\'activation.')
            : t('Lien pour choisir un nouveau mot de passe, valable %hours% heures et affiché une seule fois. Transmettez-le à l\'utilisateur, qui aura besoin de sa clé de récupération pour garder ses données : %link%', ['%hours%' => intdiv(PasswordReset::HANDED_OVER_LIFETIME, 3600), '%link%' => $link]));

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/utilisateurs/{id}/suspendre', name: 'app_admin_user_suspend', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function suspend(Request $request, string $id): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        return $this->done($this->administration->suspend(UserId::fromString($id)), t('Compte suspendu : ses sessions sont terminées.'));
    }

    #[Route('/admin/utilisateurs/{id}/reactiver', name: 'app_admin_user_reactivate', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function reactivate(Request $request, string $id): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        return $this->done($this->administration->reactivate(UserId::fromString($id)), t('Compte réactivé.'));
    }

    #[Route('/admin/utilisateurs/{id}/totp', name: 'app_admin_user_totp_reset', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function resetTotp(Request $request, string $id): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        return $this->done($this->administration->resetTotp(UserId::fromString($id)), t('Application d\'authentification et codes de secours retirés : une nouvelle application sera demandée à la prochaine connexion.'));
    }

    #[Route('/admin/utilisateurs/{id}/acces-offert', name: 'app_admin_user_access', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function offerAccess(Request $request, string $id): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        $offered = $request->request->getString('offered') === '1';
        $done = $this->administration->offerAccess(UserId::fromString($id), $offered);
        $this->addFlash($done ? 'success' : 'error', match (true) {
            !$done => t('Cet utilisateur paie son abonnement : arrêtez-le d\'abord chez Stripe.'),
            $offered => t('Accès offert : cet utilisateur n\'a rien à payer.'),
            default => t('Accès offert retiré : un abonnement lui sera demandé.'),
        });

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/utilisateurs/{id}/supprimer', name: 'app_admin_user_delete', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function delete(Request $request, string $id): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        $user = UserId::fromString($id);
        $line = null;
        foreach ($this->administration->all() as $candidate) {
            if ($candidate['id'] === $id) {
                $line = $candidate;
            }
        }
        $typed = mb_strtolower(trim($request->request->getString('confirm_identifier')));
        if ($line === null || $typed !== ($line['email'] ?? $id)) {
            $this->addFlash('error', t('L\'identifiant saisi n\'est pas celui du compte : rien n\'a été supprimé.'));

            return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
        }
        if (!$this->administration->delete($user)) {
            $this->addFlash('error', t('Rien n\'a été supprimé : Stripe n\'a pas confirmé l\'arrêt de l\'abonnement. Réessayez dans quelques minutes.'));

            return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
        }

        return $this->done(true, t('Compte et données supprimés.'));
    }

    /**
     * One action on the accounts ticked in the list, demonstration accounts left out. Deleting asks for the number of
     * accounts typed again; each account is recorded in the journal as by its own action.
     */
    #[Route('/admin/utilisateurs/lot', name: 'app_admin_users_bulk', methods: ['POST'])]
    public function bulk(Request $request): Response
    {
        if (!$this->isUnlocked($request)) {
            return $this->locked();
        }
        $ticked = array_filter($request->request->all('ids'), static fn(mixed $id): bool => is_string($id) && preg_match('/\A' . self::UUID . '\z/', $id) === 1);
        $ids = [];
        foreach ($this->administration->all() as $line) {
            if (!$line['demo'] && in_array($line['id'], $ticked, true)) {
                $ids[] = UserId::fromString($line['id']);
            }
        }
        $action = $request->request->getString('action');
        if ($ids === [] || !isset(self::BULK[$action])) {
            $this->addFlash('error', t('Cochez au moins un compte et choisissez une action.'));

            return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
        }
        if ($action === 'delete' && trim($request->request->getString('confirm')) !== (string) count($ids)) {
            $this->addFlash('error', t('Le nombre saisi n\'est pas celui des comptes cochés : rien n\'a été supprimé.'));

            return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
        }
        $done = 0;
        foreach ($ids as $id) {
            $done += (int) match ($action) {
                'suspend' => $this->administration->suspend($id),
                'reactivate' => $this->administration->reactivate($id),
                'totp' => $this->administration->resetTotp($id),
                default => $this->administration->delete($id),
            };
        }
        $this->addFlash('success', t(self::BULK[$action], ['%count%' => $done]));

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }

    private function isUnlocked(Request $request): bool
    {
        $until = self::number($request->getSession()->get(self::UNLOCKED_UNTIL_KEY));

        return $until !== null && $until > $this->now();
    }

    private function locked(): Response
    {
        $this->addFlash('error', t('Lecture seule : déverrouillez d\'abord les actions avec un code de votre application d\'authentification.'));

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private static function number(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private function done(bool $done, \Symfony\Contracts\Translation\TranslatableInterface $message): Response
    {
        $this->addFlash($done ? 'success' : 'error', $done ? $message : t('Compte introuvable.'));

        return $this->redirectToRoute('app_admin_users', status: Response::HTTP_SEE_OTHER);
    }
}
