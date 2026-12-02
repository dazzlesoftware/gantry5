<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Fields;

use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The field type `checkboxes.checkboxes` (one checkbox per option) saved through the
 * administration. It could not be saved: its checkboxes shared one name (`name[]`) and the
 * save script posts one value per name, a checkbox as 0/1. The checked options are now kept as
 * JSON in one hidden input (`name[_json]`, updated by fields/checkboxes.js, tested in
 * tests/js/admin/fields/checkboxes.test.js), so the saved value is a list of the checked keys
 * or, with `use: keys`, a map of every option to true/false (the stored format of upstream).
 */
final class CheckboxesFieldTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private const OPTIONS = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday'];

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = $this->site . '/theme/config';
        $this->siteFile('theme/blueprints/page/week.yaml', Yaml::dump(['name' => 'Week', 'type' => 'global', 'form' => ['fields' => [
            'days' => ['type' => 'checkboxes.checkboxes', 'label' => 'Days', 'default' => ['mon'], 'options' => self::OPTIONS],
            'flags' => ['type' => 'checkboxes.checkboxes', 'label' => 'Flags', 'use' => 'keys', 'options' => self::OPTIONS],
        ]]], 10));
        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump(['version' => 3, 'preset' => ['name' => 'test'], 'layout' => ['/header/' => []]], 10));
        $this->nextRequest();
    }

    public function testTheCheckedOptionsAreSavedAndShownAgain(): void
    {
        $form = new FormSubmission($this->adminRequest('GET', 'configurations/default/page')->getContent());
        self::assertSame(['mon'], $form->posted()['page']['week']['days'], 'The default is posted unchanged.');
        self::assertSame(['mon'], $this->checked($form, 'days'));
        self::assertSame(0, $form->xpath()->query("//input[@type='checkbox'][@data-checkboxes-field][@name]")->length, 'The checkboxes post nothing themselves.');

        // The administrator checks Tuesday and Wednesday and unchecks Monday (fields/checkboxes.js).
        $pairs = $form->pairs();
        $pairs['page[week][days][_json]'] = '["tue","wed"]';
        $pairs['page[week][flags][_json]'] = '{"mon":false,"tue":true,"wed":false}';
        $this->nextRequest();
        $this->adminRequest('POST', 'configurations/default/page', ['page' => ['week' => $this->post($pairs)['page']['week']]]);

        $saved = Yaml::parseFile("{$this->config}/default/page/week.yaml");
        self::assertSame(['tue', 'wed'], $saved['days']);
        self::assertSame(['mon' => false, 'tue' => true, 'wed' => false], $saved['flags']);

        $this->nextRequest();
        $form = new FormSubmission($this->adminRequest('GET', 'configurations/default/page')->getContent());
        self::assertSame(['tue', 'wed'], $this->checked($form, 'days'));
        self::assertSame(['tue'], $this->checked($form, 'flags'));
        self::assertSame(['tue', 'wed'], $form->posted()['page']['week']['days'], 'Saving again keeps the value.');
        self::assertSame(['mon' => false, 'tue' => true, 'wed' => false], $form->posted()['page']['week']['flags']);
    }

    public function testNothingCheckedIsSavedAsAnEmptyList(): void
    {
        $this->adminRequest('POST', 'configurations/default/page', ['page' => ['week' => ['days' => ['_json' => '[]']]]]);
        $this->nextRequest();

        $form = new FormSubmission($this->adminRequest('GET', 'configurations/default/page')->getContent());
        self::assertSame([], $this->checked($form, 'days'), 'The default (Monday) is not checked again.');
    }

    public function testAnOptionTheFieldDoesNotOfferIsRejected(): void
    {
        $this->assertAdminError(400, 'POST', 'configurations/default/page', ['page' => ['week' => ['days' => ['_json' => '["mon","sun"]']]]], 'html', 'Days');
        self::assertFileDoesNotExist("{$this->config}/default/page/week.yaml");
    }

    /**
     * @return list<string> the options checked in the form
     */
    private function checked(FormSubmission $form, string $field): array
    {
        $keys = [];
        foreach ($form->xpath()->query("//input[@type='checkbox'][@data-checkboxes-field='page[week][{$field}]'][@checked]") as $box) {
            \assert($box instanceof \DOMElement);
            $keys[] = $box->getAttribute('value');
        }

        return $keys;
    }

    /**
     * @param array<string, string> $pairs
     */
    private function post(array $pairs): array
    {
        parse_str(http_build_query($pairs), $data);

        return (new \Genesis\Component\Request\Input($data))->getArray();
    }
}
