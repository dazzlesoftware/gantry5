<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Fields;

/**
 * Every administration field type (platforms/common/templates/forms/fields) and how
 * it is expected to behave. FieldDiscoveryTest fails when a field template has no
 * entry here, so a new field type cannot be added without tests.
 *
 * Keys of an entry:
 *   kind       value:   one form control holds the value (`value` posts back unchanged)
 *              choice:  options (select, radios, toggles): `value` is one of `options`
 *              boolean: on/off, posted as "1"/"0"
 *              json:    the value is posted as JSON (collections, pickers)
 *              group:   child fields (`fields`) post their own values
 *              display: no value (separators, buttons, notes)
 *   field      extra blueprint properties of the test field
 *   value      a valid saved value; default: a text value
 *   posted     what the administration posts for `value` (when it differs)
 *   default    a blueprint default different from `value`
 *   payload    false: the value never reaches the HTML as text (booleans, choices), so the
 *              escaping test uses the label instead
 *   control    XPath of the control that carries the value (default: any element named like the field)
 *   labelled   false: the field has no visible label of its own (hidden fields, separators)
 */
final class FieldCatalogue
{
    public const NAME = 'particles[test][f]';

    private const OPTIONS = ['a' => 'Option A', 'b' => 'Option B', 'c' => 'Option C'];

