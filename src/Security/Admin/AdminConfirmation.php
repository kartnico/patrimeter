<?php

declare(strict_types=1);

namespace Patrimeter\Security\Admin;

use Patrimeter\Security\RetryDelay;
use Patrimeter\Security\Throttle\ClientNetwork;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Code of the admin's authenticator app asked again before a sensitive change (actions on the users, key of the Stripe
 * account that receives the payments): a session left open is not enough. Attempts are limited per address and per admin.
 */
final class AdminConfirmation
{
    public function __construct(
        private readonly AdminAccounts $accounts,
        private readonly RateLimiterFactoryInterface $adminUnlockLimiter,
    ) {}

    /** @return int|null null: right code, now spent; 0: wrong or already used; otherwise too many attempts, seconds to wait */
    public function refusal(Request $request, AdminUser $admin, #[\SensitiveParameter] string $code): ?int
    {
        $limiters = [$this->adminUnlockLimiter->create('ip:' . ClientNetwork::of($request)), $this->adminUnlockLimiter->create('admin:' . $admin->uuid)];
        foreach (array_map(static fn(LimiterInterface $limiter): RateLimit => $limiter->consume(), $limiters) as $limit) {
            if (!$limit->isAccepted()) {
                return RetryDelay::seconds($limit);
            }
        }
        if (!$this->accounts->verifyLoginCode($admin, $code)) {
            return 0;
        }
        foreach ($limiters as $limiter) {
            $limiter->reset();
        }

        return null;
    }
}
