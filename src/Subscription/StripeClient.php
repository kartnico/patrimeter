<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Stripe's API (https://docs.stripe.com/api), with the administrator's key. No card number ever goes through here. */
final class StripeClient
{
    private const string API = 'https://api.stripe.com/v1/';
    /** Version of the API these calls are written for, whatever the account's own. */
    private const string VERSION = '2026-12-16.endive';
    private const float TIMEOUT_SECONDS = 15.0;
    private const float MAX_SECONDS = 30.0;

    public function __construct(
        #[Autowire(service: 'patrimeter.stripe_http_client')]
        private readonly HttpClientInterface $http,
        private readonly SubscriptionMode $mode,
    ) {}

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws StripeFailure
     */
    public function request(string $method, string $path, array $parameters = []): Fields
    {
        try {
            $response = $this->http->request($method, self::API . $path, [
                'auth_bearer' => $this->mode->stripeKey(),
                'headers' => ['Stripe-Version' => self::VERSION],
                $method === 'POST' ? 'body' : 'query' => $parameters,
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::MAX_SECONDS,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            $answer = new Fields($response->toArray(false));
        } catch (ExceptionInterface $error) {
            throw new StripeFailure('Stripe did not answer: ' . $error->getMessage(), previous: $error);
        }
        if ($status !== 200) {
            throw new StripeFailure($answer->object('error')?->text('message') ?? "HTTP $status", $status);
        }

        return $answer;
    }
}
