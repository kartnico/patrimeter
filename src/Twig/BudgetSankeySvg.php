<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Application\OfName;
use Patrimeter\Domain\Budget\BudgetCategory;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\BudgetOverview;
use Patrimeter\Domain\Money;
use Patrimeter\Twig\Flow\FlowDiagram;
use Patrimeter\Twig\Flow\FlowFrame;
use Patrimeter\Twig\Flow\FlowLink;
use Patrimeter\Twig\Flow\FlowNode;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Flow of the household budget (FlowDiagram), from left to right: each adult's incomes (and the overrun if the budget
 * exceeds the incomes), the household budget, the groups of the 50/30/20 rule (needs, wants, savings, available) with
 * their share of the incomes and their target, the categories. Drawn for a phone without the categories, which its page
 * lists by group (groups()).
 *
 * Each node, ribbon and label carries the keys of what it belongs to (data-part: its own key first, then its group and
 * its member), for the highlight of the page (app.js initHighlights) and the filters above the flow (filters()).
 */
final class BudgetSankeySvg
{
    private const array WIDE = [0.0, 230.0, 430.0, 670.0];
    private const array NARROW = [0.0, 104.0, 204.0];

    public function __construct(private readonly TranslatorInterface $translator) {}

    /** SVG of the month, for a computer then for a phone; empty string if the budget has neither incomes nor spending. */
    public function render(BudgetOverview $overview): string
    {
        $total = max($overview->income, $overview->spending());
        if ($total === 0) {
            return '';
        }
        $label = $this->translator->trans('Répartition des revenus du foyer, %month%', ['%month%' => $overview->budget->month->label($this->translator->getLocale())])
            . '. ' . $this->description($overview);

        return $this->diagram($overview, $total, true)->render(FlowFrame::wide(self::WIDE), $label)
            . $this->diagram($overview, $total, false)->render(FlowFrame::narrow(self::NARROW), $label);
    }

    private function diagram(BudgetOverview $overview, int $total, bool $wide): FlowDiagram
    {
        $locale = $this->translator->getLocale();
        $amount = static fn(int $cents): string => Money::formatRounded($cents, $locale);
        $nodes = [];
        $links = [];
        foreach ($this->incomes($overview, $wide) as $member => [$name, $cents]) {
            $nodes["income-$member"] = new FlowNode(0, $name, $amount($cents), $cents, 'is-income', $member);
            $links[] = new FlowLink("income-$member", 'budget', $cents, 'is-income', $member);
        }
        $overrun = $overview->spending() - $overview->income;
        if ($overrun > 0) {
            $nodes['overrun'] = new FlowNode(0, $this->translator->trans('Dépassement'), $amount($overrun), $overrun, 'is-overrun', 'overrun');
            $links[] = new FlowLink('overrun', 'budget', $overrun, 'is-overrun', 'overrun');
        }
        $nodes['budget'] = new FlowNode(1, $wide ? $this->translator->trans('Budget du foyer') : $this->translator->trans('Budget'), $amount($total), $total, 'is-budget', 'budget', above: true);

        foreach (BudgetGroup::cases() as $group) {
            $cents = $overview->groupTotal($group);
            if ($cents > 0) {
                $detail = $wide
                    ? $this->translator->trans('%amount% · %share% (cible %target% %)', ['%amount%' => $amount($cents), '%share%' => $this->share($overview, $cents, 1), '%target%' => $group->target()])
                    : $amount($cents) . ' · ' . $this->share($overview, $cents, 0);
                $nodes[$group->value] = new FlowNode(2, $this->translator->trans($group->label()), $detail, $cents, 'is-' . $group->value, $group->value);
                $links[] = new FlowLink('budget', $group->value, $cents, 'is-' . $group->value, $group->value);
            }
        }
        $available = $overview->available();
        if ($available > 0) {
            $nodes['available'] = new FlowNode(2, $this->translator->trans('Disponible'), $amount($available) . ' · ' . $this->share($overview, $available, $wide ? 1 : 0), $available, 'is-available', 'available');
            $links[] = new FlowLink('budget', 'available', $available, 'is-available', 'available');
        }

        foreach ($wide ? self::sortedCategories($overview) : [] as $category) {
            $cents = $overview->categoryTotal($category->id);
            $detail = $category->adult === null ? $amount($cents) : $overview->household->adultName($category->adult) . ' · ' . $amount($cents);
            $key = 'category-' . $category->id;
            $part = $key . ' ' . $category->group->value . ($category->adult === null ? '' : ' member-' . $category->adult);
            $nodes[$key] = new FlowNode(3, $category->name, $detail, $cents, 'is-' . $category->group->value, $part);
            $links[] = new FlowLink($category->group->value, $key, $cents, 'is-' . $category->group->value, $part);
        }

        return new FlowDiagram($nodes, $links);
    }

