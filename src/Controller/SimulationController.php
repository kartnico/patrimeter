<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Application\Simulation\IncomeSimulation;
use Patrimeter\Domain\Simulation\IncomeLossSimulator;
use Patrimeter\Domain\Simulation\ScenarioPreset;
use Patrimeter\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Simulation page: what an income loss would do to the household, from its budget and wealth of this month. The
 * scenarios (ready-made ones, then the user's own) are cards; the address chooses the one whose results are shown
 * (?scenario=…). The page only reads: scenarios are added, changed and deleted in the monthly entry
 * (SimulationScenarioController). The owner always comes from CurrentUser; a scenario of another user is not found.
 */
final class SimulationController extends AbstractController
{
    public function __construct(
        private readonly IncomeSimulation $simulation,
        private readonly CurrentUser $currentUser,
    ) {}

    #[Route('/simulation', name: 'app_simulation', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $owner = $this->currentUser->id();
        $situation = $this->simulation->situation($owner);
        if ($situation === null) {
            return $this->render('simulation/empty.html.twig');
        }
        $key = $request->query->getString('scenario');
        $scenario = ScenarioPreset::tryFrom($key)?->scenario($situation);
        if ($scenario === null && preg_match('/\A' . SimulationScenarioController::ID . '\z/', $key) === 1) {
            $scenario = $this->simulation->saved($owner, (int) $key, $situation) ?? throw new NotFoundHttpException();
        }
        if ($scenario === null) {
            // No scenario asked for, or an unknown key: the first ready-made one.
            $key = ScenarioPreset::ReducedYear->value;
            $scenario = ScenarioPreset::ReducedYear->scenario($situation);
        }

        return $this->render('simulation/index.html.twig', [
            'situation' => $situation,
            'cards' => $this->simulation->cards($owner, $situation),
            'selected_key' => $key,
            'result' => IncomeLossSimulator::simulate($situation, $scenario),
        ]);
    }
}
