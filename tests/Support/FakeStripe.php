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

    /** @var list<array<string, mixed>> settings of the customer portal: at first, those that Stripe makes by itself */
    public array $portals = [['id' => 'bpc_default', 'is_default' => true, 'features' => ['subscription_cancel' => ['enabled' => 'true'], 'subscription_pause' => ['enabled' => 'true']], 'metadata' => []]];

    /** Account where Stripe collects in its own name (Managed Payments) unless a payment page says otherwise. */
    public bool $managedByDefault = false;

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
            $method === 'POST' && $path === 'checkout/sessions' => $this->openCheckout($parameters),
            $method === 'POST' && $path === 'billing_portal/sessions' => $this->portal($parameters),
            $method === 'POST' && $path === 'billing_portal/configurations' => $this->savePortal($parameters),
            $path === 'billing_portal/configurations' => self::json(['object' => 'list', 'data' => $this->portals]),
            preg_match('~\Acheckout/sessions/(\w+)(/expire)?\z~', $path, $match) === 1 => $this->checkout($match[1], isset($match[2])),
            $method === 'POST' && preg_match('~\Asubscriptions/(\w+)\z~', $path, $match) === 1 => $this->change($match[1], $parameters),
            preg_match('~\Asubscriptions/(\w+)\z~', $path, $match) === 1 => $this->subscription($match[1], $method === 'DELETE'),
            default => self::json(['object' => 'list', 'data' => []]),
        };
    }

    /** The user pays on the page opened last: a subscription starts, in this state, until this date. */
    public function pay(string $status = 'active', string $until = '2026-12-15T12:00:00Z', string $interval = 'month', string $since = '2026-11-15T11:00:00Z'): string
    {
        $checkout = (string) array_key_last($this->checkouts);
        $id = 'sub_' . (count($this->subscriptions) + 1);
        $this->subscriptions[$id] = [
            'id' => $id, 'customer' => 'cus_1', 'status' => $status, 'created' => (new \DateTimeImmutable($since))->getTimestamp(),
            'cancel_at_period_end' => false, 'cancel_at' => null, 'ended_at' => null,
            'items' => ['data' => [['current_period_end' => (new \DateTimeImmutable($until))->getTimestamp(), 'price' => ['unit_amount' => $interval === 'year' ? 3000 : 300, 'recurring' => ['interval' => $interval]]]]],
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

    /**
     * With « Managed Payments », Stripe refuses a sentence beside its button and wants the tax category of what is sold (answers
     * of the real one, in test mode, on 2027-01-02).
     *
     * @param array<mixed> $parameters
     */
    private function openCheckout(array $parameters): ResponseInterface
    {
        $choice = is_array($parameters['managed_payments'] ?? null) ? $parameters['managed_payments']['enabled'] ?? null : null;
        if ($choice === 'true' || ($choice === null && $this->managedByDefault)) {
            if (isset($parameters['custom_text'])) {
                return self::error(400, $choice === 'true' ? 'You cannot use custom_text with Managed Payments.' : 'custom_text cannot be used with Managed Payments, which is enabled by default on your account.');
            }
            if (!str_contains((string) json_encode($parameters['line_items'] ?? []), '"tax_code":"txcd_')) {
                return self::error(400, 'Invalid line_items[0]: the product tax code is missing.');
            }
        }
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

    /** @param array<mixed> $parameters without flow_data: the home page of the portal */
    private function portal(array $parameters): ResponseInterface
    {
        $flow = is_array($parameters['flow_data'] ?? null) ? $parameters['flow_data'] : [];
        $page = is_string($flow['type'] ?? null) ? $flow['type'] : 'home';

        return match (true) {
            !in_array($parameters['configuration'] ?? 'bpc_default', array_column($this->portals, 'id'), true) => self::error(404, 'No such configuration', 'resource_missing'),
            default => self::json(['id' => 'bps_1', 'url' => "https://billing.stripe.com/p/session/$page"]),
        };
    }

    /** @param array<mixed> $parameters */
    private function savePortal(array $parameters): ResponseInterface
    {
        $this->portals[] = ['id' => 'bpc_' . count($this->portals), 'is_default' => false, 'features' => $parameters['features'] ?? [], 'metadata' => $parameters['metadata'] ?? []];

        return self::json($this->portals[array_key_last($this->portals)]);
    }

    /** @param array<mixed> $parameters whether the subscription stops at the end of the period, or its day of end */
    private function change(string $id, array $parameters): ResponseInterface
    {
        if (!isset($this->subscriptions[$id])) {
            return self::error(404, "No such subscription: '$id'", 'resource_missing');
        }
        if ($this->subscriptions[$id]['status'] === 'canceled') {
            return self::error(400, 'A canceled subscription can only update its cancellation_details and metadata.');
        }
        $changes = isset($parameters['cancel_at']) ? ['cancel_at' => $parameters['cancel_at'] === '' ? null : $parameters['cancel_at']] : [];
        if (isset($parameters['cancel_at_period_end'])) {
            $changes['cancel_at_period_end'] = $parameters['cancel_at_period_end'] === 'true';
        }
        $this->subscriptions[$id] = $changes + $this->subscriptions[$id];

        return self::json($this->subscriptions[$id]);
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
