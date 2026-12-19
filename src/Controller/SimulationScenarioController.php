<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Application\Calendar;
use Patrimeter\Application\Simulation\IncomeSimulation;
use Patrimeter\Application\Simulation\ScenarioForm;
use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomeLossSimulator;
use Patrimeter\Domain\Simulation\ScenarioPreset;
use Patrimeter\Infrastructure\Persistence\CreditScenarioRepository;
use Patrimeter\Infrastructure\Persistence\ProjectionScenarioRepository;
use Patrimeter\Infrastructure\Persistence\SimulationScenarioRepository;
use Patrimeter\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Monthly entry > Scenarios: the user's own scenarios of the Simulation page, listed as the savings goals are, then
 * added, changed and deleted. The editor shows the results beside the settings. The settings always travel in the
 * body of a POST, never in an address (access logs, history): without JavaScript, "Simuler" sends them; with it,
 * simulation.js asks for the results alone while the sliders move. The owner always comes from CurrentUser; a
 * scenario of another user is not found (404).
 */
final class SimulationScenarioController extends AbstractController
{
    public const string ID = '\d{1,9}';
    /** Value of the "scenario" field for a scenario not saved yet. */
    private const string NEW = 'nouveau';

    public function __construct(
        private readonly IncomeSimulation $simulation,
        private readonly CurrentUser $currentUser,
        private readonly Calendar $calendar,
        private readonly ProjectionScenarioRepository $projections,
        private readonly CreditScenarioRepository $credits,
    ) {}

    /**
     * "+ Nouveau scénario": which kind? A hard knock (an income that falls, over 36 months), the long term (the net
     * worth over 10 to 40 years) or a credit (a purchase and its payments). A kind already full, or one that needs the
     * budget without it, is not offered.
     */
    #[Route('/saisie/scenarios/choix', name: 'app_simulation_scenario_kind', methods: ['GET'])]
    public function kind(): Response
    {
        $owner = $this->currentUser->id();
        $situation = $this->simulation->situation($owner);

        return $this->render('simulation/kind.html.twig', [
            'month' => $this->calendar->currentMonth(),
            'hard_knock' => $situation !== null && !$this->simulation->isFull($owner),
            'long_term' => $this->projections->count($owner) < ProjectionScenarioRepository::MAX_SCENARIOS,
            'credit' => $situation !== null && $this->credits->count($owner) < CreditScenarioRepository::MAX_SCENARIOS,
        ]);
    }

    /** The user's scenarios, each with its outcome, the button to add one and the ready-made ones to start from. */
    #[Route('/saisie/scenarios', name: 'app_simulation_scenarios', methods: ['GET'])]
    public function entry(): Response
    {
        $owner = $this->currentUser->id();
        $situation = $this->simulation->situation($owner);

        return $this->render('simulation/entry.html.twig', [
            'month' => $this->calendar->currentMonth(),
            'situation' => $situation,
            'cards' => $situation === null ? [] : $this->simulation->savedCards($owner, $situation),
            'presets' => $situation === null ? [] : $this->simulation->presetCards($situation),
            'full' => $this->simulation->isFull($owner),
            'max' => SimulationScenarioRepository::MAX_SCENARIOS,
            'projections' => $this->projections->all($owner),
            'projections_max' => ProjectionScenarioRepository::MAX_SCENARIOS,
            'credits' => $this->credits->all($owner),
            'credits_max' => CreditScenarioRepository::MAX_SCENARIOS,
        ]);
    }

    /** A new scenario, from a ready-made one (?modele=…, by default the first). */
    #[Route('/saisie/scenarios/nouveau', name: 'app_simulation_scenario_new', methods: ['GET'])]
    public function new(Request $request): Response
    {
        $owner = $this->currentUser->id();
        $situation = $this->simulation->situation($owner);
        if ($situation === null || $this->simulation->isFull($owner)) {
            return $this->redirectToRoute('app_simulation_scenarios');
        }
        $preset = ScenarioPreset::tryFrom($request->query->getString('modele')) ?? ScenarioPreset::ReducedYear;
        $base = $preset->scenario($situation);

        return $this->renderEditor($situation, null, $base, ScenarioForm::read([], $situation, $base));
    }

