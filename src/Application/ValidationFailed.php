<?php

declare(strict_types=1);

namespace Patrimeter\Application;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Data refused by the business rules, field by field. Each message is a French source string, translated on display;
 * what varies (an account's name, a number) goes in its parameters, never in the message, which would then miss its
 * translation.
 */
final class ValidationFailed extends \DomainException
{
    /**
     * @param array<string, string>                $errors     field => message
     * @param array<string, array<string, string>> $parameters field => parameters of its message (%name%…)
     */
    public function __construct(public readonly array $errors, public readonly array $parameters = [])
    {
        parent::__construct(implode(' ', $errors));
    }

    /**
     * The messages with their parameters, to translate on display.
     *
     * @return list<TranslatableMessage>
     */
    public function messages(): array
    {
        $messages = [];
        foreach ($this->errors as $field => $message) {
            $messages[] = new TranslatableMessage($message, $this->parameters[$field] ?? []);
        }

        return $messages;
    }
}
