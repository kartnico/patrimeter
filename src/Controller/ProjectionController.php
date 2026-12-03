<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Application\Calendar;
use Patrimeter\Application\Projection\AssumptionCard;
use Patrimeter\Application\Projection\LongTermProjection;
use Patrimeter\Application\Projection\LongTermView;
use Patrimeter\Application\Projection\ProjectionForm;
use Patrimeter\Domain\Projection\ProjectionAssumptions;
use Patrimeter\Domain\Projection\ProjectionScenario;
use Patrimeter\Domain\Projection\ProjectionStart;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\ProjectionScenarioRepository;
use Patrimeter\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Long-term scenarios: the net worth without the main residence projected with the user's assumptions.
 *
 * - Simulation › Long term only reads: the cards of the sets of assumptions (low, the one shown, high, the other sets
 *   saved), then the results of the one chosen (?hypotheses=<id>, ?jeu=basses|hautes), on the whole width.
 * - Saisie du mois › Scénarios: the sets are created, set with sliders whose results follow without reloading the page
 *   (simulation.js; the assumptions travel in the body of a POST, never in an address), saved and deleted.
 *
 * The owner always comes from CurrentUser; a set of another user is not found.
 */
final class ProjectionController extends AbstractController
{
    public const string ID = '\d{1,9}';
    /** Low and high assumptions of the page: the set shown, its returns ∓ 1.5 point. */
    private const array SHIFTS = ['basses' => -ProjectionAssumptions::SPREAD, 'hautes' => ProjectionAssumptions::SPREAD];

    public function __construct(
        private readonly LongTermProjection $projection,
        private readonly ProjectionScenarioRepository $scenarios,
        private readonly CurrentUser $currentUser,
        private readonly Calendar $calendar,
        private readonly BudgetRepository $budgets,
    ) {}

    #[Route('/simulation/long-terme', name: 'app_projection', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $owner = $this->currentUser->id();
        $start = $this->projection->start($owner);
        $saved = $this->find($request->query->getString('hypotheses'));
        $base = $saved === null ? ProjectionAssumptions::defaults($start->budgetSaving) : $saved->assumptions;
        $variant = $request->query->getString('jeu');
        $shift = self::SHIFTS[$variant] ?? 0;
        $baseView = new LongTermView($this->projection->project($start, $base));
        // A low or high card: its results, the comparison still around the set entered.
        $view = $shift === 0 ? $baseView : new LongTermView($this->projection->project($start, $base->shifted($shift)), $baseView->projection);
        $query = $saved === null ? [] : ['hypotheses' => $saved->id];

        $cards = [
            new AssumptionCard('low', null, $query + ['jeu' => 'basses'], $baseView->low(), $variant === 'basses'),
            new AssumptionCard($saved === null ? 'defaults' : 'saved', $saved?->name, $query, $baseView->projection, $shift === 0),
            new AssumptionCard('high', null, $query + ['jeu' => 'hautes'], $baseView->high(), $variant === 'hautes'),
        ];
        if ($saved !== null) {
            $cards[] = new AssumptionCard('defaults', null, [], $this->projection->project($start), false);
        }
        foreach ($this->scenarios->all($owner) as $set) {
            if ($set->id !== $saved?->id) {
                $cards[] = new AssumptionCard('saved', $set->name, ['hypotheses' => $set->id], $this->projection->project($start, $set->assumptions), false);
            }
        }

