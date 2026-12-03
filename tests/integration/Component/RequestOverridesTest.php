<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component;

use Genesis\Component\Request\Input;
use Genesis\Component\Request\Request;
use PHPUnit\Framework\TestCase;

/**
 * The platforms that replace Request::init() (WordPress unslashes the superglobals, phpBB reads its
 * own request object) must set every input of the request: an input that is not set is an error
 * the first time a controller reads it (the files input of the outline import and the file picker).
 */
final class RequestOverridesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function overrides(): iterable
    {
        foreach (glob(\dirname(__DIR__, 3) . '/src/platforms/*/classes/Genesis/Framework/Request.php') ?: [] as $file) {
            yield basename(\dirname($file, 4)) => [$file];
        }
    }

    public function testThereAreOverridesToCheck(): void
    {
        self::assertGreaterThanOrEqual(2, iterator_count(self::overrides()), 'WordPress and phpBB replace Request::init().');
    }

    /**
     * @dataProvider overrides
     */
    public function testInitSetsEveryInput(string $file): void
    {
        $source = (string) file_get_contents($file);
        self::assertMatchesRegularExpression('/function init\(\)/', $source);

        $inputs = [];
        foreach ((new \ReflectionClass(Request::class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ((string) $property->getType() === Input::class) {
                $inputs[] = $property->getName();
            }
        }
        self::assertContains('files', $inputs);

        foreach ($inputs as $name) {
            self::assertMatchesRegularExpression('/\$this->' . $name . '\s*=\s*new Input\(/', $source, "{$file} sets \$this->{$name}.");
        }
    }
}
