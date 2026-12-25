<?php

declare(strict_types=1);

namespace Patrimeter\Security;

use Patrimeter\Application\Demo\DemoAccounts;
use Patrimeter\Http\Flash;
use Patrimeter\Http\InternalPath;
use Patrimeter\Security\Vault\Vault;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Restrictions of the demonstration accounts (DemoAccounts), before any controller:
 * - the wealth, monthly entry, accounts, properties, goals, indicators, budget, scenarios and export screens can be used.
 *   The other pages of a signed-in user (profile, security, AI agents, Carbure, family) are shown as they are, but nothing
 *   can be done there: never a security setting, an authentication method, a token of the API, an import, a request to
 *   another server nor anything that sends an email. Any other address leads back to the dashboard;
 * - writes are limited per account (rate and size of the request) and stop at the quota of stored rows, deleting
 *   remaining possible;
 * - at the end of its lifetime, or if the mode has been disabled, the account is deleted and its session closed;
 *   signing out deletes it too.
 */
final class DemoGuard implements EventSubscriberInterface
{
    /** Routes a demonstration account may use. */
    public const array ALLOWED_ROUTES = [
        'app_login', 'app_logout', 'app_theme', 'app_locale', 'app_demo_start', 'app_demo_tour',
        'app_dashboard', 'app_report',
        'app_entry', 'app_entry_save',
        'app_welcome_express', 'app_welcome_level', 'app_welcome_scope', 'app_welcome_pyramid', 'app_welcome_accounts',
        'app_welcome_questions', 'app_welcome_questions_save',
        'app_accounts', 'app_account_new', 'app_account_create', 'app_account_edit', 'app_account_update',
        'app_account_archive', 'app_account_unarchive', 'app_account_delete', 'app_statement_save', 'app_statement_delete',
        'app_properties', 'app_property_new', 'app_property_create', 'app_share_save', 'app_share_delete', 'app_account_link',
        'app_budget', 'app_budget_entry', 'app_budget_entry_save', 'app_budget_month_delete',
        'app_budget_household', 'app_budget_household_save',
        'app_budget_category_create', 'app_budget_category_edit', 'app_budget_category_update', 'app_budget_category_delete',
        'app_budget_line_create', 'app_budget_line_edit', 'app_budget_line_update', 'app_budget_line_delete',
        'app_budget_category_move', 'app_budget_line_move',
        'app_data', 'app_data_export',
        'app_goals', 'app_goal_entry', 'app_goal_new', 'app_goal_create', 'app_goal_edit', 'app_goal_update', 'app_goal_delete',
        'app_indicators', 'app_indicator_create', 'app_indicator_edit', 'app_indicator_update', 'app_indicator_delete',
        'app_challenges', 'app_challenges_style', 'app_challenges_settings',
        'app_simulation', 'app_simulation_scenarios', 'app_simulation_compute', 'app_simulation_results',
        'app_simulation_scenario_new', 'app_simulation_scenario_create', 'app_simulation_scenario_edit',
        'app_simulation_scenario_update', 'app_simulation_scenario_delete',
        'app_simulation_scenario_kind', 'app_projection', 'app_projection_new', 'app_projection_edit', 'app_projection_compute',
        'app_projection_results', 'app_projection_create', 'app_projection_update', 'app_projection_delete',
        'app_credit', 'app_credit_compute', 'app_credit_create', 'app_credit_update', 'app_credit_delete',
    ];

    /** Pages shown to a demonstration account as to any user, so that the menus are the same; their forms are refused. */
    public const array SHOWN_ROUTES = [
        'app_security', 'app_security_signin', 'app_security_agents', 'app_security_api_reference',
        'app_security_api_description', 'app_security_api_description_en', 'app_budget_carbure', 'app_family', 'app_data_csv_model',
    ];

    /** Requests of a script (webauthn.js), which then sends the form itself to know why it is refused. */
    private const array SCRIPT_ROUTES = ['app_passkey_options', 'app_security_password_passkey_options'];

    /**
     * Writes that store nothing more: allowed even when the quota is reached, and not counted. The simulation is
     * computed by POST (its amounts stay out of the addresses) without storing anything.
     */
    private const array FREE_ROUTES = [
        'app_logout', 'app_theme', 'app_locale', 'app_data_export', 'app_demo_tour',
        'app_account_archive', 'app_account_delete', 'app_statement_delete', 'app_share_delete', 'app_indicator_delete',
        'app_budget_month_delete', 'app_budget_category_delete', 'app_budget_line_delete', 'app_goal_delete', 'app_simulation_scenario_delete',
        'app_projection_delete', 'app_credit_delete',
        'app_budget_category_move', 'app_budget_line_move', 'app_simulation_compute', 'app_simulation_results',
        'app_projection_compute', 'app_projection_results', 'app_credit_compute',
    ];

