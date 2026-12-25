<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Support;

use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Simulated Stripe (no network call in tests): payment pages, subscriptions and customer portal. */
final class FakeStripe
{
    /** Written in two parts: the searches for secrets would take them for real keys. */
    public const string TEST_KEY = 'rk_test' . '_0123456789abcdef';
    public const string LIVE_KEY = 'rk_live' . '_0123456789abcdef';

    /** @var list<array{method: string, path: string, parameters: array<mixed>, headers: list<string>}> */
    public array $requests = [];

    /** @var array<string, array<string, mixed>> payment pages by identifier */
    public array $checkouts = [];

    /** @var array<string, array<string, mixed>> subscriptions by identifier */
    public array $subscriptions = [];

    /** Stripe cannot be reached. */
    public bool $down = false;

    /** Settings of the customer portal: saved once by the administrator, and whether users may cancel there. */
    public bool $portalSaved = true;
    public bool $portalCancels = true;

    /** @var list<string> customers deleted by the administrator */
    public array $deleted = [];

    /** @var list<string> requests that Stripe fails to serve: "METHOD path" */
    public array $failing = [];

    /** @var \Closure(string): void|null what happens on the instance while Stripe answers this path */
    public ?\Closure $meanwhile = null;

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $path = substr((string) parse_url($url, PHP_URL_PATH), strlen('/v1/'));
        parse_str($method === 'POST' && is_string($options['body'] ?? null) ? $options['body'] : (string) parse_url($url, PHP_URL_QUERY), $parameters);
        $headers = array_values(array_filter(is_array($options['headers'] ?? null) ? $options['headers'] : [], is_string(...)));
        $this->requests[] = ['method' => $method, 'path' => $path, 'parameters' => $parameters, 'headers' => $headers];
        if ($this->down) {
            throw new TransportException('Could not resolve host: api.stripe.com');
        }
        if ($this->meanwhile !== null) {
            ($this->meanwhile)($path);
        }
        $customer = is_string($parameters['customer'] ?? null) ? $parameters['customer'] : null;
        if (in_array("$method $path", $this->failing, true)) {
            return self::error(500, 'Something went wrong on Stripe\'s end.');
        }

