<?php

declare(strict_types=1);

namespace Patrimeter\Controller\Api;

use Patrimeter\Application\Payload\BudgetPayload;
use Patrimeter\Application\PortfolioService;
use Patrimeter\Security\Api\ApiScope;
use Patrimeter\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** REST API: identity of the token, reference data and calculated states, savings goals, budget (read and entered) and challenges (docs/api.md). */
#[Route('/api/v1', name: 'app_api_', stateless: true)]
final class ReportApiController extends AbstractController
{
    public function __construct(
        private readonly PortfolioService $portfolio,
        private readonly CurrentUser $currentUser,
    ) {}

    #[Route('/me', name: 'me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        $user = $this->currentUser->user();

        return $this->json(['id' => $user->id->value, 'email' => $user->email, 'can_write' => in_array(ApiScope::WRITE_ROLE, $user->getRoles(), true)]);
    }

    #[Route('/account-types', name: 'account_types', methods: ['GET'])]
    public function accountTypes(): JsonResponse
    {
        $this->currentUser->id();

        return $this->json(['account_types' => $this->portfolio->accountTypes()]);
    }

    #[Route('/net-worth', name: 'net_worth', methods: ['GET'])]
    public function netWorth(#[MapQueryParameter] ?string $month = null): JsonResponse
    {
        return $this->json($this->portfolio->netWorth($this->currentUser->id(), $month));
    }

    #[Route('/history', name: 'history', methods: ['GET'])]
    public function history(#[MapQueryParameter] ?string $from = null, #[MapQueryParameter] ?string $to = null): JsonResponse
    {
        return $this->json(['months' => $this->portfolio->history($this->currentUser->id(), $from, $to)]);
    }

    #[Route('/goals', name: 'goals', methods: ['GET'])]
    public function goals(#[MapQueryParameter] ?string $month = null): JsonResponse
    {
        return $this->json(['goals' => $this->portfolio->goals($this->currentUser->id(), $month)]);
    }

    #[Route('/challenges', name: 'challenges', methods: ['GET'])]
    public function challenges(): JsonResponse
    {
        return $this->json($this->portfolio->challenges($this->currentUser->id()));
    }

    /** Long-term projection: a saved set of assumptions (?set=<id>), or the starting values. */
    #[Route('/projection', name: 'projection', methods: ['GET'])]
    public function projection(#[MapQueryParameter(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] ?int $set = null): JsonResponse
    {
        return $this->json($this->portfolio->projection($this->currentUser->id(), $set));
    }

    #[Route('/budget', name: 'budget', methods: ['GET'])]
    public function budget(#[MapQueryParameter] ?string $month = null): JsonResponse
    {
        return $this->json($this->portfolio->budget($this->currentUser->id(), $month));
    }

    #[Route('/budget/{month}', name: 'budget_update', requirements: ['month' => '\d{4}-\d{2}'], methods: ['PATCH'])]
    public function updateBudget(#[MapRequestPayload] BudgetPayload $payload, string $month): JsonResponse
    {
        return $this->json($this->portfolio->updateBudget($this->currentUser->id(), $month, $payload));
    }

    #[Route('/budget/{month}', name: 'budget_delete', requirements: ['month' => '\d{4}-\d{2}'], methods: ['DELETE'])]
    public function deleteBudget(string $month): Response
    {
        $this->portfolio->deleteBudget($this->currentUser->id(), $month);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/properties', name: 'properties', methods: ['GET'])]
    public function properties(#[MapQueryParameter] ?string $month = null): JsonResponse
    {
        return $this->json(['properties' => $this->portfolio->propertyList($this->currentUser->id(), $month)]);
    }
}
