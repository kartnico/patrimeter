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

        return match (true) {
            !in_array('Authorization: Bearer ' . self::TEST_KEY, $headers, true) && !in_array('Authorization: Bearer ' . self::LIVE_KEY, $headers, true) => self::error(401, 'Invalid API Key provided'),
            $method === 'POST' && $path === 'checkout/sessions' => $this->openCheckout(),
            $method === 'POST' && $path === 'billing_portal/sessions' => self::json(['id' => 'bps_1', 'url' => 'https://billing.stripe.com/p/session/test']),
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
            'items' => ['data' => [['current_period_end' => (new \DateTimeImmutable($until))->getTimestamp()]]],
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
            return self::error(404, "No such checkout.session: '$id'");
        }
        if ($expire) {
            if ($checkout['status'] !== 'open') {
                return self::error(400, 'Only Checkout Sessions with a status in ["open"] can be expired.');
            }
            $checkout = $this->checkouts[$id] = ['status' => 'expired'] + $checkout;
        }

        return self::json(['subscription' => is_string($checkout['subscription']) ? $this->subscriptions[$checkout['subscription']] : null] + $checkout);
    }

    private function subscription(string $id, bool $cancel): ResponseInterface
    {
        if (!isset($this->subscriptions[$id])) {
            return self::error(404, "No such subscription: '$id'");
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

    private static function error(int $status, string $message): ResponseInterface
    {
        return self::json(['error' => ['type' => 'invalid_request_error', 'message' => $message]], $status);
    }
}
