<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Application\AccountKind;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Account types on the pages that add an account or a property (AccountKind): their label, the name they give, the words that find them. */
final class AccountKindExtension extends AbstractExtension
{
    public function __construct(private readonly TranslatorInterface $translator) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('account_type_name', fn(string $label): string => AccountKind::nameOf($this->translator->trans($label, [], 'account_types'))),
            new TwigFunction('account_type_label', fn(string $code, string $label): string => AccountKind::labelOf($code, $this->translator->trans($label, [], 'account_types'))),
            new TwigFunction('account_type_words', static fn(AccountKind $kind, string $code): array => [$kind->label(), ...array_filter([AccountKind::words($code)])]),
        ];
    }
}
