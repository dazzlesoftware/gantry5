<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Json;

use Genesis\Component\Admin\JsonController;
use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\Response\JsonResponse;

/**
 * Searchable, asynchronous selectors for particle content settings.
 *
 *   GET content             providers with their capabilities
 *   GET content/search      ?source=&q=&ids=        content items
 *   GET content/terms       ?source=&taxonomy=&q=&ids=  taxonomy terms
 *
 * Runs inside the Genesis administration, which the platform router only
 * opens to users allowed to manage templates. Providers still apply the
 * CMS visibility rules for the current user.
 */
class Content extends JsonController
{
    protected const MAX_RESULTS = 50;

    /** @var array */
    protected array $httpVerbs = [
        'GET' => [
            '/' => 'index',
            '/search' => 'search',
            '/terms' => 'terms',
        ],
    ];

    public function index(): JsonResponse
    {
        return new JsonResponse(['providers' => $this->manager()->describe()]);
    }

    public function search(): JsonResponse
    {
        $provider = $this->manager()->provider($this->param('source'));
        if (!$provider) {
            return new JsonResponse(['items' => []]);
        }

        $items = $provider->search($this->term(), $this->limit(), $this->ids());

        return new JsonResponse(['items' => $this->options($items)]);
    }

    public function terms(): JsonResponse
    {
        $provider = $this->manager()->provider($this->param('source'));
        $taxonomy = \preg_replace('/[^a-z0-9_\-]/i', '', $this->param('taxonomy'));
        if (!$provider || !isset($provider->getTaxonomies()[$taxonomy])) {
            return new JsonResponse(['items' => []]);
        }

        $items = $provider->searchTerms($taxonomy, $this->term(), $this->limit(), $this->ids());

        return new JsonResponse(['items' => $this->options($items)]);
    }

    protected function manager(): ContentManager
    {
        return $this->container['content'];
    }

    protected function param(string $name): string
    {
        $value = $this->request->get[$name] ?? '';

        return is_scalar($value) ? \trim((string) $value) : '';
    }

    protected function term(): string
    {
        return mb_substr($this->param('q'), 0, 100);
    }

    protected function limit(): int
    {
        return \max(1, \min(self::MAX_RESULTS, (int) ($this->param('limit') ?: 20)));
    }

    /**
     * @return list<int|string>
     */
    protected function ids(): array
    {
        $ids = array_filter(array_map('trim', explode(',', $this->param('ids'))), static fn (string $id): bool => $id !== '');

        return array_slice(array_map(static fn (string $id): int|string => ctype_digit($id) ? (int) $id : $id, $ids), 0, 200);
    }

    /**
     * @param list<array{id: int|string, title: string, group?: string}> $items
     * @return list<array{value: string, text: string}>
     */
    protected function options(array $items): array
    {
        $options = [];
        foreach ($items as $item) {
            $text = (string) ($item['title'] ?? '');
            if (!empty($item['group'])) {
                $text .= ' (' . $item['group'] . ')';
            }
            $options[] = ['value' => (string) $item['id'], 'text' => $text];
        }

        return $options;
    }
}
