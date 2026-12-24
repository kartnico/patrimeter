<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\SaverStage;
use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\GameRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Challenges and stars: the Défis page (next star, pyramid, streak, medals and their details), the stars announced after
 * the monthly entry and never lost, the saver style, the game turned off and on, the first-steps card. Clock frozen in
 * November 2026.
 */
final class ChallengesTest extends FunctionalTestCase
{
    private int $livret;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->livret = self::createAccount('Livret A', 'livret_a', '2026-01-01');
        $statements = self::service(StatementRepository::class);
        foreach (['2026-09', '2026-10'] as $month) {
            $statements->save(self::owner(), $this->livret, Month::fromString($month), 500_000);
        }
        $this->logIn();
    }

    public function testStarsAreAnnouncedAfterTheEntryAndNeverLost(): void
    {
        $this->submit('/saisie', ['mois' => '2026-11', 'amounts' => [$this->livret => '5 100']], '/saisie');
        self::assertResponseRedirects('/?mois=2026-11', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertStringNotContainsString('étoile', $this->flashes(), 'the stars are announced in the moment, not one message each');
        // Right after the entry, once: the streak, the pyramid of habits and the stars just earned.
        self::assertSame('Nouvelles étoiles !', $crawler->filter('#game-moment-title')->text());
        self::assertStringContainsString('Mois de suite 1 étoile sur 3', $crawler->filter('.moment-medals')->text());
        $streak = $crawler->filter('.moment-medals li')->reduce(static fn(Crawler $medal): bool => $medal->filter('strong')->text() === 'Mois de suite');
        self::assertCount(1, $streak->filter('.medal-arc.is-earned'), 'its medal, with the star earned');
        self::assertSame('3 mois saisis de suite', $crawler->filter('.moment-streak')->text());
        self::assertCount(5, $crawler->filter('.game-moment .habit-floor'));
        self::assertCount(0, $crawler->filter('.game-moment button'), 'a picture: its details are on the Défis page');
        self::assertSame('/defis', $crawler->filter('.game-moment .actions a')->attr('href'));
        $this->client->request('GET', '/?mois=2026-11');
        self::assertSelectorNotExists('.game-moment', 'shown once');

        $crawler = $this->client->request('GET', '/defis');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav.nav a[aria-current="page"][href="/defis"]');
        self::assertSame('Mois de suite encore 3 mois 1 étoile sur 3', self::medal($crawler, 'streak')->text());
        // Its details: where the user stands this month, what is missing for the next star, the rule.
        $streak = $crawler->filter('#defi-streak');
        self::assertSame('1 étoile sur 3', $streak->filter('.stars .visually-hidden')->text());
        self::assertSame(['Mois de suite : 3', 'Pour la 2ᵉ étoile : Encore 3 mois de saisie de suite.', 'Saisir vos soldes chaque mois : 3, 6 puis 12 mois de suite. Un mois oublié par an est pardonné.'], self::paragraphs($streak));
        self::assertStringContainsString('sur 28', $crawler->filter('.star-total')->text());
        self::assertStringContainsString('Repères indicatifs, à adapter à votre situation : ce n\'est pas un conseil en investissement.', $crawler->filter('.game-foot')->text());
        self::assertSame('/securite#game-title', $crawler->filter('.game-foot a')->attr('href'), 'the settings are in the profile');

        // November deleted: the streak falls to two months, the star stays.
        self::service(StatementRepository::class)->delete(self::owner(), $this->livret, Month::fromString('2026-11'));
        $streak = $this->client->request('GET', '/defis')->filter('#defi-streak');
        self::assertSame('1 étoile sur 3', $streak->filter('.stars .visually-hidden')->text());
        self::assertSame('Pour la 2ᵉ étoile : Encore 4 mois de saisie de suite.', self::paragraphs($streak)[1], 'still the second star, from two months');
        self::assertSame('/saisie', $streak->filter('.actions a')->attr('href'), 'the month to enter');
        self::assertSame(1, self::service(GameRepository::class)->stars(self::owner())['streak']);
        self::assertSame(1, self::queryInt('SELECT streak_stars FROM game_settings WHERE user_id = ?', [self::owner()->value]), 'in clear for the monthly reminder');
    }

    public function testPendingStarSurvivesReadingChallengesAndSavingWithTheGameOff(): void
    {
        $statements = self::service(StatementRepository::class);
        $august = Month::fromString('2026-08');
        $statements->save(self::owner(), $this->livret, $august, 500_000);
        $this->client->request('GET', '/defis');
        self::assertResponseIsSuccessful();
        // The streak no longer qualifies, but the pending award belongs to the owner, not the page.
        $statements->delete(self::owner(), $this->livret, $august);
        $this->submit('/defis/reglages', ['action' => 'disable'], '/defis');
        $entry = ['mois' => '2026-10', 'amounts' => [$this->livret => '5 100']];
        $this->submit('/saisie', $entry, '/saisie');
        self::assertResponseRedirects('/?mois=2026-10', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('enregistrée', $this->flashes());
        self::assertSelectorNotExists('.game-moment', 'challenges off');
        self::assertSelectorNotExists('.first-steps');
        self::assertSelectorNotExists('.summary-level');

        $this->submit('/defis/reglages', ['action' => 'enable'], '/defis');
        $this->submit('/saisie', $entry, '/saisie');
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Mois de suite 1 étoile sur 3', $crawler->filter('.moment-medals')->text());
        $this->client->request('GET', '/defis');
        $this->submit('/saisie', $entry, '/saisie');
        $crawler = $this->client->followRedirect();
        self::assertSame('2 mois saisis de suite', $crawler->filter('#game-moment-title')->text());
        self::assertSelectorNotExists('.moment-medals', 'announced once');
        self::assertSame(1, self::service(GameRepository::class)->stars(self::owner())['streak']);
    }

    public function testTheStarToAimAtNowComesFirst(): void
    {
        // Two months entered, November to enter: the first steps, then the streak, would each earn a star.
        $next = $this->client->request('GET', '/defis')->filter('.next-star');
        self::assertSame('Décrivez votre foyer', $next->filter('h2')->text(), 'the first of the first steps not taken yet');
        self::assertSame('/budget/foyer', $next->filter('a')->attr('href'));

        self::service(BudgetRepository::class)->saveHousehold(self::owner(), new Household([1 => 'Alex']));
        $next = $this->client->request('GET', '/defis')->filter('.next-star');
        self::assertSame('Saisissez les soldes de novembre 2026', $next->filter('h2')->text());
        self::assertSame('2 étoiles de plus : 6 sur 28.', $next->filter('p')->last()->text(), 'the first step and the third month in a row, beyond the four stars kept');
        self::assertSame(['/saisie', 'Saisir le mois'], [$next->filter('a')->attr('href'), $next->filter('a')->text()]);
        self::assertCount(1, $next->filter('svg.star-ring .star-ring-next'), 'its arc, after those of the stars earned');
    }

    public function testEveryStarEarnedIsCongratulated(): void
    {
        foreach (Challenge::cases() as $challenge) {
            self::service(GameRepository::class)->raise(self::owner(), $challenge, 5, '2026-11-01');
        }

        $next = $this->client->request('GET', '/defis')->filter('.next-star');

        self::assertSame('Toutes les étoiles sont à vous : bravo !', $next->filter('h2')->text());
        self::assertCount(0, $next->filter('a, button, .star-ring-next'), 'nothing left to earn');
        self::assertCount(9, $this->client->getCrawler()->filter('.medal-button .medal.is-savings'));
    }

    public function testThePyramidShowsTheFloorsAndTheOneToWorkOn(): void
    {
        $crawler = $this->client->request('GET', '/defis');

        // Two months entered: the base holds, "Prendre le rythme" is under construction, each state said in words.
        $floors = $crawler->filter('.habit-floor');
        self::assertCount(5, $floors);
        self::assertSame(['is-built', 'is-building', 'is-upcoming', 'is-upcoming', 'is-upcoming'], self::states($floors));
        self::assertSame(['Faire le point Construit', 'Prendre le rythme En construction, 2 sur 3', 'Se protéger À venir'], array_slice($floors->each(static fn(Crawler $floor): string => $floor->filter('button')->text()), 0, 3));
        self::assertCount(1, $floors->filter('.icon'), 'a tick on the floor that holds');
        // Each floor opens its own window: its state, its condition, how far it is, the stars of its challenges.
        self::assertSame(['etage-discovery', 'etage-organized', 'etage-protected', 'etage-serene', 'etage-builder'], $floors->each(static fn(Crawler $floor): string => (string) $floor->filter('button')->attr('popovertarget')));
        $organized = $crawler->filter('#etage-organized');
        self::assertSame(['', 'dialog'], [$organized->attr('popover'), $organized->attr('role')]);
        self::assertSame('Prendre le rythme', $organized->filter('h3')->text());
        self::assertSame(['Étage 2 sur 5, en construction', 'Saisir le solde de tous vos comptes pendant trois mois.', 'Mois où tous les comptes sont saisis : 2 sur 3.'], self::paragraphs($organized));
        self::assertSame(['2', '3'], [$organized->filter('progress')->attr('value'), $organized->filter('progress')->attr('max')]);
        self::assertSame(['Mois de suite', 'Budget saisi', 'Patrimoine à jour'], $organized->filter('.floor-challenges li')->each(static fn(Crawler $line): string => trim(explode('★', str_replace('☆', '★', $line->text()))[0])));
        self::assertCount(0, $crawler->filter('#etage-protected progress'), 'the floor to work on only');
        // What to do first when a challenge cannot be measured yet.
        self::assertSame('Renseignez votre foyer et votre budget pour mesurer cette épargne.', self::paragraphs($crawler->filter('#defi-precaution'))[0]);
        self::assertSame('Fixez un objectif d\'épargne pour relever ce défi.', self::paragraphs($crawler->filter('#defi-goal'))[0]);
        self::assertSame(['/budget/foyer', '/saisie/objectifs/nouveau'], [$crawler->filter('#defi-precaution .actions a')->attr('href'), $crawler->filter('#defi-goal .actions a')->attr('href')]);
        self::assertSame(SaverStage::Discovery, self::service(GameRepository::class)->settings(self::owner())['best_floor'], 'the highest floor reached, kept');
    }

    public function testTheStreakShowsTheTwelveMonthsOfTheYear(): void
    {
        $crawler = $this->client->request('GET', '/defis');

        $streak = $crawler->filter('.streak');
        self::assertSame('Votre série', $streak->filter('h2')->text());
        self::assertSame('2 mois saisis de suite', $streak->filter('.streak-count')->text());
        self::assertStringContainsString('Un oubli par an est pardonné ; celui de 2026 reste disponible.', $streak->text());
        // Twelve months, this one due, the next one later.
        self::assertCount(12, $crawler->filter('.year-months li'));
        self::assertSame(['is-before', 'is-entered', 'is-entered', 'is-due', 'is-later'], $crawler->filter('.year-months li')->slice(7)->each(static fn(Crawler $month): string => (string) $month->attr('class')), 'nothing was missed before the first month, in September');
        // A month up to the current one opens its monthly entry; a month to come is not a link.
        self::assertSame('/saisie?mois=2026-03', $crawler->filter('.year-months li')->eq(2)->filter('a')->attr('href'));
        self::assertSame('/saisie?mois=2026-11', $crawler->filter('.year-months li.is-due a')->attr('href'));
        self::assertCount(0, $crawler->filter('.year-months li.is-later a'));
        self::assertCount(11, $crawler->filter('.year-months a'));
    }

    public function testAMedalSaysWhatIsLeftInTwoWords(): void
    {
        $crawler = $this->client->request('GET', '/defis');

        self::assertCount(9, $crawler->filter('.medal-button'));
        self::assertSame('Premiers pas encore 4 étapes 1 étoile sur 5', self::medal($crawler, 'first_steps')->text());
        self::assertSame('Compte protégé à commencer 0 étoile sur 2', self::medal($crawler, 'security')->text());
        self::assertSame(['is-needs', 'is-available'], array_map(static fn(string $challenge): string => explode(' ', (string) self::medal($crawler, $challenge)->filter('svg')->attr('class'))[1], ['first_steps', 'security']));
        // The first steps left lead to their page; the window takes the focus on its closing button.
        self::assertSame(['/budget/foyer', '/saisie', '/biens/nouveau', '/saisie/objectifs/nouveau'], $crawler->filter('#defi-first_steps li a')->each(static fn(Crawler $link): string => (string) $link->attr('href')));
        self::assertSame(['defi-first_steps', 'hide', ''], [$crawler->filter('#defi-first_steps .game-sheet-close')->attr('popovertarget'), $crawler->filter('#defi-first_steps .game-sheet-close')->attr('popovertargetaction'), $crawler->filter('#defi-first_steps .game-sheet-close')->attr('autofocus')]);
    }

    public function testTheNextStarReadsWithTheColonOfTheLanguage(): void
    {
        $this->client->request('POST', '/langue', ['_csrf' => $this->csrfToken('/defis'), 'locale' => 'en', '_return' => '/defis']);
        $crawler = $this->client->request('GET', '/defis');

        // "For the 1st star:" in English, never the French space before the colon.
        $labels = $crawler->filter('.game-sheet p strong')->each(static fn(Crawler $label): string => $label->text());
        self::assertNotSame([], $labels);
        foreach ($labels as $label) {
            self::assertMatchesRegularExpression('/^For the \d+(st|nd|rd|th) star:$/', $label);
        }
    }

    public function testAFloorThatHeldBeforeIsToRebuild(): void
    {
        // "Alléger ses crédits" was reached on an earlier month: the floors from "Prendre le rythme" up no longer hold.
        self::service(GameRepository::class)->saveFloors(self::owner(), SaverStage::Serene, SaverStage::Serene);

        $crawler = $this->client->request('GET', '/defis');

        self::assertSame(['is-built', 'is-rebuild', 'is-rebuild', 'is-rebuild', 'is-upcoming'], self::states($crawler->filter('.habit-floor')));
        self::assertSame('À reconstruire', $crawler->filter('.habit-floor.is-rebuild .habit-floor-state')->first()->text(), 'seen in words, not by its hatching alone');
        self::assertSame('Étage 2 sur 5, à reconstruire', $crawler->filter('#etage-organized .floor-rank')->text());
        self::assertStringContainsString('Vos étoiles restent acquises', $crawler->filter('#etage-organized .floor-warning')->text());
        $settings = self::service(GameRepository::class)->settings(self::owner());
        self::assertSame(SaverStage::Discovery, $settings['floor'], 'the floor standing now');
        self::assertSame(SaverStage::Serene, $settings['best_floor'], 'the highest floor ever reached is kept');
    }

    public function testTheYearOfEntriesGoesBackToTheFirstYearOnly(): void
    {
        self::service(StatementRepository::class)->save(self::owner(), $this->livret, Month::fromString('2025-12'), 400_000);

        $crawler = $this->client->request('GET', '/defis?annee=2025');
        self::assertSame('Bilan 2025', $crawler->filter('#streak-title')->text());
        self::assertSame('1 mois saisi', $crawler->filter('.streak-count')->text());
        self::assertSame(['Votre série'], $crawler->filter('.streak-years a')->each(static fn(Crawler $link): string => $link->text()), 'no year before the first entry');

        $crawler = $this->client->request('GET', '/defis?annee=1990');
        self::assertSame('Bilan 2025', $crawler->filter('#streak-title')->text(), 'out of range: the nearest year');
        $crawler = $this->client->request('GET', '/defis?annee=2999');
        self::assertSame('Votre série', $crawler->filter('#streak-title')->text());
        self::assertSame(['Bilan 2025'], $crawler->filter('.streak-years a')->each(static fn(Crawler $link): string => $link->text()));
    }

    public function testTheStyleChangesTheOrderOfTheChallenges(): void
    {
        // Chosen in My profile (Défis section), back there afterwards.
        $crawler = $this->client->request('GET', '/securite');
        self::assertCount(5, $crawler->filter('#game-title ~ form.style-form input[name="style"]'), 'four styles and none');
        $this->submit('/defis/style', ['style' => 'project', '_return' => '/securite#game-title'], '/securite');
        self::assertResponseRedirects('/securite#game-title', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Style d\'épargnant enregistré : Projet.', $this->flashes());
        self::assertSame('project', $crawler->filter('input[name="style"][checked]')->attr('value'));
        // "Premiers pas" first while it is not complete, then the goal first for a project saver.
        $crawler = $this->client->request('GET', '/defis');
        self::assertSame(['Premiers pas', 'Objectif', 'Taux d\'épargne', 'Budget saisi'], array_slice($crawler->filter('.medal-button strong')->each(static fn(Crawler $title): string => $title->text()), 0, 4));

        $this->submit('/defis/style', ['style' => 'jackpot'], '/defis');
        $this->client->followRedirect();
        self::assertStringContainsString('Style inconnu.', $this->flashes());
        $this->submit('/defis/style', ['style' => ''], '/defis');
        self::assertNull(self::service(GameRepository::class)->settings(self::owner())['style']);
    }

    public function testTheGameCanBeTurnedOffAndOnAgain(): void
    {
        $this->submit('/defis/reglages', ['action' => 'disable', '_return' => '/defis'], '/defis');
        self::assertResponseRedirects('/defis', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('vos étoiles sont gardées', $this->flashes());
        self::assertSelectorExists('button[value="enable"]');
        self::assertCount(0, $crawler->filter('nav.nav a[href="/defis"]'), 'out of the navigation');
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('.first-steps');
        $crawler = $this->client->request('GET', '/securite');
        self::assertCount(1, $crawler->filter('#game-title ~ form button[value="enable"]'), 'turned on again from the profile');

        $this->submit('/defis/reglages', ['action' => 'enable', '_return' => 'https://ailleurs.example/'], '/securite');
        self::assertResponseRedirects('/', Response::HTTP_SEE_OTHER, 'never another site');
        $this->client->followRedirect();
        self::assertSelectorExists('nav.nav a[href="/defis"]');
    }

    public function testTheFirstStepsCardCanBeHidden(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertSame('1 étoile sur 5', $crawler->filter('.first-steps .stars .visually-hidden')->text(), 'accounts created, November not entered yet');
        self::assertSame(
            ['is-done', '', '', '', ''],
            $crawler->filter('.first-steps-list li')->each(static fn(Crawler $step): string => (string) $step->attr('class')),
            'the step done at the top, those left to do at the bottom',
        );
        self::assertStringContainsString('Créer vos comptes', $crawler->filter('.first-steps-list li')->first()->text());
        self::assertSelectorExists('.first-steps li:not(.is-done) a[href="/saisie"]', 'the next step');
        self::assertSelectorExists('.first-steps a[href="/defis"]');
        self::assertSelectorExists('.first-steps a[href="/securite#game-title"]', 'the saver style, asked while none is chosen');

        $this->submit('/defis/reglages', ['action' => 'hide_first_steps', '_return' => '/'], '/');
        self::assertResponseRedirects('/', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.first-steps');
        $this->client->request('GET', '/defis');
        self::assertSelectorExists('button[value="show_first_steps"]', 'shown again from the Défis page');
    }

    public function testTheSavingsRateChallengeFollowsTheRateTheUserChose(): void
    {
        $crawler = $this->client->request('GET', '/defis');
        $card = static fn(Crawler $page): Crawler => $page->filter('#defi-savings_rate');
        self::assertStringContainsString('choisissez le taux d\'épargne que vous visez', $card($crawler)->text(), 'no default rate');
        self::assertCount(0, $card($crawler)->filter('#savings-rate option[selected]'), 'none chosen');

        // Budget: €2,000 of incomes, €400 of savings planned (20 %) from October.
        $budgets = self::service(BudgetRepository::class);
        $budgets->saveHousehold(self::owner(), new Household([1 => 'Alex']));
        $category = $budgets->createCategory(self::owner(), 'Épargne', BudgetGroup::Savings, null);
        $line = $budgets->createLine(self::owner(), $category, 'Livret');
        $budgets->saveBudget(self::owner(), new MonthlyBudget(Month::fromString('2026-10'), [1 => 200_000], [$line => 40_000]));

        $this->submit('/defis/reglages', ['action' => 'savings_rate', 'taux' => '15', '_return' => '/defis'], '/defis');
        self::assertResponseRedirects('/defis', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Taux d\'épargne visé : 15 %.', $this->flashes());
        self::assertSame('15', $card($crawler)->filter('#savings-rate option[selected]')->attr('value'));
        self::assertStringContainsString('Encore 1 mois de suite dont le budget prévoit au moins 15 %', $card($crawler)->text(), 'October, and November carried over: two of the three months');
        self::assertSame('1 étoile sur 3', $card($crawler)->filter('.stars .visually-hidden')->text());

        // A rate that is not offered is not kept.
        $this->submit('/defis/reglages', ['action' => 'savings_rate', 'taux' => '12', '_return' => '/defis'], '/defis');
        $this->client->followRedirect();
        self::assertStringContainsString('Taux d\'épargne visé retiré.', $this->flashes());
        self::assertNull(self::service(GameRepository::class)->settings(self::owner())['savings_rate_target']);
    }

    public function testTheDashboardMeasuresTheFirstStepsOnly(): void
    {
        // August, September, October entered: the streak would earn its first star if the dashboard measured it.
        self::service(StatementRepository::class)->save(self::owner(), $this->livret, Month::fromString('2026-08'), 500_000);

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.first-steps');
        $onTheDashboard = self::service(GameRepository::class)->stars(self::owner());
        self::assertSame(['first_steps' => 1], $onTheDashboard, 'accounts created; the other challenges are left to the Défis page');

        $this->client->request('GET', '/defis');
        self::assertSame(1, self::service(GameRepository::class)->stars(self::owner())['streak'] ?? 0);
    }

    public function testTheNetWorthCardShowsTheFloorsWithALinkToTheChallenges(): void
    {
        self::service(GameRepository::class)->raise(self::owner(), Challenge::Streak, 3, '2026-11-01');
        self::service(GameRepository::class)->raise(self::owner(), Challenge::Budget, 2, '2026-11-01');

        // Before any measure of the pyramid (Défis page, monthly entry): the stars alone.
        $crawler = $this->client->request('GET', '/');
        self::assertSame('6 étoiles', trim($crawler->filter('.summary .summary-level a')->text()));
        self::service(GameRepository::class)->saveFloors(self::owner(), SaverStage::Organized, SaverStage::Organized);

        $crawler = $this->client->request('GET', '/');

        $level = $crawler->filter('.summary .summary-level a');
        self::assertSame('/defis', $level->attr('href'));
        self::assertStringContainsString('2 étages construits sur 5', $level->text(), 'the floor kept at the last measure');
        self::assertStringContainsString('6 étoiles', $level->text(), 'five kept, plus the first step of the account created');

        self::service(\Patrimeter\Application\Game\Game::class)->setEnabled(self::owner(), false);
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('.summary-level', 'challenges off');
    }

    public function testTheFirstStepsCardIsGoneOnceTheSixStarsAreKept(): void
    {
        self::service(GameRepository::class)->raise(self::owner(), Challenge::FirstSteps, 6, '2026-11-01');

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.first-steps');
    }

    /** Medal of a challenge: the button that opens its details. */
    private static function medal(Crawler $page, string $challenge): Crawler
    {
        return $page->filter("button[popovertarget=\"defi-$challenge\"].medal-button");
    }

    /** @return list<string> state of each floor, from its class */
    private static function states(Crawler $floors): array
    {
        return $floors->each(static fn(Crawler $floor): string => (string) preg_replace('/.*(is-(?:built|building|rebuild|upcoming)).*/', '$1', (string) $floor->attr('class')));
    }

    /** @return list<string> paragraphs of a window, without its buttons */
    private static function paragraphs(Crawler $window): array
    {
        return $window->filter('p:not(.actions)')->each(static fn(Crawler $paragraph): string => $paragraph->text());
    }
}
