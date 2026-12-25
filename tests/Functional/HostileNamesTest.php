<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Demo\DemoPortfolio;
use Patrimeter\Application\Family\FamilyPortfolio;
use Patrimeter\Application\Transfer\DataTransfer;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;

/**
 * A name typed by a user, or read from a file they were given, stays a text on every page. A robot follows all the links
 * of an account where everything that has a name (accounts, properties, people, budget, goals, indicators, scenarios,
 * member of the family, token) bears an HTML element, after what would end the attribute or the script around it.
 */
final class HostileNamesTest extends FunctionalTestCase
{
    private const string NAME = '"\'></script><img src=x>';

    public function testNoNameIsEverReadAsHtml(): void
    {
        $this->nameEverythingAfterAnElement();
        $this->logIn();
        // The only page that a link does not lead to: a new token, displayed once.
        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/securite/agents-ia'], '/securite/agents-ia');
        $this->submit('/securite/jetons', ['name' => self::NAME, 'days' => '30'], '/securite/agents-ia');
        $naming = ['/securite/jetons' => $this->namesAreTexts('/securite/jetons')];
        foreach ($this->followEveryLink() as $path => $page) {
            $naming[$path] = $this->client->getResponse()->isSuccessful() && $this->namesAreTexts($path);
            // The results that the page asks for again on its own (simulation.js).
            $form = $page->filter('form[data-results-url]');
            if (count($form) > 0) {
                $results = (string) $form->attr('data-results-url');
                $this->client->request('POST', $results, $form->form()->getPhpValues());
                $naming["$results ($path)"] = $this->namesAreTexts($results);
            }
        }
        self::assertGreaterThan(80, count(array_filter($naming)), 'pages on which one of these names is displayed');
    }

    /** Checks the page received, and tells whether one of the names is displayed there. */
    private function namesAreTexts(string $path): bool
    {
        self::assertResponseIsSuccessful($path);
        self::assertStringNotContainsString('<img src=x', $this->body(), "$path reads a name as HTML");

        return str_contains($this->body(), 'img src=x');
    }

    /** The data of the demonstration, with scenarios and a member of the family, imported under these names. */
    private function nameEverythingAfterAnElement(): void
    {
        $model = TestUsers::create(static::getContainer(), 'modele@example.org');
        TestUsers::unlock(static::getContainer(), $model);
        self::service(DemoPortfolio::class)->seed($model, 'fr', 1);
        $data = self::service(DataTransfer::class)->export($model);
        $data['indicators'] = [['name' => '', 'levels' => ['actions'], 'account_refs' => [], 'share_of_net_worth' => true]];
        $data['scenarios'] = [['name' => '', 'adult' => 1, 'periods' => [['monthly_cents' => 120_000, 'months' => 6]], 'after_cents' => 100_000, 'pause_savings' => true, 'wants_cut_percent' => 20]];
        $data['projections'] = [[
            'name' => '', 'horizon_years' => 20, 'monthly_saving_cents' => 50_000, 'returns_bps' => [], 'inflation_bps' => 200, 'withdrawal_rate_bps' => 400,
            'pensions' => [], 'events' => [['name' => '', 'year' => 2030, 'amount_cents' => 1_000_000, 'level' => 'actions']],
        ]];
        $data['credits'] = [['name' => '', 'price_cents' => 25_000_000, 'down_payment_cents' => 5_000_000, 'months' => 240, 'rate_bps' => 350, 'value_change_bps' => 100]];
        array_walk_recursive($data, static function (mixed &$value, int|string $key): void {
            $value = $key === 'name' ? self::NAME : $value;
        });
        self::assertIsArray($data['budget']);
        $data['budget']['adults'] = [self::NAME, 'B' . self::NAME];
        $file = json_encode($data, JSON_THROW_ON_ERROR);

        $owner = self::owner();
        TestUsers::unlock(static::getContainer(), $owner);
        self::service(DataTransfer::class)->import($owner, $file);
        self::service(FamilyPortfolio::class)->import($owner, null, self::NAME, $file);
    }
}