    /**
     * Field templates that are not usable field types, and why. FieldDiscoveryTest
     * checks that no blueprint uses them.
     */
    public const NOT_FIELD_TYPES = [
        'button.dropdown.dropdown' => 'Unfinished upstream stub ("Start work on append and prepend"): Twig syntax error, never compiled.',
        'button.dropdown.dropdown-separated' => 'Unfinished upstream stub ("Start work on append and prepend"): Twig syntax error, never compiled.',
        'button.group.group' => 'Empty upstream stub (0 bytes).',
        'input.group.group' => 'Base template of the input fields (prepend/append wrapper), not a field type.',
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $text = ['kind' => 'value', 'value' => 'Saved text', 'default' => 'Default text'];
        $choice = ['kind' => 'choice', 'field' => ['options' => self::OPTIONS], 'value' => 'b', 'default' => 'c', 'payload' => false];

        return [
            // Text-like inputs: the value is the control's value attribute.
            'input.text' => $text + ['field' => ['placeholder' => 'Type here', 'maxlength' => 20, 'pattern' => '[a-z ]+']],
            'input.search' => $text,
            'input.tel' => ['value' => '+1 555 0100'] + $text,
            'input.email' => ['value' => 'name@example.com', 'default' => 'default@example.com'] + $text,
            'input.url' => ['value' => 'https://example.com/a?b=1&c=2', 'default' => 'https://example.org'] + $text,
            'input.password' => $text,
            'input.hidden' => $text + ['labelled' => false],
            'input.date' => ['value' => '2026-12-01', 'default' => '2026-01-01'] + $text,
            'input.datetime' => ['value' => '2026-12-01T10:30', 'default' => '2026-01-01T00:00'] + $text,
            'input.datetime-local' => ['value' => '2026-12-01T10:30', 'default' => '2026-01-01T00:00'] + $text,
            'input.time' => ['value' => '10:30', 'default' => '08:00'] + $text,
            'input.month' => ['value' => '2026-12', 'default' => '2026-01'] + $text,
            'input.week' => ['value' => '2026-W48', 'default' => '2026-W01'] + $text,
            'input.color' => ['value' => '#336699', 'default' => '#000000'] + $text,
            'input.colorpicker' => ['value' => '#336699', 'default' => '#ffffff', 'control' => "//input[@type='text']"] + $text,
            'input.number' => ['value' => '12', 'default' => '5', 'field' => ['min' => 0, 'max' => 100, 'step' => 1]] + $text,
            'input.range' => ['value' => '7', 'default' => '3', 'field' => ['min' => 0, 'max' => 10]] + $text,
            'input.selectize' => $text,
            'input.block-variations' => ['value' => 'box1', 'default' => 'box2'] + $text,
            'input.section-variations' => ['value' => 'g-flushed', 'default' => ''] + $text,
            'input.imagepicker' => ['value' => 'genesis-media://images/logo.png', 'default' => 'genesis-media://images/default.png'] + $text,
            'input.filepicker' => ['value' => 'genesis-media://files/report.pdf', 'default' => ''] + $text,
            'input.videopicker' => ['value' => 'genesis-media://videos/intro.mp4', 'default' => ''] + $text,
            'input.icon' => ['value' => 'fa fa-star', 'default' => 'fa fa-heart'] + $text,
            'input.fonts' => ['value' => 'family=Roboto:400,700', 'default' => 'Arial'] + $text,
            'genesis.module' => ['value' => '42', 'default' => ''] + $text,
            'content.items' => ['value' => '12,15', 'default' => ''] + $text,
            'content.terms' => ['value' => '3,4', 'default' => ''] + $text,
            // Names a collection item; only used inside collections (never overridden on its own).
            'key.key' => ['value' => 'item-key', 'default' => null, 'overridable' => false] + $text,
            'textarea.textarea' => ['value' => "Line one\nLine two", 'field' => ['rows' => 4]] + $text,
            'textarea.editor' => ['value' => "<p>Rich text</p>"] + $text,
            'unknown.unknown' => $text,

            // Options.
            'select.select' => $choice,
            'select.selectize' => $choice,
            'select.date' => ['field' => ['options' => ['' => 'None', 'Y-m-d' => 'Date', 'D, d M Y' => 'Long date']], 'value' => 'Y-m-d', 'default' => 'D, d M Y'] + $choice,
            'input.radios' => $choice,
            'toggle.toggle' => ['field' => ['options' => [0 => 'Off', 1 => 'On', 2 => 'Auto']], 'value' => '2', 'default' => '1'] + $choice,
            'input.multicheckbox' => ['value' => 'a,c', 'default' => 'b', 'control' => "//input[@type='hidden']"] + $choice,
            // A list of the checked keys, kept as JSON in one hidden input (fields/checkboxes.js).
            'checkboxes.checkboxes' => ['kind' => 'json', 'field' => ['options' => self::OPTIONS], 'value' => ['a', 'c'], 'default' => ['b'], 'payload' => false, 'control' => "//input[@type='hidden']"],
            'genesis.outlines' => ['field' => [], 'value' => 'default', 'default' => 'default'] + $choice,
            'menu.list' => ['field' => ['options' => ['' => 'Use Default']], 'value' => 'mainmenu', 'default' => ''] + $choice,
            'menu.item' => ['field' => ['options' => ['' => 'Active Item', 'about' => 'About', 'contact' => 'Contact']], 'value' => 'about', 'default' => 'contact'] + $choice,
            'content.source' => ['field' => [], 'value' => 'manual', 'default' => 'manual'] + $choice,
            // Orderings come from the content providers; the test platform has none, so only "published".
            'content.ordering' => ['field' => [], 'value' => 'published', 'default' => null] + $choice,
            // Inheritance pickers: always required (an inherited atom/particle must be chosen).
            'genesis.atoms' => ['field' => ['atom' => 'analytics', 'atoms' => [['id' => 'analytics-1', 'title' => 'First'], ['id' => 'analytics-2', 'title' => 'Second']]], 'value' => 'analytics-2', 'default' => 'analytics-1'] + $choice,
            'genesis.particles' => ['field' => ['particle' => 'logo', 'particles' => ['logo-1' => ['title' => 'Logo 1'], 'logo-2' => ['title' => 'Logo 2']]], 'value' => 'logo-2', 'default' => 'logo-1'] + $choice,

            // On/off.
            'input.checkbox' => ['kind' => 'boolean', 'value' => '1', 'posted' => '1', 'default' => '0', 'payload' => false],
            'enable.enable' => ['kind' => 'boolean', 'value' => true, 'posted' => '1', 'default' => false, 'payload' => false],
            // A single radio button posts only when checked.
            'input.radio' => ['kind' => 'boolean', 'value' => '1', 'posted' => '1', 'default' => '0', 'posted_default' => null, 'payload' => false],

            // Structured values posted as JSON.
            'collection.keyvalue' => ['kind' => 'json', 'value' => [['author' => 'Ada'], ['year' => '1843']], 'default' => []],
            'collection.list' => [
                'kind' => 'json',
                // As in every blueprint (852 of 852): items are edited in a modal (ajax), the form posts them as JSON.
                'field' => ['value' => 'title', 'ajax' => true, 'array' => true, 'fields' => ['.title' => ['type' => 'input.text', 'label' => 'Title'], '.link' => ['type' => 'input.text', 'label' => 'Link']]],
                'value' => [['title' => 'First', 'link' => 'https://example.com/1'], ['title' => 'Second', 'link' => 'https://example.com/2']],
                'default' => [],
            ],
            // Posted as a JSON string (decoded by the instance picker's consumer).
            'genesis.particle' => ['kind' => 'jsonstring', 'value' => ['particle' => 'logo', 'title' => 'Site Logo', 'options' => ['particle' => ['enabled' => '1']]], 'default' => null, 'control' => "//input[@type='hidden']"],

            // Child fields.
            'container.set' => ['kind' => 'group', 'field' => ['label' => 'Group', 'fields' => ['.x' => ['type' => 'input.text', 'label' => 'X'], '.y' => ['type' => 'input.checkbox', 'label' => 'Y']]], 'value' => ['x' => 'Child text', 'y' => '1'], 'default' => ['x' => 'Child default', 'y' => '0']],
            // Tab labels are the labels (ContainerTabsTest).
            'container.tabs' => ['kind' => 'group', 'labelled' => false, 'field' => ['fields' => ['general' => ['label' => 'General', 'fields' => ['f.x' => ['type' => 'input.text', 'label' => 'X']]], 'advanced' => ['label' => 'Advanced', 'fields' => ['f.y' => ['type' => 'input.text', 'label' => 'Y']]]]], 'value' => ['x' => 'Tab one', 'y' => 'Tab two'], 'default' => ['x' => 'Default one', 'y' => 'Default two']],

            // No value.
            'separator.note' => ['kind' => 'display', 'field' => ['content' => 'A note for <em>editors</em>'], 'labelled' => false],
            'separator.separator' => ['kind' => 'display', 'labelled' => false],
            'genesis.inherit' => ['kind' => 'display', 'labelled' => false],
            'button.button' => ['kind' => 'display', 'field' => ['value' => 'Press'], 'labelled' => false],
            'input.submit' => ['kind' => 'display'],
            'input.reset' => ['kind' => 'display'],
            'input.image' => ['kind' => 'display', 'field' => ['src' => 'genesis-media://images/button.png', 'alt' => 'Send']],
            'input.file' => ['kind' => 'display', 'field' => ['accept' => '.pdf']],
        ];
    }
}
