<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Application\Simulation\CreditForm;
use Patrimeter\Application\Simulation\IncomeSimulation;
use Patrimeter\Domain\Simulation\CreditExample;
use Patrimeter\Domain\Simulation\CreditResult;
use Patrimeter\Domain\Simulation\CreditScenario;
use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Infrastructure\Persistence\CreditScenarioRepository;
use Patrimeter\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Simulation › Crédit: what a purchase on credit would cost, what it would leave in the budget of the month and what
 * it would do to the net worth. Three examples sized on the household's income (?exemple=…), the purchases the user
 * kept under a name (?scenario=<id>), and the one typed, computed by POST so that its amounts stay out of the
 * addresses.
 */
final class CreditController extends AbstractController
{
    private const string ID = '[1-9][0-9]{0,9}';

    public function __construct(
        private readonly IncomeSimulation $simulation,
        private readonly CreditScenarioRepository $scenarios,
        private readonly CurrentUser $currentUser,
    ) {}

    #[Route('/simulation/credit', name: 'app_credit', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $situation = $this->simulation->situation($this->currentUser->id());
        if ($situation === null) {
            return $this->render('simulation/empty.html.twig', ['current' => 'credit']);
        }
        $saved = $this->find($request->query->getString('scenario'));
        if ($saved !== null) {
            return $this->renderPage($situation, null, CreditForm::of($saved->purchase, $request->getLocale(), $saved->name), $saved);
        }
        $example = CreditExample::tryFrom($request->query->getString('exemple')) ?? CreditExample::House;

        return $this->renderPage($situation, $example, CreditForm::of($example->purchase($situation), $request->getLocale()));
    }

    /** "Calculer": the purchase typed, the scenario opened (hidden field "scenario") staying open. */
    #[Route('/simulation/credit', name: 'app_credit_compute', methods: ['POST'])]
    public function compute(Request $request): Response
    {
        $situation = $this->simulation->situation($this->currentUser->id());
        if ($situation === null) {
            return $this->redirectToRoute('app_credit', status: Response::HTTP_SEE_OTHER);
        }
        $form = CreditForm::fromRequest($request);

        return $this->renderPage($situation, null, $form, $this->find($request->request->getString('scenario')), $form->purchase === null ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    #[Route('/simulation/credit/enregistrer', name: 'app_credit_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        return $this->store($request, null);
    }

    #[Route('/simulation/credit/{id}', name: 'app_credit_update', requirements: ['id' => self::ID], methods: ['POST'])]
    public function update(Request $request, int $id): Response
    {
        return $this->store($request, $this->scenarios->find($this->currentUser->id(), $id) ?? throw new NotFoundHttpException());
    }

    #[Route('/simulation/credit/{id}/supprimer', name: 'app_credit_delete', requirements: ['id' => self::ID], methods: ['POST'])]
    public function delete(int $id): Response
    {
        $owner = $this->currentUser->id();
        $scenario = $this->scenarios->find($owner, $id) ?? throw new NotFoundHttpException();
        $this->scenarios->delete($owner, $scenario->id);
        $this->addFlash('success', t('Scénario « %name% » supprimé.', ['%name%' => $scenario->name]));

        return $this->redirectToRoute('app_credit', status: Response::HTTP_SEE_OTHER);
    }

    /** A new scenario ($saved null), or the change of one; then the page shows it. */
    private function store(Request $request, ?CreditScenario $saved): Response
    {
        $owner = $this->currentUser->id();
        $situation = $this->simulation->situation($owner);
        if ($situation === null) {
            return $this->redirectToRoute('app_credit', status: Response::HTTP_SEE_OTHER);
        }
        if ($saved === null && $this->isFull()) {
            $this->addFlash('error', t('Vous avez déjà %count% scénarios de crédit : supprimez-en un pour en ajouter.', ['%count%' => CreditScenarioRepository::MAX_SCENARIOS]));

            return $this->redirectToRoute('app_credit', status: Response::HTTP_SEE_OTHER);
        }
        $form = CreditForm::fromRequest($request)->withNameChecked();
        $scenario = $form->scenario($saved->id ?? 0);
        if ($scenario === null) {
            return $this->renderPage($situation, null, $form, $saved, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($saved === null) {
            $id = $this->scenarios->create($owner, $scenario);
        } else {
            $this->scenarios->update($owner, $scenario);
            $id = $scenario->id;
        }
        $this->addFlash('success', t('Scénario « %name% » enregistré.', ['%name%' => $scenario->name]));

        return $this->redirect($this->generateUrl('app_credit', ['scenario' => $id]) . '#credit', Response::HTTP_SEE_OTHER);
    }

    /** Scenario of the address or of the form: another user's, or an unknown one, is not found; empty: none. */
    private function find(string $key): ?CreditScenario
    {
        if ($key === '') {
            return null;
        }

        return (preg_match('/\A' . self::ID . '\z/', $key) === 1 ? $this->scenarios->find($this->currentUser->id(), (int) $key) : null)
            ?? throw new NotFoundHttpException();
    }

    private function isFull(): bool
    {
        return $this->scenarios->count($this->currentUser->id()) >= CreditScenarioRepository::MAX_SCENARIOS;
    }

    private function renderPage(HouseholdSituation $situation, ?CreditExample $selected, CreditForm $form, ?CreditScenario $saved = null, int $status = Response::HTTP_OK): Response
    {
        $examples = [];
        foreach (CreditExample::cases() as $example) {
            $examples[] = ['example' => $example, 'result' => new CreditResult($example->purchase($situation), $situation)];
        }
        $kept = [];
        foreach ($this->scenarios->all($this->currentUser->id()) as $scenario) {
            $kept[] = ['scenario' => $scenario, 'result' => new CreditResult($scenario->purchase, $situation)];
        }

        return $this->render('simulation/credit.html.twig', [
            'situation' => $situation,
            'examples' => $examples,
            'kept' => $kept,
            'selected' => $selected,
            'saved' => $saved,
            'full' => count($kept) >= CreditScenarioRepository::MAX_SCENARIOS,
            'max_scenarios' => CreditScenarioRepository::MAX_SCENARIOS,
            'form' => $form,
            'result' => $form->purchase === null ? null : new CreditResult($form->purchase, $situation),
        ], new Response(status: $status));
    }
}