        return match (true) {
            !in_array('Authorization: Bearer ' . self::TEST_KEY, $headers, true) && !in_array('Authorization: Bearer ' . self::LIVE_KEY, $headers, true) => self::error(401, 'Invalid API Key provided'),
            $customer !== null && in_array($customer, $this->deleted, true) => self::error(400, "No such customer: '$customer'", 'resource_missing'),
            $method === 'POST' && $path === 'checkout/sessions' => $this->openCheckout(),
            $method === 'POST' && $path === 'billing_portal/sessions' => $this->portal(is_array($parameters['flow_data'] ?? null) ? $parameters['flow_data'] : []),
            $path === 'billing_portal/configurations' => self::json(['object' => 'list', 'data' => $this->portalSaved ? [['features' => ['subscription_cancel' => ['enabled' => $this->portalCancels]]]] : []]),
            preg_match('~\Acheckout/sessions/(\w+)(/expire)?\z~', $path, $match) === 1 => $this->checkout($match[1], isset($match[2])),
            preg_match('~\Asubscriptions/(\w+)\z~', $path, $match) === 1 => $this->subscription($match[1], $method === 'DELETE'),
            default => self::json(['object' => 'list', 'data' => []]),
        };
    }

    /** The user pays on the page opened last: a subscription starts, in this state, until this date. */
    public function pay(string $status = 'active', string $until = '2026-12-15T12:00:00Z'): string
    {
        $checkout = (string) array_key_last($this->checkouts);
        $id = 'sub_' . (count($this->subscriptions) + 1);
        $this->subscriptions[$id] = [
            'id' => $id, 'customer' => 'cus_1', 'status' => $status, 'cancel_at_period_end' => false, 'cancel_at' => null, 'ended_at' => null,
            'items' => ['data' => [['current_period_end' => (new \DateTimeImmutable($until))->getTimestamp(), 'price' => ['unit_amount' => 300, 'recurring' => ['interval' => 'month']]]]],
        ];
        $this->checkouts[$checkout] = ['status' => 'complete', 'subscription' => $id] + $this->checkouts[$checkout];

        return $id;
    }

    /** @return list<string> "METHOD path" of the requests received since the last call */
    public function calls(): array
    {
        $calls = array_map(static fn(array $request): string => $request['method'] . ' ' . $request['path'], $this->requests);
        $this->requests = [];

        return $calls;
    }

    /** Activation key for this domain, signed as the site of Patrimeter does, with the key of the tests (services.yaml). */
    public static function activationKey(string $domain): string
    {
        $encode = static fn(string $bytes): string => sodium_bin2base64($bytes, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $text = 'PMT1.' . $encode(json_encode(['domain' => $domain, 'serial' => '0123456789', 'issued' => '2026-12-23'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $secret = sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair(str_repeat("\x01", SODIUM_CRYPTO_SIGN_SEEDBYTES)));

        return $text . '.' . $encode(sodium_crypto_sign_detached($text, $secret));
    }

    private function openCheckout(): ResponseInterface
    {
        $id = 'cs_test_' . (count($this->checkouts) + 1);
        $this->checkouts[$id] = ['id' => $id, 'status' => 'open', 'subscription' => null, 'url' => "https://checkout.stripe.com/c/pay/$id"];

        return self::json($this->checkouts[$id]);
    }

    private function checkout(string $id, bool $expire): ResponseInterface
    {
        $checkout = $this->checkouts[$id] ?? null;
        if ($checkout === null) {
            return self::error(404, "No such checkout.session: '$id'", 'resource_missing');
        }
        if ($expire) {
            if ($checkout['status'] !== 'open') {
                return self::error(400, 'Only Checkout Sessions with a status in ["open"] can be expired.');
            }
            $checkout = $this->checkouts[$id] = ['status' => 'expired'] + $checkout;
        }

        return self::json(['subscription' => is_string($checkout['subscription']) ? $this->subscriptions[$checkout['subscription']] : null] + $checkout);
    }

    /** @param array<mixed> $flow page of the portal asked for; none: its home page */
    private function portal(array $flow): ResponseInterface
    {
        $page = is_string($flow['type'] ?? null) ? $flow['type'] : 'home';

        return match (true) {
            !$this->portalSaved => self::error(400, 'No configuration provided and your test mode default configuration has not been created.'),
            $page === 'subscription_cancel' && !$this->portalCancels => self::error(400, 'The subscription cancellation feature in the portal configuration is disabled.'),
            default => self::json(['id' => 'bps_1', 'url' => "https://billing.stripe.com/p/session/$page"]),
        };
    }

    private function subscription(string $id, bool $cancel): ResponseInterface
    {
        if (!isset($this->subscriptions[$id]) || ($cancel && $this->subscriptions[$id]['status'] === 'canceled')) {
            return self::error(404, "No such subscription: '$id'", 'resource_missing');
        }
        if ($cancel) {
            $this->subscriptions[$id] = ['status' => 'canceled', 'ended_at' => (new \DateTimeImmutable('2026-11-15T11:00:00Z'))->getTimestamp()] + $this->subscriptions[$id];
        }

        return self::json($this->subscriptions[$id]);
    }

    /** @param array<string, mixed> $body */
    private static function json(array $body, int $status = 200): ResponseInterface
    {
        return new MockResponse(json_encode($body, JSON_THROW_ON_ERROR), ['http_code' => $status]);
    }

    private static function error(int $status, string $message, ?string $code = null): ResponseInterface
    {
        return self::json(['error' => ['type' => 'invalid_request_error', 'message' => $message, 'code' => $code]], $status);
    }
}
