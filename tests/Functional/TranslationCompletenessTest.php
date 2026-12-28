<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Doctrine\DBAL\Connection;
use Patrimeter\Application\Game\ChallengeCard;
use Patrimeter\Application\PortfolioService;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\ChallengeResult;
use Patrimeter\Domain\Game\EntryMonthState;
use Patrimeter\Domain\Game\FirstStep;
use Patrimeter\Domain\Game\FloorState;
use Patrimeter\Domain\Game\SaverStage;
use Patrimeter\Domain\Game\StarAction;
use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Goal\GoalStatus;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Simulation\CreditExample;
use Patrimeter\Domain\WealthDistribution;
use Patrimeter\Domain\WorldWealthDistribution;
use Patrimeter\Http\HistoryChart;
use Patrimeter\Security\AuthJournal;
use Patrimeter\Tests\Support\PageLanguage;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Interface in French (source language) and in English: every text of the interface has its English translation.
 * The texts found in the templates and the code (trans filter, t(), constraints) are checked by debug:translation;
 * the labels built at run time (levels, account types, budget groups, log, periods, sources) are checked one by one.
 */
final class TranslationCompletenessTest extends KernelTestCase
{
    public function testEveryExtractedMessageHasAnEnglishTranslation(): void
    {
        $application = new Application(self::bootKernel());
        foreach (['messages', 'validators'] as $domain) {
            $tester = new CommandTester($application->find('debug:translation'));
            $tester->execute(['locale' => 'en', '--only-missing' => true, '--domain' => $domain]);

            self::assertSame(0, $tester->getStatusCode(), "Traductions anglaises manquantes ($domain) :\n" . $tester->getDisplay());
        }
    }

    /**
     * "(condition ? 'A' : 'B')|trans" escapes the extraction: neither A nor B would be checked. Each text carries its
     * own trans filter ("condition ? 'A'|trans : 'B'|trans").
     */
    public function testTemplatesNeverTranslateAComputedString(): void
    {
        $finder = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($finder as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $content = (string) file_get_contents($file->getPathname());
            self::assertDoesNotMatchRegularExpression("/'\\)\\|trans/", $content, $file->getPathname());
        }
    }

    /**
     * A constraint message built before being translated (sprintf, concatenation) escapes the extraction and the
     * translator: it would stay in French. The values go through Symfony's parameters ({{ limit }}…).
     */
    public function testConstraintMessagesAreNeverComputed(): void
    {
        $finder = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($finder as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $content = (string) file_get_contents($file->getPathname());
            self::assertDoesNotMatchRegularExpression('/[mM]essage:\s*(?:sprintf\(|[\'"][^\'"]*[\'"]\s*\.)/', $content, $file->getPathname());
        }
    }

