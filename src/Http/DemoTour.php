<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * Guided tour of the demonstration accounts: steps across the wealth, entry, accounts, properties, budget, goals,
 * scenarios (hard knock and long term), challenges and report pages. Rendered by the server (a card on the step's page,
 * buttons in forms): it works without JavaScript. With it, app.js highlights the element the step talks about and moves
 * to a step of the same page without loading it again (action "go", from the list of the steps). The current step is
 * kept in the session; stopping removes it, the account menu starts the tour again or resumes it.
 */
final class DemoTour
{
    private const string SESSION_KEY = '_patrimeter_demo_tour';

    /** The list of the steps sits in a <script type="application/json">: nothing in it may close the element. */
    private const int JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;

    public function __construct(private readonly UrlGeneratorInterface $urls, private readonly TranslatorInterface $translator) {}

    /**
     * Steps: page (route), element to highlight (CSS selector, null: none), title and text.
     *
     * @param string $end time when the demonstration ends ("HH:MM"), said by the first step
     *
     * @return list<array{route: string, target: ?string, title: TranslatableMessage, text: TranslatableMessage}>
     */
    public static function steps(string $end = ''): array
    {
        return [
            ['route' => 'app_dashboard', 'target' => null, 'title' => t('Bienvenue dans la démonstration'), 'text' => t('Voici Patrimeter comme le voit un utilisateur, avec des données fictives. N\'y saisissez aucune donnée réelle : tout est effacé à %time%, ou à la déconnexion.', ['%time%' => $end])],
            ['route' => 'app_dashboard', 'target' => '.summary', 'title' => t('Votre patrimoine net'), 'text' => t('Tout ce que le foyer possède, moins ce qu\'il doit encore, et son évolution sur un mois et sur un an. Les flèches changent de mois.')],
            ['route' => 'app_dashboard', 'target' => '.pyramid-card', 'title' => t('La pyramide'), 'text' => t('Chaque étage est un niveau de placement, du plus sûr au plus risqué : la résidence principale à la base, l\'exotique au sommet. On élargit la base avant de monter.')],
            ['route' => 'app_dashboard', 'target' => '.levels-card', 'title' => t('Le détail par niveau'), 'text' => t('Chaque niveau se déplie sur ses comptes. Un solde « reporté » est le dernier connu, en attendant la saisie du mois.')],
            ['route' => 'app_dashboard', 'target' => '#historique', 'title' => t('L\'historique'), 'text' => t('Votre patrimoine net au fil des mois, ce que vous possédez et ce que vous devez. Passez la souris ou le doigt sur la courbe pour lire chaque mois ; « Et demain ? » la prolonge avec vos hypothèses.')],
            ['route' => 'app_entry', 'target' => '.entry-form', 'title' => t('La saisie du mois'), 'text' => t('Une fois par mois, tous vos soldes sur un seul formulaire. Les totaux se mettent à jour pendant la frappe.')],
            ['route' => 'app_accounts', 'target' => 'main .sheet', 'title' => t('Les comptes et crédits'), 'text' => t('Livrets, assurance-vie, PEA, crédits… chaque type a déjà son niveau. Un compte fermé s\'archive et garde son historique.')],
            ['route' => 'app_properties', 'target' => '.property', 'title' => t('Les biens immobiliers'), 'text' => t('Un bien, ses crédits et sa valeur nette. Ici, la résidence principale est détenue à moitié : seule votre part compte, crédit compris.')],
            ['route' => 'app_budget', 'target' => '.budget-summary', 'title' => t('Le budget du foyer'), 'text' => t('Les revenus de chaque adulte, le budget commun et ce qui reste à chacun. Le budget se met à jour chaque mois, comme les soldes.')],
            ['route' => 'app_budget', 'target' => '.budget-flows', 'title' => t('Les flux et la règle 50/30/20'), 'text' => t('Où vont les revenus : besoins, envies et épargne, comparés à la règle 50/30/20.')],
            ['route' => 'app_budget', 'target' => '.budget-detail', 'title' => t('Le détail des budgets'), 'text' => t('Touchez la flèche pour voir le détail de chaque budget.')],
            ['route' => 'app_goals', 'target' => '.goal', 'title' => t('Les objectifs d\'épargne'), 'text' => t('Un montant à atteindre à une date. Chaque mois, Patrimeter vous dit si vous êtes sur la bonne voie. Ici, l\'épargne de précaution est en retard, l\'apport en avance.')],
            ['route' => 'app_simulation', 'target' => '.sim-scenarios', 'title' => t('Les scénarios : coup dur'), 'text' => t('Et si un revenu baissait ? Chaque carte montre combien de temps le foyer tiendrait, et dans quel ordre puiser dans ses réserves.')],
            ['route' => 'app_projection', 'target' => '.sim-scenarios', 'title' => t('Les scénarios : long terme'), 'text' => t('Votre patrimoine hors résidence principale dans 10 à 40 ans, selon vos hypothèses, et l\'année où il couvrirait vos dépenses. Repères indicatifs, à adapter à votre situation : ce n\'est pas un conseil en investissement.')],
            ['route' => 'app_challenges', 'target' => '.habit-pyramid', 'title' => t('Les défis'), 'text' => t('Une pyramide de bonnes habitudes : saisir chaque mois, se constituer une épargne de précaution, suivre un budget. Les étoiles gagnées restent acquises. Les défis se désactivent dans Mon compte.')],
            ['route' => 'app_report', 'target' => '.report-card', 'title' => t('Le rapport à partager'), 'text' => t('Votre patrimoine du mois sur une carte, avec ou sans montants, à garder ou à partager.')],
            ['route' => 'app_dashboard', 'target' => null, 'title' => t('À vous de jouer'), 'text' => t('Essayez librement : tout sera effacé à la fin de la démonstration. La visite se relance depuis le menu Mon compte.')],
        ];
    }

