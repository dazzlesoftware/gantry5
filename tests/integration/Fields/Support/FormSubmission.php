<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Fields\Support;

use Genesis\Component\Request\Input;

/**
 * What the administration posts when a settings form (particle defaults, styles,
 * page settings) is saved, computed from the rendered HTML.
 *
 * Mirrors the save handler of platforms/common/application/main.js (case 'other'):
 * every form control with a name, except disabled controls, unchecked radios and
 * controls whose override toggle (`.settings-param > input[type=checkbox]`) is
 * unchecked, posts `name=value`; a later control with the same name wins.
 * Checkboxes post their value attribute, which fields/index.js keeps in sync with
 * the checked state ("1"/"0"). The server reads the post through
 * Genesis\Component\Request\Input::getArray(), which decodes `_json` keys.
 */
final class FormSubmission
{
    private \DOMXPath $xpath;

    public function __construct(private string $html)
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body><form>' . $html . '</form></body></html>', LIBXML_NOERROR);
        libxml_clear_errors();
        $this->xpath = new \DOMXPath($document);
    }

    public function xpath(): \DOMXPath
    {
        return $this->xpath;
    }

    /**
     * @return array<string, string> posted name => value pairs, in document order
     */
    public function pairs(): array
    {
        $pairs = [];
        foreach ($this->xpath->query('//input[@name] | //select[@name] | //textarea[@name] | //button[@name]') as $control) {
            \assert($control instanceof \DOMElement);
            $tag = strtolower($control->tagName);
            $type = strtolower($control->getAttribute('type'));
            if ($tag === 'button' || \in_array($type, ['submit', 'reset', 'image', 'button', 'file'], true)) {
                // Not form data in a settings save (form.elements values of buttons are never sent).
                continue;
            }
            if ($control->hasAttribute('disabled') || ($type === 'radio' && !$control->hasAttribute('checked'))) {
                continue;
            }
            $override = $this->overrideToggle($control);
            if ($override && !$override->hasAttribute('checked')) {
                continue;
            }

            $pairs[] = [$control->getAttribute('name'), $this->valueOf($control)];
        }

        $result = [];
        foreach ($pairs as [$name, $value]) {
            $result[$name] = $value;
        }

        return $result;
    }

    /**
     * The posted data as the server reads it.
     */
    public function posted(): array
    {
        $query = [];
        foreach ($this->pairs() as $name => $value) {
            $query[] = rawurlencode($name) . '=' . rawurlencode((string) $value);
        }
        parse_str(implode('&', $query), $data);
        // parse_str() decodes "particles[test][f]" into nested arrays as PHP does for $_POST.
        $input = new Input($data);

        return $input->getArray();
    }

    private function valueOf(\DOMElement $control): string
    {
        $tag = strtolower($control->tagName);
        if ($tag === 'textarea') {
            return $control->textContent;
        }
        if ($tag === 'select') {
            $options = $this->xpath->query('.//option', $control);
            $selected = $this->xpath->query('.//option[@selected]', $control);
            $option = $selected->length ? $selected->item($selected->length - 1) : $options->item(0);

            return $option instanceof \DOMElement ? ($option->hasAttribute('value') ? $option->getAttribute('value') : trim($option->textContent)) : '';
        }
        if (strtolower($control->getAttribute('type')) === 'checkbox') {
            // fields/index.js: an empty checkbox value becomes "0"; changes set Number(checked).
            $value = $control->getAttribute('value');

            return $value === '' ? '0' : $value;
        }

        return $control->getAttribute('value');
    }

    private function overrideToggle(\DOMElement $control): ?\DOMElement
    {
        for ($node = $control->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
            $classes = ' ' . $node->getAttribute('class') . ' ';
            if (str_contains($classes, ' settings-param ') || str_contains($classes, ' card-overrideable ')) {
                foreach ($node->childNodes as $child) {
                    if ($child instanceof \DOMElement && $child->tagName === 'input' && $child->getAttribute('type') === 'checkbox' && $child !== $control) {
                        return $child;
                    }
                }

                return null;
            }
        }

        return null;
    }
}
