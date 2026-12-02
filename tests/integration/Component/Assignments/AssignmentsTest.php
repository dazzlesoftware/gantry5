<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Assignments;

use Genesis\Component\Assignments\AbstractAssignments;
use Genesis\Component\Assignments\AssignmentFilter;
use Genesis\Component\Assignments\AssignmentsInterface;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Outline assignments: which outline a page uses. Every outline's assignments.yaml says
 * which pages it is assigned to ({type: {group: {item: true}}}); the platform describes the
 * current page with scores ({type: {group: {item: score}}}). The outline with the best
 * matching score is selected; the base outline otherwise.
 */
final class AssignmentsTest extends IntegrationTestCase
{
    /** The current page: the About menu item (nested under Company), in English. */
    public const PAGE = [
        'page' => ['mainmenu' => ['company' => 1, 'about' => 2]],
        'language' => ['languages' => ['en-GB' => 1]],
        'type' => ['types' => ['article' => 1]],
    ];

    public function testMatchesKeepOnlyTheAssignedItemsOfThePage(): void
    {
        $page = self::PAGE;
        $candidates = [
            'about' => ['page' => ['mainmenu' => ['about' => true]]],
            'company' => ['page' => ['mainmenu' => ['company' => true, 'contact' => true]]],
            'contact' => ['page' => ['mainmenu' => ['contact' => true]]],
            'all-pages' => ['page' => true],
            'everything' => true,
        ];

        $matches = (new AssignmentFilter())->matches($candidates, $page);

        self::assertSame(['page' => ['mainmenu' => ['about' => 2]]], $matches['about']);
        self::assertSame(['page' => ['mainmenu' => ['company' => 1]]], $matches['company']);
        self::assertArrayNotHasKey('contact', $matches, 'Not assigned to this page.');
        self::assertSame(['page' => self::PAGE['page']], $matches['all-pages'], 'A whole type assigned matches every page of it.');
        self::assertSame(self::PAGE, $matches['everything']);
    }

    public function testTheMostSpecificAssignmentWins(): void
    {
        $page = self::PAGE;
        $candidates = [
            'company' => ['page' => ['mainmenu' => ['company' => true]]],
            'about' => ['page' => ['mainmenu' => ['about' => true]]],
        ];

        $scores = (new AssignmentFilter())->scores($candidates, $page);

        self::assertSame(['about', 'company'], array_keys($scores));
        self::assertSame([2.0, 1.0], array_values($scores));
    }

    public function testLanguageAssignmentsBreakTiesAndEqualScoresAreAlphabetical(): void
    {
        $page = self::PAGE;
        $candidates = [
            'zulu' => ['page' => ['mainmenu' => ['about' => true]]],
            'alpha' => ['page' => ['mainmenu' => ['about' => true]]],
            'english' => ['page' => ['mainmenu' => ['about' => true]], 'language' => ['languages' => ['en-GB' => true]]],
        ];

        $scores = (new AssignmentFilter())->scores($candidates, $page);

        self::assertSame(['english', 'alpha', 'zulu'], array_keys($scores), 'Language +0.01, then alphabetical.');
    }

    public function testScoreMethods(): void
    {
        $filter = new AssignmentFilter();
        $matches = ['a' => ['x' => 2, 'y' => 3], 'b' => ['z' => 4]];

        self::assertSame(4.0, $filter->getScore($matches, 'max'));
        self::assertSame(2.0, $filter->getScore($matches, 'min'));
        self::assertSame(9.0, $filter->getScore($matches, 'sum'));
        self::assertSame(24.0, $filter->getScore($matches, 'mul'));
        self::assertSame(1.0, $filter->getScore($matches, 'or'));
        self::assertSame(4.0, $filter->getScore($matches, 'unknown'), 'Unknown methods use max.');
    }

    public function testACustomFilterCanRejectAMatch(): void
    {
        $page = self::PAGE;
        $candidates = ['about' => ['page' => ['mainmenu' => ['about' => true]]]];

        $matches = (new AssignmentFilter())->matches($candidates, $page, static fn (): bool => false);

        self::assertSame([], $matches);
    }

