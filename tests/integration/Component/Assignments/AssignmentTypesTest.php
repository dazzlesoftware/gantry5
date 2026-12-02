<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Assignments;

use Genesis\Component\Assignments\AbstractAssignments;
use Genesis\Tests\Integration\Component\Assignments\Fixture\LanguageRules;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The assignment types of a platform (AbstractAssignments::types()): the rules shown in the
 * administration (getTypes()), the current page (getPage()) and saving through set().
 */
final class AssignmentTypesTest extends IntegrationTestCase
{
    public function testTypesListTheirRules(): void
    {
        $assignments = new FixtureAssignments('about');

        $expected = [
            'page' => [['label' => 'Main Menu', 'items' => [['name' => 'about', 'label' => 'About (about)']]]],
            'language' => [['label' => 'Languages', 'items' => [['name' => 'en-GB', 'label' => 'English']]]],
        ];
        self::assertSame($expected, $assignments->getTypes());
        self::assertSame($expected, $assignments->get());
    }

    public function testTheCurrentPageComesFromTheTypes(): void
    {
        self::assertSame(
            ['page' => ['mainmenu' => ['about' => 2]], 'language' => ['languages' => ['en-GB' => 1]]],
            (new FixtureAssignments())->getPage()
        );
    }

    public function testAMissingTypeIsAnError(): void
    {
        $assignments = new FixtureAssignments();
        $assignments->extra = ['menu'];

        try {
            $assignments->getTypes();
            self::fail('A missing type is an error.');
        } catch (\RuntimeException $e) {
            self::assertSame("Assignment type 'menu' is missing", $e->getMessage());
        }

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Assignment type menu is missing');
        $assignments->getPage();
    }

    public function testSetSavesAndMatchesUseThePageOfThePlatform(): void
    {
        $this->bootTheme();
        $this->siteFile('theme/config/about/index.yaml', "name: about\n");
        $this->siteFile('theme/config/english/index.yaml', "name: english\n");
        $this->siteFile('theme/config/english/assignments.yaml', Yaml::dump(['language' => ['languages' => ['en-GB' => true]]]));

        (new FixtureAssignments('about'))->set(['page' => ['mainmenu' => ['about' => 'on', 'contact' => 0]], 'language' => true, 'custom' => 'x']);

        self::assertSame(
            ['page' => ['mainmenu' => ['about' => true]], 'language' => true, 'custom' => true],
            Yaml::parseFile($this->site . '/theme/config/about/assignments.yaml'),
            'Whole types assigned are booleans.'
        );

        $assignments = new FixtureAssignments();
        self::assertSame(
            [
                'about' => ['page' => ['mainmenu' => ['about' => 2]], 'language' => ['languages' => ['en-GB' => 1]]],
                'english' => ['language' => ['languages' => ['en-GB' => 1]]],
            ],
            $assignments->matches()
        );
        self::assertSame(['english' => ['language' => ['languages' => ['en-GB' => 1]]]], $assignments->matches(['english' => ['language' => ['languages' => ['en-GB' => true]]]]));
        self::assertSame(['about'], array_keys($assignments->scores(['about' => ['page' => true]])));
    }

    public function testFilterKeepsGroupsAssignedAsAWhole(): void
    {
        self::assertSame(
            ['page' => ['mainmenu' => true, 'footer' => false], 'language' => []],
            (new FixtureAssignments())->filter(['page' => ['mainmenu' => '1', 'footer' => '', 'empty' => []]])
        );
    }

    public function testDefaultAssignmentSettings(): void
    {
        $assignments = new FixtureAssignments();
        $assignments->setAssignment('anything');

        self::assertSame('default', $assignments->getAssignment());
        self::assertSame([], $assignments->assignmentOptions());
    }
}

/**
 * Assignments of a platform with real assignment type classes.
 */
final class FixtureAssignments extends AbstractAssignments
{
    /** @var list<string> */
    public array $extra = [];

    protected string $platform = 'Tests\\Integration\\Component\\Assignments\\Fixture';

    public function types(): array
    {
        return array_merge(['page', LanguageRules::class => 'language'], $this->extra);
    }
}
