<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Infrastructure\Mail\AccountMailer;
use Patrimeter\Infrastructure\Persistence\PortfolioReset;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Security\AuthJournal;
use Patrimeter\Security\CurrentUser;
use Patrimeter\Security\Reauthentication;
use Patrimeter\Subscription\StripeFailure;
use Patrimeter\Subscription\Subscriptions;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Deletion of one's own account (My account > Profile): identity confirmed less than 5 minutes ago, then the address
 * or the login of the account typed again; sign out (session and vault cookie), then deletion of the user and of all
 * their data. Reset of the portfolio (same tab): password and ticked box, then erasure of the portfolio data only; the
 * account, its sign-in methods and its keys stay. Both are recorded in the log and confirmed by e-mail.
 */
final class AccountDeletionController extends AbstractController
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly Reauthentication $reauthentication,
        private readonly UserRepository $users,
        private readonly AccountMailer $mailer,
        private readonly AuthJournal $journal,
        private readonly LoggerInterface $logger,
        private readonly Subscriptions $subscriptions,
    ) {}

    #[Route('/securite/reinitialiser-les-donnees', name: 'app_data_reset', methods: ['POST'])]
    public function reset(Request $request, PortfolioReset $reset): Response
    {
        $user = $this->currentUser->user();
        if ($request->request->getString('confirm') !== '1'
            || !$this->reauthentication->confirm($request, $user, $request->request->getString('password'))['confirmed']) {
            $this->addFlash('error', t('Confirmation refusée : vos données sont inchangées.'));

            return $this->redirectToRoute('app_security', status: Response::HTTP_SEE_OTHER);
        }
        // Erased and recorded together: never data lost without a trace; the e-mail only once both are committed.
        $reset->erase($user->id, fn() => $this->journal->record($user->id, AuthJournal::PORTFOLIO_RESET, $request));
        $this->logger->notice('Portfolio data reset.', ['user' => $user->id->value]);
        if ($user->email !== null) {
            $this->mailer->send($user->email, t('Patrimeter : données patrimoniales réinitialisées'), 'security_notice', [
                'event' => t('Vos données patrimoniales ont été effacées. Votre compte et vos moyens de connexion sont conservés.'),
            ]);
        }
        $this->addFlash('success', t('Vos données patrimoniales ont été réinitialisées.'));

        return $this->redirectToRoute('app_dashboard', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/securite/supprimer-le-compte', name: 'app_security_delete_account', methods: ['POST'])]
    public function delete(Request $request, Security $security): Response
    {
        $user = $this->currentUser->user();
        if (!$this->reauthentication->isFresh($request)) {
            $this->addFlash('error', t('Pour cette action, confirmez d\'abord votre identité (mot de passe).'));

            return $this->redirectToRoute('app_security', status: Response::HTTP_SEE_OTHER);
        }
        // The address or the login of the account, typed again (or, for an account without either, the ticked box).
        $confirmed = $user->email !== null
            ? mb_strtolower(trim($request->request->getString('confirm_email'))) === $user->email
            : $request->request->getString('confirm') === '1';
        if (!$confirmed) {
            $this->addFlash('error', match (true) {
                $user->hasEmailAddress() => t('L\'adresse saisie n\'est pas celle du compte : rien n\'a été supprimé.'),
                $user->email !== null => t('L\'identifiant saisi n\'est pas celui du compte : rien n\'a été supprimé.'),
                default => t('Cochez la case de confirmation pour supprimer votre compte.'),
            });

            return $this->redirectToRoute('app_security', status: Response::HTTP_SEE_OTHER);
        }

        try {
            $this->subscriptions->stop($user->id);
        } catch (StripeFailure $failure) {
            $this->logger->error('Stripe: {reason}', ['reason' => $failure->getMessage()]);
            $this->addFlash('error', t('Votre abonnement n\'a pas pu être arrêté : rien n\'a été supprimé. Réessayez dans quelques minutes.'));

            return $this->redirectToRoute('app_security', status: Response::HTTP_SEE_OTHER);
        }

        // Sign out first (the sign-out is recorded in the log of the user), then delete; the language of the emails is
        // read before, while the account exists.
        $locale = $this->users->emailLocale($user->id);
        $logout = $security->logout(false);
        $this->users->delete($user->id);
        $this->logger->notice('Account deleted.', ['user' => $user->id->value]);
        if ($user->email !== null) {
            $this->mailer->send($user->email, t('Patrimeter : compte supprimé'), 'security_notice', [
                'event' => t('Votre compte et toutes ses données ont été supprimés.'),
                'access_lost' => true,
            ], $locale);
        }
        $this->addFlash('success', t('Votre compte et toutes ses données ont été supprimés.'));

        $response = $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        foreach ($logout?->headers->getCookies() ?? [] as $cookie) {
            $response->headers->setCookie($cookie);
        }

        return $response;
    }
}
