<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Content\Provider;

/**
 * Holds the content providers registered for the current platform.
 *
 * Registration happens once per request, through:
 *  1. the platform adapter (Platform::registerContentProviders()),
 *  2. the platform's native extension API (Joomla event
 *     "onGenesisContentProviders", WordPress action
 *     "genesis_content_providers"),
 *  3. the Genesis event "content.providers" (themes).
 */
final class ContentProviderRegistry
{
    /** @var array<string, ContentProviderInterface> */
    private array $providers = [];

    /** @var array<string, bool> */
    private array $available = [];

    public function register(ContentProviderInterface $provider): self
    {
        $name = $provider->getName();
        if (!\preg_match('/^[a-z0-9][a-z0-9._\-]{0,63}$/', $name) || $name === ContentManager::MANUAL) {
            throw new \InvalidArgumentException(sprintf('Invalid content provider name "%s".', $name));
        }

        $this->providers[$name] = $provider;
        unset($this->available[$name]);

        return $this;
    }

    public function unregister(string $name): self
    {
        unset($this->providers[$name], $this->available[$name]);

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->providers[$name]);
    }

    /**
     * Registered and available provider, or null.
     */
    public function get(string $name): ?ContentProviderInterface
    {
        $provider = $this->providers[$name] ?? null;

        return $provider && $this->isAvailable($provider) ? $provider : null;
    }

    /**
     * Available providers, optionally limited to those with all $capabilities.
     *
     * @param list<string> $capabilities
     * @return array<string, ContentProviderInterface>
     */
    public function all(array $capabilities = []): array
    {
        $list = [];
        foreach ($this->providers as $name => $provider) {
            if (!$this->isAvailable($provider)) {
                continue;
            }
            foreach ($capabilities as $capability) {
                if (!$provider->supports($capability)) {
                    continue 2;
                }
            }
            $list[$name] = $provider;
        }

        return $list;
    }

    private function isAvailable(ContentProviderInterface $provider): bool
    {
        $name = $provider->getName();
        if (!isset($this->available[$name])) {
            try {
                $this->available[$name] = $provider->isAvailable();
            } catch (\Throwable) {
                $this->available[$name] = false;
            }
        }

        return $this->available[$name];
    }
}
