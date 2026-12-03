<?php

declare(strict_types=1);
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped,Internal.LineEndings.Mixed

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Assignments;

use Genesis\Component\Config\CompiledConfig;
use Genesis\Component\Config\ConfigFileFinder;
use Genesis\Framework\Genesis;
use DazzleSoftware\Toolbox\File\YamlFile;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * Class AbstractAssignments
 * @package Genesis\Component\Assignments
 */
abstract class AbstractAssignments
{
    /** @var string */
    protected ?string $configuration;

    /** @var string */
    protected string $className = '\Genesis\%s\Assignments\Assignments%s';

    /** @var string */
    protected string $platform = '';

    /** @var AssignmentFilter|null */
    protected ?AssignmentFilter $filter = null;

    /** @var array */
    protected array $candidates = [];

    /** @var array */
    protected array $page = [];

    /** @var callable */
    protected mixed $specialFilterMethod = null;

    /**
     * @param string|null $configuration
     */
    public function __construct(?string $configuration = null)
    {
        $this->configuration = $configuration;
    }

    /**
     * Get list of assignment items.
     *
     * @return array
     */
    public function get(): array
    {
        return $this->getTypes();
    }

    /**
     * Set (save) assignments.
     *
     * @param array $data
     */
    public function set(array $data): void
    {
        $this->save($data);
    }

    /**
     * Select assigned outline.
     *
     * @param string $default
     * @return string
     */
    public function select(string $default = 'default'): string
    {
        $scores = $this->scores();

        return (string) (key($scores) ?: $default);
    }

    /**
     * List matching outlines sorted by score.
     *
     * @param array|null $candidates
     * @return array
     */
    public function scores(?array $candidates = null): array
    {
        $this->init();
        $candidates = $candidates ?: $this->candidates;

        return $this->filter->scores($candidates, $this->page, $this->specialFilterMethod);
    }

    /**
     * List matching outlines with matched assignments.
     *
     * @param array|null $candidates
     * @return array
     */
    public function matches(?array $candidates = null): array
    {
        $this->init();
        $candidates = $candidates ?: $this->candidates;

        return $this->filter->matches($candidates, $this->page, $this->specialFilterMethod);
    }

    /**
     * Load all assignments.
     *
     * @return array
     */
    public function loadAssignments(): array
    {
        $genesis = Genesis::instance();

        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];

        // Find all the assignment files.
        $paths = $locator->findResources('genesis-config://');
        $files = (new ConfigFileFinder)->locateFileInFolder('assignments', $paths);

        // Make sure that base or system outlines aren't in the list.
        foreach ($files as $key => $array) {
            $key = (string)$key;
            if ($key === 'default' || \strpos($key, '_') === 0) {
                unset($files[$key]);
            }
        }

        $cache = $locator->findResource('genesis-cache://theme/compiled/config', true, true);

        $config = new CompiledConfig($cache, [$files], GENESIS_ROOT);

        return $config->load()->toArray();
    }

    /**
     * Get all assignments for the current page.
     *
     * @return array
     */
    public function getPage(): array
    {
        $list = [];

        foreach($this->types() as $class => $type) {
            $class = \is_numeric($class) ? sprintf($this->className, $this->platform, ucfirst($type)) : $class;

            if (!\class_exists($class)) {
                throw new \RuntimeException("Assignment type {$type} is missing");
            }

            /** @var AssignmentsInterface $instance */
            $instance = new $class;
            $list[$type] = $instance->getRules();
            unset($instance);
        }

        return $list;
    }

    /**
     * Filter assignments data.
     *
     * @param array $data
     * @param bool $minimize
     * @return array
     */
    public function filter(array $data, bool $minimize = false): array
    {
        $types = [];
        foreach ($this->types() as $type) {
            $types[$type] = [];
        }

        $data = array_replace($types, $data);
        foreach ($data as $tname => &$type) {
            if (is_array($type)) {
                foreach ($type as $gname => &$group) {
                    if (is_array($group)) {
                        foreach ($group as $key => $value) {
                            if (!$value) {
                                unset($group[$key]);
                            } else {
                                $group[$key] = (bool) $value;
                            }
                        }
                        if (empty($group)) {
                            unset($type[$gname]);
                        }
                    } else {
                        $group = (bool) $group;
                    }
                }
                unset($group);
                if ($minimize && empty($type)) {
                    unset($data[$tname]);
                }
            } else {
                $type = (bool) $type;
            }
        }

        return $data;
    }

    /**
     * Save assignments for the configuration.
     *
     * @param array $data
     */
    public function save(array $data): void
    {
        $data = $this->filter($data);

        $genesis = Genesis::instance();

        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];

        // Save layout into custom directory for the current theme.
        $save_dir = $locator->findResource("genesis-config://{$this->configuration}", true, true);
        $filename = "{$save_dir}/assignments.yaml";

        $file = YamlFile::instance($filename);
        $file->save($data);
        $file->free();
    }

    /**
     * Get list of all assignment types for assignments form.
     *
     * @return array
     */
    public function getTypes(): array
    {
        $list = [];

        foreach ($this->types() as $class => $type) {
            $class = \is_numeric($class) ? sprintf($this->className, $this->platform, ucfirst($type)) : $class;

            if (!\class_exists($class)) {
                throw new \RuntimeException("Assignment type '{$type}' is missing");
            }

            /** @var AssignmentsInterface $instance */
            $instance = new $class;
            $list[$type] = $instance->listRules($this->configuration);
            unset($instance);
        }

        return $list;
    }

    /**
     * Get selected assignment option.
     *
     * @return string
     */
    public function getAssignment(): string
    {
        return 'default';
    }

    /**
     * Set extra options for assignments.
     *
     * @param mixed $value
     */
    public function setAssignment(mixed $value): void
    {
    }

    /**
     * Get extra options for assignments.
     *
     * @return array
     */
    public function assignmentOptions(): array
    {
        return [];
    }

    protected function init(): void
    {
        if (!$this->filter) {
            $this->filter = new AssignmentFilter;
            $this->candidates = $this->loadAssignments();
            $this->page = $this->getPage();
        }
    }

    /**
     * Return list of assignment types.
     *
     * @return array
     */
    abstract public function types(): array;
}