    /** Starts the tour at its first step; returns the address of that step's page. */
    public function start(Request $request): string
    {
        return $this->go($request, 0);
    }

    /** Goes to the next (+1) or previous (-1) step, from the current one (the first if none); returns its address. */
    public function move(Request $request, int $offset): string
    {
        return $this->go($request, ($this->current($request) ?? 0) + $offset);
    }

    /** Goes to a given step (its index, as app.js sends it); returns the address of its page. */
    public function goTo(Request $request, string $step): string
    {
        $index = ctype_digit($step) ? self::validStep((int) $step) : null;
        if ($index === null) {
            throw new BadRequestHttpException();
        }

        return $this->go($request, $index);
    }

    /** Goes back to the page of the current step (the first if the tour is stopped); returns its address. */
    public function resume(Request $request): string
    {
        return $this->go($request, $this->current($request) ?? 0);
    }

    /** Stops the tour (the account menu can start it again); returns the address of the page of the step left. */
    public function stop(Request $request): string
    {
        $step = $this->current($request) ?? 0;
        $request->getSession()->remove(self::SESSION_KEY);

        return $this->url($step);
    }

    /** Index of the current step, or null if the tour is stopped. */
    public function current(Request $request): ?int
    {
        if (!$request->hasSession()) {
            return null;
        }
        return self::validStep($request->getSession()->get(self::SESSION_KEY));
    }

    /**
     * State of the tour for the templates.
     *
     * @param string $end time when the demonstration ends ("HH:MM")
     *
     * @return array{active: bool, number: int, total: int, here: bool, first: bool, last: bool, target: ?string,
     *     title: TranslatableMessage, text: TranslatableMessage, steps_json: string}
     */
    public function view(Request $request, string $end): array
    {
        $steps = self::steps($end);
        $current = $this->current($request);
        $step = $steps[$current ?? 0];

        return [
            'active' => $current !== null,
            'number' => ($current ?? 0) + 1,
            'total' => count($steps),
            'here' => $current !== null && $request->attributes->get('_route') === $step['route'],
            'first' => ($current ?? 0) === 0,
            'last' => ($current ?? 0) === count($steps) - 1,
            'target' => $step['target'],
            'title' => $step['title'],
            'text' => $step['text'],
            'steps_json' => $current !== null ? $this->stepsJson($steps) : '[]',
        ];
    }

    /**
     * Every step for app.js: page path, element, and its words in the language of the page.
     *
     * @param list<array{route: string, target: ?string, title: TranslatableMessage, text: TranslatableMessage}> $steps
     */
    private function stepsJson(array $steps): string
    {
        $total = count($steps);
        $list = [];
        foreach ($steps as $index => $step) {
            $list[] = [
                'path' => $this->urls->generate($step['route']),
                'target' => $step['target'],
                'label' => $this->translator->trans('Visite guidée · étape %number% sur %total%', ['%number%' => $index + 1, '%total%' => $total]),
                'title' => $step['title']->trans($this->translator),
                'text' => $step['text']->trans($this->translator),
            ];
        }

        return json_encode($list, self::JSON_FLAGS);
    }

    private static function validStep(mixed $step): ?int
    {
        return is_int($step) && $step >= 0 && $step < count(self::steps()) ? $step : null;
    }

    private function go(Request $request, int $step): string
    {
        $step = max(0, min(count(self::steps()) - 1, $step));
        $request->getSession()->set(self::SESSION_KEY, $step);

        return $this->url($step);
    }

    private function url(int $step): string
    {
        return $this->urls->generate(self::steps()[$step]['route']);
    }
}
