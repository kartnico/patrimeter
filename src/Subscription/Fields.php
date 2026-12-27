<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** Fields of a decoded JSON object, read with the type expected: null if a field is missing or of another type. */
final readonly class Fields
{
    /** @param array<mixed> $values */
    public function __construct(private array $values) {}

    public function text(string $name): ?string
    {
        return is_string($this->values[$name] ?? null) ? $this->values[$name] : null;
    }

    /** @throws StripeFailure if the answer lacks it */
    public function required(string $name): string
    {
        return $this->text($name) ?? throw new StripeFailure("Unexpected answer: no $name.");
    }

    /**
     * Page of Stripe to send the user to.
     *
     * @throws StripeFailure
     */
    public function address(): string
    {
        $url = $this->required('url');

        return str_starts_with($url, 'https://') ? $url : throw new StripeFailure('Unexpected answer: address without HTTPS.');
    }

    public function number(string $name): ?int
    {
        return is_int($this->values[$name] ?? null) ? $this->values[$name] : null;
    }

    public function isTrue(string $name): bool
    {
        return ($this->values[$name] ?? null) === true;
    }

    /** @return list<self> objects of a list; none if it is missing */
    public function all(string $name): array
    {
        $list = is_array($this->values[$name] ?? null) ? $this->values[$name] : [];

        return array_map(static fn(array $item): self => new self($item), array_values(array_filter($list, is_array(...))));
    }

    /** Object, or list (then read by position). */
    public function object(string|int $name): ?self
    {
        return is_array($this->values[$name] ?? null) ? new self($this->values[$name]) : null;
    }
}
