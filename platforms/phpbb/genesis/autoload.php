<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

/**
 * Registers the extension's Composer autoloader (prepended).
 *
 * phpBB ships its own symfony/yaml (3.4). When phpBB has already loaded it in this request (it does
 * when it rebuilds its container, e.g. on the first request after a cache purge), the extension's
 * autoloader must not add its own symfony/yaml classes to it: the Dumper of 7.x with the Yaml class
 * of 3.4 failed with "Undefined constant Symfony\Component\Yaml\Yaml::DUMP_NULL_AS_EMPTY". The
 * whole component then comes from the copy already loaded (Genesis only uses Yaml::parse() and
 * Yaml::dump(), which both have). When it is not loaded yet, the extension's copy serves the
 * request, also for phpBB.
 */

if (!defined('IN_PHPBB')) {
    exit;
}

/** @var \Composer\Autoload\ClassLoader $genesisLoader */
$genesisLoader = require __DIR__ . '/vendor/autoload.php';

if (class_exists(\Symfony\Component\Yaml\Yaml::class, false)) {
    $genesisYamlFile = (string) (new \ReflectionClass(\Symfony\Component\Yaml\Yaml::class))->getFileName();
    $genesisOwnYaml = realpath(__DIR__ . '/vendor/symfony/yaml');
    $genesisLoadedYaml = realpath(dirname($genesisYamlFile));
    if ($genesisLoadedYaml !== false && $genesisLoadedYaml !== $genesisOwnYaml) {
        $genesisLoader->setPsr4('Symfony\\Component\\Yaml\\', [$genesisLoadedYaml]);
    }
    unset($genesisYamlFile, $genesisOwnYaml, $genesisLoadedYaml);
}

unset($genesisLoader);