    /**
     * The messages of ValidationFailed are translated on display: one built with a name or a number (concatenation, sprintf,
     * "$variable") would miss its translation; what varies goes in its parameters. Each message written in the code
     * has its English translation.
     */
    public function testValidationMessagesAreTranslatedAndNeverComputed(): void
    {
        $catalogue = $this->catalogue();
        $finder = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS));
        $checked = 0;
        foreach ($finder as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $content = (string) file_get_contents($file->getPathname());
            preg_match_all('/new ValidationFailed\(\[(.*?)\]/s', $content, $calls);
            foreach ($calls[1] as $errors) {
                self::assertDoesNotMatchRegularExpression('/=>\s*(?:sprintf\(|"[^"]*\$|\'(?:[^\'\\\\]|\\\\.)*\'\s*\.)/', $errors, $file->getPathname());
                preg_match_all('/=>\s*\'((?:[^\'\\\\]|\\\\.)*)\'/', $errors, $messages);
                foreach ($messages[1] as $message) {
                    $message = str_replace("\\'", "'", $message);
                    self::assertTrue($catalogue->defines($message) || $catalogue->defines($message, 'validators'), $file->getFilename() . ' : ' . $message);
                    ++$checked;
                }
            }
        }
        self::assertGreaterThan(30, $checked);
    }

    /**
     * A sentence written in the code, whatever the way it reaches a page, has its English translation. Left out: what only
     * the administrator of the server reads (commands, logs, alerts, internal errors), the API and the MCP, which speak
     * French, and two examples given in both languages (model of the CSV file, demonstration).
     */
    public function testEverySentenceOfTheCodeHasItsTranslation(): void
    {
        $catalogue = $this->catalogue();
        $untranslated = [];
        foreach (new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS)), '~/src/(?!Command/|Application/Mcp/|Controller/Api/|Security/Api/|Infrastructure/(?:Mail/AlertMailHandler|Supervision/)|Http/InsecureCookieWatch|Controller/SupervisionController).*\.php$~') as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $tokens = array_values(array_filter(\PhpToken::tokenize((string) file_get_contents($file->getPathname())), static fn(\PhpToken $token): bool => !$token->isIgnorable()));
            foreach ($tokens as $index => $token) {
                $text = $token->is(T_CONSTANT_ENCAPSED_STRING) ? stripcslashes(substr($token->text, 1, -1)) : '';
                // Two words at least, neither SQL nor SVG.
                if (preg_match('/\pL[^\pL]*\s[^\pL]*\pL/u', trim($text)) !== 1 || preg_match('/\A\s*(?:<|[A-Z]{4,} )| = \?/', $text) === 1 || PageLanguage::countForeign($text, 'en') === 0 || self::isDefined($catalogue, $text)) {
                    continue;
                }
                $before = implode('', array_map(static fn(\PhpToken $token): string => $token->text, array_slice($tokens, max(0, $index - 6), min(6, $index))));
                // Never displayed: an error of the program, a log, the description of a command.
                if (preg_match('/(?:(?<!CustomUserMessageAuthentication)Exception|DecryptionFailed|NotFound|parent::__construct)\((?:sprintf\()?$|logger->\w+\($|description:$/', $before) !== 1) {
                    $untranslated[] = $file->getFilename() . ': ' . $text;
                }
            }
        }
        $untranslated = array_diff($untranslated, ['PortfolioService.php: ' . PortfolioService::PROJECTION_NOTICE]);
        // The order of the files depends on the disk.
        sort($untranslated);
        self::assertSame(['CsvImport.php: Crédit appartement', 'DemoPortfolio.php: Crédit résidence'], $untranslated);
    }

    /**
     * "de" is written "d’" before a name or a month that starts with a vowel: a sentence takes the complement whole,
     * %of_name% (name_of, OfName) or %of_month% (month_of). Only a figure or a file may follow "de" itself.
     */
    public function testNoSentenceForgetsTheElision(): void
    {
        $figures = 'amount|before|count|current|file|from|gap|inflation|min|minutes|percent|recommended|share|start|target|to|year';
        foreach (array_keys($this->catalogue()->all('messages') + $this->catalogue()->all('validators')) as $sentence) {
            self::assertDoesNotMatchRegularExpression("/\\b(?:de|que) %(?!(?:$figures)%)/iu", (string) $sentence);
        }
    }

    /** What nothing displays any more leaves the translations too. */
    public function testEveryTranslationIsUsed(): void
    {
        $code = '';
        foreach (['src', 'templates', 'migrations'] as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . "/$directory", \FilesystemIterator::SKIP_DOTS)) as $file) {
                self::assertInstanceOf(\SplFileInfo::class, $file);
                $code .= file_get_contents($file->getPathname());
            }
        }
        foreach (['messages', 'validators', 'levels', 'account_types'] as $domain) {
            // The files of Patrimeter: the catalogue also holds the messages of Symfony.
            $texts = Yaml::parseFile(\dirname(__DIR__, 2) . "/translations/$domain.en.yaml");
            self::assertIsArray($texts);
            $unused = array_filter(array_map(strval(...), array_keys($texts)), static fn(string $text): bool => !str_contains($code, "'" . addcslashes($text, "'\\") . "'")
                && !str_contains($code, '"' . addcslashes($text, '"\\') . '"') && !str_contains($code, "'" . str_replace("'", "''", $text) . "'"));
            self::assertSame([], array_values($unused), $domain);
        }
    }

    public function testRuntimeLabelsHaveAnEnglishTranslation(): void
    {
        $catalogue = $this->catalogue();
        foreach (Level::cases() as $level) {
            self::assertTrue($catalogue->defines($level->label(), 'levels'), $level->label());
            self::assertTrue($catalogue->defines($level->shortLabel(), 'levels'), $level->shortLabel());
        }
        /** @var list<string> $types */
        $types = self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT label FROM account_types');
        self::assertCount(54, $types);
        foreach ($types as $type) {
            self::assertTrue($catalogue->defines($type, 'account_types'), $type);
        }
        $labels = [
            ...array_map(static fn(BudgetGroup $group): string => $group->label(), BudgetGroup::cases()),
            ...array_map(static fn(GoalStatus $status): string => $status->label(), GoalStatus::cases()),
            ...array_map(static fn(GoalScope $scope): string => $scope->label(), GoalScope::cases()),
            ...array_merge(...array_map(static fn(CreditExample $example): array => [$example->label(), $example->rule()], CreditExample::cases())),
            ...array_column(HistoryChart::PERIODS, 0),
            ...self::journalLabels(),
            WealthDistribution::SOURCE, WealthDistribution::REFERENCE,
            WorldWealthDistribution::SOURCE, WorldWealthDistribution::REFERENCE,
            ...self::gameLabels(),
        ];
        foreach ($labels as $label) {
            self::assertTrue($catalogue->defines($label), $label);
        }
    }

    public function testPlaceholdersAndPluralsMatchTheFrenchSource(): void
    {
        foreach (['messages', 'validators', 'levels', 'account_types'] as $domain) {
            foreach ($this->catalogue()->all($domain) as $french => $english) {
                $french = (string) $french;
                self::assertIsString($english);
                preg_match_all('/%[a-z_]+%|\{\{ [a-z_]+ \}\}/', $french, $expected);
                preg_match_all('/%[a-z_]+%|\{\{ [a-z_]+ \}\}/', $english, $actual);
                self::assertEqualsCanonicalizing(array_unique($expected[0]), array_unique($actual[0]), "Paramètres de « $french »");
                self::assertSame(substr_count($french, '|'), substr_count($english, '|'), "Pluriel de « $french »");
            }
        }
    }

    private static function isDefined(MessageCatalogueInterface $catalogue, string $text): bool
    {
        foreach (['messages', 'validators', 'levels', 'account_types'] as $domain) {
            if ($catalogue->defines($text, $domain)) {
                return true;
            }
        }

        return false;
    }

    private function catalogue(): MessageCatalogueInterface
    {
        return self::getContainer()->get(TranslatorInterface::class)->getCatalogue('en');
    }

    /** @return list<string> texts of the challenges, their families, the stages, the levels and the first steps */
    private static function gameLabels(): array
    {
        $labels = [];
        foreach (Challenge::cases() as $challenge) {
            array_push($labels, $challenge->title(), $challenge->description(), $challenge->progressLabel(), $challenge->missingLabel(), $challenge->leftLabel());
            $unavailable = $challenge->unavailableLabel();
            if ($unavailable !== null) {
                $labels[] = $unavailable;
            }
        }
        foreach (StarAction::cases() as $action) {
            array_push($labels, $action->button(), $action->sentence() ?? $action->button());
        }
        foreach (SaverStage::cases() as $stage) {
            array_push($labels, $stage->label(), $stage->requirement());
            $measure = $stage->measureLabel();
            if ($measure !== null) {
                $labels[] = $measure;
            }
        }
        $firstSteps = new ChallengeResult(Challenge::FirstSteps, 0, [1, 2, 3, 4, 5]);
        foreach (range(0, 4) as $stars) {
            $labels[] = (string) (new ChallengeCard($firstSteps, $stars))->nextStarLabel();
        }

        return [
            ...$labels,
            ...array_map(static fn(FloorState $state): string => $state->label(), FloorState::cases()),
            ...array_map(static fn(EntryMonthState $state): string => $state->label(), EntryMonthState::cases()),
            ...array_map(static fn(FirstStep $step): string => $step->label(), FirstStep::cases()),
        ];
    }

    /** @return list<string> labels of the sign-in log (AuthJournal::LABELS, private) */
    private static function journalLabels(): array
    {
        $labels = (new \ReflectionClassConstant(AuthJournal::class, 'LABELS'))->getValue();
        self::assertIsArray($labels);

        return array_values(array_filter($labels, is_string(...)));
    }
}
