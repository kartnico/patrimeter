<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Application\Simulation\IncomeSimulation;
use Patrimeter\Application\Simulation\ScenarioForm;
use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomeLossSimulator;
use Patrimeter\Domain\Simulation\ScenarioPreset;
use Patrimeter\Infrastructure\Persistence\SimulationScenarioRepository;
use Patrimeter\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Simulation page: what an income loss would do to the household, from its budget and wealth of this month. The
 * scenario shown is a ready-made one, one of the user's, or a new one; its settings travel in the address (GET), so
 * that the page works without JavaScript and can be reloaded; simulation.js asks for the results alone while the
 * sliders move. Saving and deleting a scenario are the only writes. The owner always comes from CurrentUser; a
 * scenario of another user is not found (404).
 */
final class SimulationController extends AbstractController
{
    private const string ID = '\d{1,9}';
    /** Value of the "scenario" parameter for a scenario not saved yet. */
    private const string NEW = 'nouveau';

    public function __construct(
        private readonly IncomeSimulation $simulation,
        private readonly CurrentUser $currentUser,
    ) {}

    /**
     * The page of a scenario: the address only chooses it (?scenario=…), its settings come from the scenario itself.
     * Settings written in the address, as the 3.10.0 page did, are not read: amounts derived from the incomes never
     * travel in an address (access logs, history).
     */
    #[Route('/simulation', name: 'app_simulation', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $situation = $this->simulation->situation($this->currentUser->id());
        if ($situation === null) {
            return $this->render('simulation/empty.html.twig');
        }
        [$key, $base] = $this->selected($request->query->getString('scenario'), $situation);