    /**
     * Saving normalises the posted assignments (checkbox values to booleans, unchecked and
     * empty groups removed), and the page selects the assigned outline. The base outline
     * and system outlines are never selected by assignments.
     */
    public function testSavedAssignmentsSelectTheOutlineOfThePage(): void
    {
        $this->bootTheme();
        foreach (['about', 'company', '_error'] as $outline) {
            $this->siteFile("theme/config/{$outline}/index.yaml", "name: {$outline}\n");
        }

        (new TestAssignments('about'))->save(['page' => ['mainmenu' => ['about' => '1', 'contact' => '0'], 'footer' => ['x' => '']], 'language' => []]);
        (new TestAssignments('company'))->save(['page' => ['mainmenu' => ['company' => 1]]]);
        $this->siteFile('theme/config/_error/assignments.yaml', Yaml::dump(['page' => ['mainmenu' => ['about' => true]]]));
        $this->siteFile('theme/config/default/assignments.yaml', Yaml::dump(['page' => true]));

        self::assertSame(
            ['page' => ['mainmenu' => ['about' => true]], 'language' => [], 'type' => []],
            Yaml::parseFile($this->site . '/theme/config/about/assignments.yaml'),
            'Unchecked items and empty groups are not saved.'
        );

        $assignments = new TestAssignments();
        self::assertSame(['about' => 2.0, 'company' => 1.0], $assignments->scores());
        self::assertSame('about', $assignments->select());

        TestAssignments::$currentPage = ['page' => ['mainmenu' => ['contact' => 1]]] + self::PAGE;
        self::assertSame('default', (new TestAssignments())->select(), 'No outline assigned: the base outline.');
    }

    public function testFilterMinimisesEmptyTypes(): void
    {
        $filtered = (new TestAssignments())->filter(['page' => ['mainmenu' => ['about' => '0']], 'language' => '1'], true);

        self::assertSame(['language' => true], $filtered);
    }

    /**
     * A whole group assigned matches all its items; a group set to false matches nothing.
     */
    public function testWholeGroupAssignments(): void
    {
        $page = self::PAGE;
        $matches = (new AssignmentFilter())->matches([
            'group' => ['page' => ['mainmenu' => true]],
            'off' => ['page' => ['mainmenu' => false]],
        ], $page);

        self::assertSame(['group' => ['page' => ['mainmenu' => ['company' => 1, 'about' => 2]]]], $matches);
    }

    /**
     * The assignments object: matches of the saved outlines, the form types from the
     * platform's assignment classes, the page rules and the default extra options.
     */
    public function testAssignmentTypesAndPageRules(): void
    {
        $this->bootTheme();
        $this->siteFile('theme/config/about/index.yaml', "name: about\n");
        (new TestAssignments('about'))->set(['page' => ['mainmenu' => ['about' => true], 'footer' => '1']]);

        self::assertSame(
            ['page' => ['mainmenu' => ['about' => true], 'footer' => true], 'language' => [], 'type' => []],
            Yaml::parseFile($this->site . '/theme/config/about/assignments.yaml'),
            'Whole groups are saved as booleans.'
        );
        self::assertSame(['about' => ['page' => ['mainmenu' => ['about' => 2]]]], (new TestAssignments())->matches());

        $typed = new TypedAssignments('about');
        self::assertSame(['page' => ['configuration' => 'about']], $typed->get(), 'The form lists the rules of each type class.');
        self::assertSame(['page' => ['rules' => ['mainmenu' => ['home' => 1]]]], $typed->getPage());
        self::assertSame('default', $typed->getAssignment());
        $typed->setAssignment('anything');
        self::assertSame([], $typed->assignmentOptions());

        $missing = new MissingTypeAssignments();
        try {
            $missing->getTypes();
            self::fail('A missing assignment type was accepted.');
        } catch (\RuntimeException $e) {
            self::assertSame("Assignment type 'nosuchtype' is missing", $e->getMessage());
        }
        $this->expectExceptionObject(new \RuntimeException('Assignment type nosuchtype is missing'));
        $missing->getPage();
    }

    /**
     * The shared fallback assignments (platforms have their own) have no types and no page.
     */
    public function testFrameworkFallbackHasNoAssignments(): void
    {
        $this->bootTheme();
        $assignments = new \Genesis\Framework\Assignments('default');

        self::assertSame([], $assignments->types());
        self::assertSame([], $assignments->page());
        self::assertSame([], $assignments->get());
        self::assertSame([], $assignments->getPage());
    }

    protected function tearDown(): void
    {
        TestAssignments::$currentPage = self::PAGE;
        parent::tearDown();
    }
}

/**
 * An assignment type class (like the platforms' Assignments<Type> classes).
 */
final class TestPageRules implements AssignmentsInterface
{
    public function getRules(): array
    {
        return ['rules' => ['mainmenu' => ['home' => 1]]];
    }

    public function listRules(?string $configuration): array
    {
        return ['configuration' => $configuration];
    }
}

/**
 * Assignments whose types are given by class name.
 */
final class TypedAssignments extends AbstractAssignments
{
    public function types(): array
    {
        return [TestPageRules::class => 'page'];
    }
}

/**
 * Assignments with a type that has no class (\Genesis\<platform>\Assignments\Assignments<Type>).
 */
final class MissingTypeAssignments extends AbstractAssignments
{
    public function types(): array
    {
        return ['nosuchtype'];
    }
}

/**
 * Assignments of a test platform: the page is TestAssignments::$currentPage.
 */
final class TestAssignments extends AbstractAssignments
{
    public static array $currentPage = AssignmentsTest::PAGE;

    public function types(): array
    {
        return ['page', 'language', 'type'];
    }

    public function getPage(): array
    {
        return static::$currentPage;
    }
}