    #[Route('/saisie/scenarios/nouveau', name: 'app_simulation_scenario_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $owner = $this->currentUser->id();
        $situation = $this->simulation->situation($owner);
        if ($situation === null) {
            return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
        }
        if ($this->simulation->isFull($owner)) {
            $this->addFlash('error', t('Vous avez déjà %count% scénarios : supprimez-en un pour en ajouter.', ['%count%' => SimulationScenarioRepository::MAX_SCENARIOS]));

            return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
        }
        $form = ScenarioForm::read($request->request->all(), $situation, $this->simulation->blank($situation), named: true);
        if (!$form->isValid()) {
            return $this->renderEditor($situation, null, $form->scenario, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->simulation->create($owner, $form->scenario);
        $this->addFlash('success', t('Scénario « %name% » enregistré.', ['%name%' => $form->scenario->name]));

        return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/saisie/scenarios/{id}', name: 'app_simulation_scenario_edit', requirements: ['id' => self::ID], methods: ['GET'])]
    public function edit(int $id): Response
    {
        $owner = $this->currentUser->id();
        $this->simulation->find($owner, $id) ?? throw new NotFoundHttpException();
        $situation = $this->simulation->situation($owner);
        if ($situation === null) {
            // Without a budget, nothing to simulate: the list says where to start.
            return $this->redirectToRoute('app_simulation_scenarios');
        }
        $saved = $this->simulation->saved($owner, $id, $situation) ?? throw new NotFoundHttpException();

        return $this->renderEditor($situation, $saved, $saved, ScenarioForm::read([], $situation, $saved));
    }

    #[Route('/saisie/scenarios/{id}', name: 'app_simulation_scenario_update', requirements: ['id' => self::ID], methods: ['POST'])]
    public function update(Request $request, int $id): Response
    {
        $owner = $this->currentUser->id();
        $this->simulation->find($owner, $id) ?? throw new NotFoundHttpException();
        $situation = $this->simulation->situation($owner);
        if ($situation === null) {
            return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
        }
        $saved = $this->simulation->saved($owner, $id, $situation) ?? throw new NotFoundHttpException();
        $form = ScenarioForm::read($request->request->all(), $situation, $saved, named: true);
        if (!$form->isValid()) {
            return $this->renderEditor($situation, $saved, $saved, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->simulation->update($owner, $form->scenario);
        $this->addFlash('success', t('Scénario « %name% » enregistré.', ['%name%' => $form->scenario->name]));

        return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/saisie/scenarios/{id}/supprimer', name: 'app_simulation_scenario_delete', requirements: ['id' => self::ID], methods: ['POST'])]
    public function delete(int $id): Response
    {
        $owner = $this->currentUser->id();
        $saved = $this->simulation->find($owner, $id) ?? throw new NotFoundHttpException();
        $this->simulation->delete($owner, $id);
        $this->addFlash('success', t('Scénario « %name% » supprimé.', ['%name%' => $saved->name]));

        return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
    }

    /** The editor computed for the settings of the form, sent without JavaScript (Simuler) or on a change of adult. */
    #[Route('/saisie/scenarios/apercu', name: 'app_simulation_compute', methods: ['POST'])]
    public function compute(Request $request): Response
    {
        $owner = $this->currentUser->id();
        $situation = $this->simulation->situation($owner);
        if ($situation === null) {
            return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
        }
        $saved = $this->saved($request->request->getString('scenario'), $situation);
        $base = $saved ?? $this->simulation->blank($situation);

        return $this->renderEditor($situation, $saved, $base, ScenarioForm::read($request->request->all(), $situation, $base));
    }

    /** The results alone, for the sliders (simulation.js): same settings as the editor, without the layout. */
    #[Route('/saisie/scenarios/resultat', name: 'app_simulation_results', methods: ['POST'])]
    public function results(Request $request): Response
    {
        $situation = $this->simulation->situation($this->currentUser->id());
        if ($situation === null) {
            // The budget is gone meanwhile: the list says where to start (simulation.js follows the redirection).
            return $this->redirectToRoute('app_simulation_scenarios', status: Response::HTTP_SEE_OTHER);
        }
        $base = $this->saved($request->request->getString('scenario'), $situation) ?? $this->simulation->blank($situation);
        $form = ScenarioForm::read($request->request->all(), $situation, $base);

        return $this->render('simulation/_results.html.twig', [
            'result' => IncomeLossSimulator::simulate($situation, $form->scenario),
        ]);
    }

    /** Saved scenario named by the form ("nouveau" for one not saved yet: null), 404 if not the user's. */
    private function saved(string $key, HouseholdSituation $situation): ?IncomeLossScenario
    {
        if (preg_match('/\A' . self::ID . '\z/', $key) !== 1) {
            return null;
        }

        return $this->simulation->saved($this->currentUser->id(), (int) $key, $situation) ?? throw new NotFoundHttpException();
    }

    /** @param ?IncomeLossScenario $saved the scenario changed, null for a new one */
    private function renderEditor(HouseholdSituation $situation, ?IncomeLossScenario $saved, IncomeLossScenario $base, ScenarioForm $form, int $status = Response::HTTP_OK): Response
    {
        $owner = $this->currentUser->id();
        $scenario = $form->scenario;

        return $this->render('simulation/form.html.twig', [
            'situation' => $situation,
            'saved' => $saved,
            'scenario_key' => $saved === null ? self::NEW : (string) $saved->id,
            'modified' => $saved !== null && !$scenario->sameSettingsAs($base),
            'form' => $form,
            'fields' => ScenarioForm::fields($scenario),
            'slider_max' => ScenarioForm::sliderMax($situation, $scenario),
            'result' => IncomeLossSimulator::simulate($situation, $scenario),
            'full' => $this->simulation->isFull($owner),
            'max_scenarios' => SimulationScenarioRepository::MAX_SCENARIOS,
        ], new Response(status: $status));
    }
}
