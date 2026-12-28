<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Budget\HouseholdBudget;
use Patrimeter\Application\Transfer\DataTransfer;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Http\LocalePreference;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Security\Vault\Vault;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\PageLanguage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * No page mixes two languages, whatever the moment the language is chosen: every page of the demonstration is read, opened
 * in one language then displayed in the other, and the names that Patrimeter gave itself follow (GivenNames). The other
 * pages (sign-in, administration, errors…) are read in both languages by PageSnapshotTest.
 */
final class PageLanguageTest extends FunctionalTestCase
{
    /** First names of the example household: people keep theirs in any language. */
    private const array PEOPLE = ['Camille', 'Julien', 'Léa', 'Sam', 'Alex', 'Emma'];

    /** @return iterable<string, array{string, string}> language of the browser, then the one chosen in the menu */
    public static function languages(): iterable
    {
        yield 'opened in French' => ['fr', 'fr'];
        yield 'opened in English' => ['en', 'en'];
        yield 'opened in English, then French' => ['en', 'fr'];
        yield 'opened in French, then English' => ['fr', 'en'];
    }

    #[DataProvider('languages')]
    public function testTheWholeDemonstrationIsInTheLanguageChosen(string $browser, string $chosen): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', $browser);
        $this->submit('/demo', [], '/connexion');
        if ($chosen !== $browser) {
            $this->submit('/langue', ['locale' => $chosen, '_return' => '/budget']);
        }
        self::assertStringContainsString('>Livret A</a>', $this->client->request('GET', '/comptes')->filter('main')->html(), 'a proper noun, kept as it is');
        $language = $this->language();
        $read = 0;
        foreach ($this->followEveryLink() as $path => $page) {
            if ($this->client->getResponse()->isSuccessful() && str_starts_with((string) $this->client->getResponse()->headers->get('Content-Type'), 'text/html')) {
                self::assertSame($chosen, $page->filter('html')->attr('lang'), $path);
                self::assertSame([], $language->foreignTexts($this->body(), self::PEOPLE), $path);
                ++$read;
            }
        }
        self::assertGreaterThan(50, $read);
    }

    /** "de" is elided before a vowel, for people and months alike: d’Emma, d’octobre. */
    public function testFrenchElidesBeforeANameOrAMonth(): void
    {
        self::clock()->modify('2026-10-15 12:00:00');
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'en');
        $this->submit('/demo', [], '/connexion');
        $this->submit('/langue', ['locale' => 'fr', '_return' => '/budget']);
        $elided = 0;
        foreach ($this->followEveryLink() as $path => $page) {
            $text = html_entity_decode($this->body());
            self::assertDoesNotMatchRegularExpression('/\b(?:de|que) (?=(?:Alex|Emma|avril|août|octobre)\b)/ui', $text, $path);
            $elided += (int) preg_match_all('/\bd’(?=(?:Alex|Emma|octobre)\b)/u', $text);
        }
        self::assertGreaterThan(20, $elided);
    }

    /** The names suggested to a user follow too, and nothing else changes: neither what is tied to them, nor the user's words. */
    public function testAUsersOwnNamesNeverChange(): void
    {
        $this->logIn();
        $owner = self::owner();
        $account = self::createAccount('Compte courant', 'compte_courant');
        self::createAccount('Vacances', 'livret_a');
        self::service(HouseholdBudget::class)->saveHousehold($owner, new Household([1 => 'Flo'], [1 => 'Eva'], 4, 2), 'fr');
        $budgets = self::service(BudgetRepository::class);
        $budgets->createLine($owner, $budgets->createCategory($owner, 'Animaux', BudgetGroup::Wants, 1), 'Croquettes', 1, $account);
        foreach (['Indépendance financière', 'Tour du monde'] as $goal) {
            $this->submit('/saisie/objectifs/nouveau', ['name' => $goal, 'target' => '50000', 'target_month' => '2040-06', 'scope' => 'accounts', 'accounts' => [(string) $account]], '/saisie/objectifs/nouveau');
        }
        $french = self::service(DataTransfer::class)->export($owner);

        $this->submit('/langue', ['locale' => 'en', '_return' => '/']);
        $english = self::service(DataTransfer::class)->export($owner);
        $translator = static::getContainer()->get(TranslatorInterface::class);
        $suggested = array_map(static fn(TranslatableMessage $name): string => $name->trans($translator, 'en'), HouseholdBudget::suggestedNames());
        self::assertSame([], array_diff([...$suggested, 'Current account', 'Financial independence'], self::names($english)));
        self::assertSame([], array_diff(['Vacances', 'Animaux', 'Croquettes', 'Eva', 'Tour du monde'], self::names($english)), 'the words of the user');
        $nameless = static fn(array $data): string => (string) preg_replace('/"name":"(?:[^"\\\\]|\\\\.)*"/', '"name":""', json_encode($data, JSON_THROW_ON_ERROR));
        self::assertSame($nameless($french), $nameless($english), 'only names have changed');

        $this->submit('/langue', ['locale' => 'fr', '_return' => '/']);
        self::assertSame($french, self::service(DataTransfer::class)->export($owner), 'back to French, everything is as it was');
    }

    /** The language is chosen even when the data cannot be opened: the names wait for the next choice. */
    public function testLockedDataDoNotPreventFromChoosingALanguage(): void
    {
        $this->logIn();
        $this->client->getCookieJar()->expire(Vault::COOKIE);
        $this->submit('/langue', ['locale' => 'en', '_return' => '/'], '/deverrouiller');
        self::assertResponseRedirects('/');
        self::assertSame('en', $this->client->getCookieJar()->get(LocalePreference::COOKIE)?->getValue());
    }

    /** What the check must see, and what it must leave alone. */
    public function testTheCheckReadsEverythingAPageSays(): void
    {
        $language = $this->language();
        $page = static fn(string $lang, string $body): string => "<!doctype html><html lang=\"$lang\"><head><meta charset=\"utf-8\"><title>Patrimeter</title></head><body>$body</body></html>";
        foreach ([
            '<p>Housing</p>', '<p>Housing · 850 €</p>', '<p>Your household</p>', '<a title="Current account">1</a>', '<input value="Emergency savings">',
            '<svg><title>Leisure</title></svg>', '<script type="application/json">{"label": "Net worth"}</script>', '<p>€12.50</p>', '<p>12%</p>', '<p>5 March 2026</p>',
        ] as $english) {
            self::assertCount(1, $language->foreignTexts($page('fr', $english)), $english);
        }
        foreach ([
            '<p>Logement</p>', '<p>Logement · €850</p>', '<p>Votre foyer</p>', '<img alt="Compte courant">', '<option label="Énergie">1</option>',
            '<template><p>Loisirs</p></template>', '<p>Net worth : €10</p>', '<p>“Rent” or « Rent »</p>', '<p>12,50 €</p>', '<p>12 %</p>', '<p>5 mars 2026</p>',
        ] as $french) {
            self::assertCount(1, $language->foreignTexts($page('en', $french)), $french);
        }
        self::assertSame([], $language->foreignTexts($page('fr', '<button lang="en">English</button><code>net_worth</code><h3 translate="no">Account</h3><p>Logement, PEA, 11 Go, moi@example.org</p>')));
        self::assertSame([], $language->foreignTexts($page('en', '<button lang="fr">Français</button><p>Housing, PEA, Livret A</p><p>Zoé: €10</p>'), ['Zoé']));
    }

    /**
     * @param array<string, mixed> $data export of a user
     *
     * @return list<string> every name it holds, in its order
     */
    private static function names(array $data): array
    {
        $names = [];
        array_walk_recursive($data, static function (mixed $value, int|string $key) use (&$names): void {
            if ($key === 'name' && is_string($value)) {
                $names[] = $value;
            }
        });

        return $names;
    }

    private function language(): PageLanguage
    {
        return new PageLanguage(static::getContainer()->get(TranslatorInterface::class)->getCatalogue('en'));
    }
}