    /**
     * Incomes of the month, by the key of who earns them: the adults, then the children of working age.
     *
     * @return array<string, array{string, int}> name shown and amount
     */
    private function incomes(BudgetOverview $overview, bool $wide): array
    {
        $household = $overview->household;
        $earned = [];
        foreach ($household->adultIds() as $adult) {
            $earned["member-$adult"] = [$household->adultName($adult), $overview->budget->income($adult)];
        }
        foreach (array_keys($household->children) as $child) {
            $earned["member-child-$child"] = [(string) $household->childName($child), $overview->budget->childIncome($child)];
        }
        $earned = array_filter($earned, static fn(array $income): bool => $income[1] > 0);
        $children = array_filter(array_keys($earned), static fn(string $member): bool => str_starts_with($member, 'member-child-'));
        $alone = !$household->isCouple() && $children === [];

        return array_map(fn(array $income): array => [match (true) {
            $alone => $this->translator->trans('Revenus'),
            $wide => $this->translator->trans('Revenus %of_name%', ['%of_name%' => new OfName($income[0])]),
            default => $income[0],
        }, $income[1]], $earned);
    }

    private function share(BudgetOverview $overview, int $cents, int $decimals): string
    {
        return Money::formatPercent($overview->shareOfIncome($cents), $decimals, $this->translator->getLocale());
    }

    /**
     * Categories of each group, listed under the flow of a phone, which leaves them out.
     *
     * @return list<array{key: string, label: string, categories: list<array{name: string, cents: int}>}>
     */
    public function groups(BudgetOverview $overview): array
    {
        $groups = [];
        foreach (BudgetGroup::cases() as $group) {
            $categories = array_values(array_filter(self::sortedCategories($overview), static fn(BudgetCategory $category): bool => $category->group === $group));
            if ($categories !== []) {
                $groups[] = ['key' => $group->value, 'label' => $group->label(), 'categories' => array_map(static fn(BudgetCategory $category): array => [
                    'name' => $category->name . ($category->adult === null ? '' : "\u{A0}· " . $overview->household->adultName($category->adult)),
                    'cents' => $overview->categoryTotal($category->id),
                ], $categories)];
            }
        }

        return $groups;
    }

    /**
     * Choices of the filters above the flow, by the key of the parts they highlight: the members with an income or a
     * category of their own, then the groups and the available money, as far as the flow shows them.
     *
     * @return array{members: array<string, string>, types: array<string, string>}
     */
    public function filters(BudgetOverview $overview): array
    {
        $household = $overview->household;
        $categories = self::sortedCategories($overview);
        $members = [];
        foreach ($household->adultIds() as $adult) {
            $own = array_filter($categories, static fn(BudgetCategory $category): bool => $category->adult === $adult);
            if ($overview->budget->income($adult) > 0 || $own !== []) {
                $members['member-' . $adult] = $household->adultName($adult);
            }
        }
        foreach (array_keys($household->children) as $child) {
            if ($overview->budget->childIncome($child) > 0) {
                $members['member-child-' . $child] = (string) $household->childName($child);
            }
        }
        $types = [];
        foreach (BudgetGroup::cases() as $group) {
            if ($overview->groupTotal($group) > 0) {
                $types[$group->value] = $this->translator->trans($group->label());
            }
        }
        if ($overview->available() > 0) {
            $types['available'] = $this->translator->trans('Disponible');
        }

        return ['members' => $members, 'types' => $types];
    }

    /**
     * Non-empty categories, by group (in the groups' order) then from the largest to the smallest: their flows leave
     * their group without crossing.
     *
     * @return list<BudgetCategory>
     */
    private static function sortedCategories(BudgetOverview $overview): array
    {
        $order = array_flip(BudgetGroup::values());
        $categories = array_values(array_filter($overview->categories, static fn(BudgetCategory $category): bool => $overview->categoryTotal($category->id) > 0));
        usort($categories, static fn(BudgetCategory $a, BudgetCategory $b): int => [$order[$a->group->value], $overview->categoryTotal($b->id), $a->id]
            <=> [$order[$b->group->value], $overview->categoryTotal($a->id), $b->id]);

        return $categories;
    }

    /** Summary for screen readers; the details are in the page's tables. */
    private function description(BudgetOverview $overview): string
    {
        $locale = $this->translator->getLocale();
        $part = fn(string $name, string $amount): string => $this->translator->trans('%name% : %amount%', ['%name%' => $this->translator->trans($name), '%amount%' => $amount]);
        $parts = [];
        foreach (BudgetGroup::cases() as $group) {
            $cents = $overview->groupTotal($group);
            $parts[] = $part($group->label(), Money::formatRounded($cents, $locale) . ' (' . Money::formatPercent($overview->shareOfIncome($cents), 1, $locale) . ')');
        }
        $parts[] = $part('Disponible', Money::formatRounded($overview->available(), $locale));

        return $this->translator->trans('Revenus du foyer : %amount%.', ['%amount%' => Money::formatRounded($overview->income, $locale)]) . ' ' . implode($this->translator->trans(' ; '), $parts) . '.';
    }
}