        return $this->renderPage($situation, $key, $base, ScenarioForm::read([], $situation, $base));
    }

    /** The page computed for the settings of the form, sent without JavaScript (Simulate) or on a change of adult. */
    #[Route('/simulation', name: 'app_simulation_compute', methods: ['POST'])]
    public function compute(Request $request): Response
    {
        $situation = $this->simulation->situation($this->currentUser->id());
        if ($situation === null) {
            return $this->redirectToRoute('app_simulation', status: Response::HTTP_SEE_OTHER);
        }
        [$key, $base] = $this->selected($request->request->getString('scenario'), $situation);

        return $this->renderPage($situation, $key, $base, ScenarioForm::read($request->request->all(), $situation, $base));
    }

    /** The results alone, for the sliders (simulation.js): same settings as the page, without the layout. */
    #[Route('/simulation/resultat', name: 'app_simulation_results', methods: ['POST'])]
    public function results(Request $request): Response
    {
        $situation = $this->simulation->situation($this->currentUser->id());
        if ($situation === null) {
            // The budget is gone meanwhile: the page says where to start (simulation.js follows the redirection).
            return $this->redirectToRoute('app_simulation', status: Response::HTTP_SEE_OTHER);
        }
        [, $base] = $this->selected($request->request->getString('scenario'), $situation);
        $form = ScenarioForm::read($request->request->all(), $situation, $base);

        return $this->render('simulation/_results.html.twig', [
            'result' => IncomeLossSimulator::simulate($situation, $form->scenario),
        ]);
    }

    #[Route('/simulation/scenarios', name: 'app_simulation_scenario_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $owner = $this->currentUser->id();
        $situation = $this->simulation->situation($owner);
        if ($situation === null) {
            return $this->redirectToRoute('app_simulation', status: Response::HTTP_SEE_OTHER);
        }
        if ($this->simulation->isFull($owner)) {
            $this->addFlash('error', t('Vous avez déjà %count% scénarios : supprimez-en un pour en ajouter.', ['%count%' => SimulationScenarioRepository::MAX_SCENARIOS]));

            return $this->redirectToRoute('app_simulation', status: Response::HTTP_SEE_OTHER);
        }
        $form = ScenarioForm::read($request->request->all(), $situation, $this->simulation->blank($situation)->withId(0), named: true);
        if (!$form->isValid()) {
            return $this->renderPage($situation, self::NEW, $form->scenario, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $id = $this->simulation->create($owner, $form->scenario);
        $this->addFlash('success', t('Scénario « %name% » enregistré.', ['%name%' => $form->scenario->name]));

        return $this->redirectToRoute('app_simulation', ['scenario' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/simulation/scenarios/{id}', name: 'app_simulation_scenario_update', requirements: ['id' => self::ID], methods: ['POST'])]
    public function update(Request $request, int $id): Response
    {
        $owner = $this->currentUser->id();
        $saved = $this->simulation->find($owner, $id) ?? throw new NotFoundHttpException();
        $situation = $this->simulation->situation($owner);
        if ($situation === null) {
            return $this->redirectToRoute('app_simulation', status: Response::HTTP_SEE_OTHER);
        }
        $form = ScenarioForm::read($request->request->all(), $situation, $saved, named: true);
        if (!$form->isValid()) {
            return $this->renderPage($situation, (string) $id, $saved, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->simulation->update($owner, $form->scenario);
        $this->addFlash('success', t('Scénario « %name% » enregistré.', ['%name%' => $form->scenario->name]));

        return $this->redirectToRoute('app_simulation', ['scenario' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/simulation/scenarios/{id}/supprimer', name: 'app_simulation_scenario_delete', requirements: ['id' => self::ID], methods: ['POST'])]
    public function delete(int $id): Response
    {
        $owner = $this->currentUser->id();
        $saved = $this->simulation->find($owner, $id) ?? throw new NotFoundHttpException();
        $this->simulation->delete($owner, $id);
        $this->addFlash('success', t('Scénario « %name% » supprimé.', ['%name%' => $saved->name]));

        return $this->redirectToRoute('app_simulation', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * Scenario asked for by its key (address or form): a ready-made one (default: the first), one of the user's (404
     * if unknown), or a new one.
     *
     * @return array{string, IncomeLossScenario} its key and its saved settings
     */
    private function selected(string $key, HouseholdSituation $situation): array
    {
        $preset = ScenarioPreset::tryFrom($key);
        if ($preset !== null) {
            return [$key, $preset->scenario($situation)];
        }
        if ($key === self::NEW) {
            return [$key, $this->simulation->blank($situation)];
        }
        if (preg_match('/\A' . self::ID . '\z/', $key) === 1) {
            $saved = $this->simulation->find($this->currentUser->id(), (int) $key) ?? throw new NotFoundHttpException();
            // A scenario about an adult who left the household is shown on the main earner, until saved again.
            return [$key, $situation->hasAdult($saved->adult) ? $saved : new IncomeLossScenario($saved->id, $saved->name, $situation->mainEarner(), $saved->periods, $saved->afterCents, $saved->pauseSavings, $saved->wantsCutPercent)];
        }

        return [ScenarioPreset::ReducedYear->value, ScenarioPreset::ReducedYear->scenario($situation)];
    }

    private function renderPage(HouseholdSituation $situation, string $key, IncomeLossScenario $base, ScenarioForm $form, int $status = Response::HTTP_OK): Response
    {
        $owner = $this->currentUser->id();
        $scenario = $form->scenario;

        return $this->render('simulation/index.html.twig', [
            'situation' => $situation,
            'cards' => $this->simulation->cards($owner, $situation),
            'selected_key' => $key,
            'saved' => $base->id > 0 ? $base : null,
            'preset' => ScenarioPreset::tryFrom($key),
            'is_new' => $key === self::NEW,
            'modified' => !$scenario->sameSettingsAs($base),
            'form' => $form,
            'fields' => ScenarioForm::fields($scenario),
            'slider_max' => ScenarioForm::sliderMax($situation, $scenario),
            'result' => IncomeLossSimulator::simulate($situation, $scenario),
            'full' => $this->simulation->isFull($owner),
            'max_scenarios' => SimulationScenarioRepository::MAX_SCENARIOS,
        ], new Response(status: $status));
    }
}