        return $this->render('simulation/long_term.html.twig', [
            'view' => $view,
            'cards' => $cards,
            'start' => $start,
            'saved' => $saved,
            'variant' => $shift === 0 ? null : $variant,
            'month' => $this->calendar->currentMonth(),
        ]);
    }

    #[Route('/saisie/scenarios/long-terme/nouveau', name: 'app_projection_new', methods: ['GET'])]
    public function new(): Response
    {
        if ($this->isFull()) {
            return $this->redirectToRoute('app_simulation_scenarios');
        }
        $start = $this->projection->start($this->currentUser->id());

        return $this->renderEditor($start, ProjectionAssumptions::defaults($start->budgetSaving), null, '');
    }

    #[Route('/saisie/scenarios/long-terme/nouveau', name: 'app_projection_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        return $this->store($request, null);
    }

    #[Route('/saisie/scenarios/long-terme/{id}', name: 'app_projection_edit', requirements: ['id' => self::ID], methods: ['GET'])]
    public function edit(int $id): Response
    {
        $saved = $this->scenarios->find($this->currentUser->id(), $id) ?? throw new NotFoundHttpException();

        return $this->renderEditor($this->projection->start($this->currentUser->id()), $saved->assumptions, $saved, $saved->name);
    }

    /** Saves the set opened; "Enregistrer comme nouveau scénario" (comme=nouveau) adds a new one instead. */
    #[Route('/saisie/scenarios/long-terme/{id}', name: 'app_projection_update', requirements: ['id' => self::ID], methods: ['POST'])]
    public function update(Request $request, int $id): Response
    {
        $saved = $this->scenarios->find($this->currentUser->id(), $id) ?? throw new NotFoundHttpException();

        return $this->store($request, $saved);
    }

    /** The editor with the assumptions sent (without JavaScript, "Calculer"). */
    #[Route('/saisie/scenarios/long-terme/apercu', name: 'app_projection_compute', methods: ['POST'])]
    public function compute(Request $request): Response
    {
        $start = $this->projection->start($this->currentUser->id());
        $saved = $this->saved($request);
        $form = ProjectionForm::fromRequest($request, $saved === null ? ProjectionAssumptions::defaults($start->budgetSaving) : $saved->assumptions);

        return $this->renderEditor($start, $form->assumptions, $saved, $form->name, errors: $form->errors);
    }

    /** Results alone, for the editor that updates them as the sliders move. */
    #[Route('/saisie/scenarios/long-terme/resultat', name: 'app_projection_results', methods: ['POST'])]
    public function results(Request $request): Response
    {
        $start = $this->projection->start($this->currentUser->id());
        $saved = $this->saved($request);
        $form = ProjectionForm::fromRequest($request, $saved === null ? ProjectionAssumptions::defaults($start->budgetSaving) : $saved->assumptions);

        return $this->render('simulation/_long_term_results.html.twig', ['view' => new LongTermView($this->projection->project($start, $form->assumptions))]);
    }

    #[Route('/saisie/scenarios/long-terme/{id}/supprimer', name: 'app_projection_delete', requirements: ['id' => self::ID], methods: ['POST'])]
    public function delete(int $id): Response
    {
        $owner = $this->currentUser->id();
        $scenario = $this->scenarios->find($owner, $id) ?? throw new NotFoundHttpException();
        $this->scenarios->delete($owner, $scenario->id);
        $this->addFlash('success', t('Scénario « %name% » supprimé.', ['%name%' => $scenario->name]));

        return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
    }

    /** Creation ($saved null, or "comme=nouveau") or change of a set; back to the list of the scenarios. */
    private function store(Request $request, ?ProjectionScenario $saved): Response
    {
        $owner = $this->currentUser->id();
        $start = $this->projection->start($owner);
        $form = ProjectionForm::fromRequest($request, $saved === null ? ProjectionAssumptions::defaults($start->budgetSaving) : $saved->assumptions);
        $replaced = $request->request->getString('comme') === 'nouveau' ? null : $saved;
        if ($replaced === null && $this->isFull()) {
            $this->addFlash('error', t('Vous avez déjà %count% scénarios à long terme : supprimez-en un pour en ajouter.', ['%count%' => ProjectionScenarioRepository::MAX_SCENARIOS]));

            return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
        }
        $scenario = $form->scenario($replaced->id ?? 0);
        if ($scenario === null) {
            return $this->renderEditor($start, $form->assumptions, $saved, $form->name, Response::HTTP_UNPROCESSABLE_ENTITY, $form->errors);
        }
        if ($replaced === null) {
            $this->scenarios->create($owner, $scenario);
        } else {
            $this->scenarios->update($owner, $scenario);
        }
        $this->addFlash('success', t('Scénario « %name% » enregistré.', ['%name%' => $scenario->name]));

        return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
    }

    private function isFull(): bool
    {
        return $this->scenarios->count($this->currentUser->id()) >= ProjectionScenarioRepository::MAX_SCENARIOS;
    }

    /** Set of the address or of the form ("hypotheses"): another user's, or an unknown one, is not found; empty: none. */
    private function find(string $key): ?ProjectionScenario
    {
        if ($key === '') {
            return null;
        }

        return (preg_match('/\A' . self::ID . '\z/', $key) === 1 ? $this->scenarios->find($this->currentUser->id(), (int) $key) : null)
            ?? throw new NotFoundHttpException();
    }

    /** Set opened by the editor (hidden field "hypotheses"). */
    private function saved(Request $request): ?ProjectionScenario
    {
        return $this->find($request->request->getString('hypotheses'));
    }

    /** @param array<string, \Symfony\Contracts\Translation\TranslatableInterface> $errors */
    private function renderEditor(ProjectionStart $start, ProjectionAssumptions $assumptions, ?ProjectionScenario $saved, string $name, int $status = Response::HTTP_OK, array $errors = []): Response
    {
        return $this->render('simulation/long_term_form.html.twig', [
            'view' => new LongTermView($this->projection->project($start, $assumptions)),
            'start' => $start,
            'saved' => $saved,
            'name' => $name,
            'errors' => $errors,
            'full' => $this->isFull(),
            'max_scenarios' => ProjectionScenarioRepository::MAX_SCENARIOS,
            'month' => $this->calendar->currentMonth(),
            'adults' => $this->budgets->household($this->currentUser->id())->adults ?? [],
        ], new Response(status: $status));
    }
}