    /** Largest form a demonstration account may send (nginx accepts 64 KiB). */
    public const int MAX_BODY_BYTES = 32 * 1024;

    /** After the firewall (8) and the CSRF check (7), like AccountGateSubscriber. */
    private const int PRIORITY = 6;

    /** Last page shown, in the session: where a refused form leads back, as the browser never says it (Referrer-Policy). */
    private const string LAST_PAGE = '_patrimeter_demo_page';

    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly DemoAccounts $demo,
        private readonly Vault $vault,
        private readonly TokenStorageInterface $tokens,
        private readonly UrlGeneratorInterface $urls,
        private readonly RateLimiterFactoryInterface $demoWriteLimiter,
    ) {}

    /** True if the account may use a route: always, except a demonstration account. */
    public static function allows(?User $user, string $route): bool
    {
        return $user?->isDemo() !== true || in_array($route, self::ALLOWED_ROUTES, true);
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', self::PRIORITY],
            // After Symfony's own listener (0), which gives the response its type.
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
            LogoutEvent::class => 'onLogout',
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->attributes->getBoolean('_stateless')) {
            return;
        }
        $user = $this->currentUser->authenticated();
        if ($user === null || !$user->isDemo()) {
            return;
        }
        if (!$this->demo->isEnabled() || $this->demo->hasExpired($user) || !$this->vault->isUnlocked($user->id)) {
            $this->demo->end($user->id);
            if ($request->hasSession()) {
                $request->getSession()->invalidate();
            }
            $this->tokens->setToken(null);
            Flash::add($request, 'info', t('La démonstration est terminée : le compte et ses données ont été supprimés.'));
            $event->setResponse(new RedirectResponse($this->urls->generate('app_login'), Response::HTTP_SEE_OTHER));

            return;
        }

        $route = $request->attributes->getString('_route');
        if ($route === '' || str_starts_with($route, '_')) {
            return;
        }
        if ($request->isMethodSafe() && in_array($route, self::SHOWN_ROUTES, true)) {
            return;
        }
        if (in_array($route, self::SCRIPT_ROUTES, true)) {
            $event->setResponse(new Response(status: Response::HTTP_FORBIDDEN));

            return;
        }
        if (!self::allows($user, $route)) {
            $this->refuse($event, t('Cette fonction n\'est pas disponible dans la démonstration.'));

            return;
        }
        if (!$request->isMethod('POST') || in_array($route, self::FREE_ROUTES, true)) {
            return;
        }
        $refusal = $this->writeRefusal($request, $user);
        if ($refusal !== null) {
            $this->refuse($event, $refusal);
        }
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        if ($event->isMainRequest() && $request->isMethod('GET') && $response->isOk()
            && str_starts_with($response->headers->get('Content-Type') ?? '', 'text/html')
            && $this->currentUser->authenticated()?->isDemo() === true) {
            $request->getSession()->set(self::LAST_PAGE, $request->getRequestUri());
        }
    }

    /** Signing out of a demonstration account deletes it, with its data. */
    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof User && $user->isDemo()) {
            $this->demo->end($user->id);
        }
    }

    private function writeRefusal(Request $request, User $user): ?TranslatableInterface
    {
        // Size announced, or that of the fields received (a demonstration account sends no file).
        $size = max((int) $request->headers->get('Content-Length', '0'), strlen(http_build_query($request->request->all())));
        if ($size > self::MAX_BODY_BYTES) {
            return t('Ce formulaire est trop volumineux pour la démonstration.');
        }
        if (!$this->demoWriteLimiter->create($user->id->value)->consume()->isAccepted()) {
            return t('Trop d\'enregistrements à la suite dans la démonstration : patientez un peu.');
        }
        if ($this->demo->isFull($user->id)) {
            return t('La démonstration est limitée à %rows% lignes de données : supprimez-en pour en ajouter.', ['%rows%' => $this->demo->maxRows]);
        }

        return null;
    }

    /** Back to the page of the form, which stays as it was; from an address typed or a link, to the dashboard. */
    private function refuse(RequestEvent $event, TranslatableInterface $message): void
    {
        $request = $event->getRequest();
        Flash::add($request, 'error', $message);
        /** @var mixed $page */
        $page = $request->isMethodSafe() ? null : $request->getSession()->get(self::LAST_PAGE);
        $event->setResponse(new RedirectResponse(is_string($page) ? InternalPath::sanitize($page) : $this->urls->generate('app_dashboard'), Response::HTTP_SEE_OTHER));
    }
}
