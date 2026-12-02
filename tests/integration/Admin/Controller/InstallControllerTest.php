<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The theme installation page ("install"): needs the updates.manage permission, then runs
 * the platform's ThemeInstaller. The shared installer of the test platform has no theme
 * folder (getPath() is not implemented) nor extension name: the CMS installers are covered by
 * the e2e suite.
 */
final class InstallControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    public function testInstallNeedsTheUpdatesPermission(): void
    {
        $this->bootTheme();
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends Platform {
            public function authorize(string $action, string|int|null $id = null): bool
            {
                return $action !== 'updates.manage';
            }
        };

        $this->assertAdminError(403, 'GET', 'install');
    }

    public function testInstallRunsThePlatformInstaller(): void
    {
        $this->bootTheme();

        $error = null;
        try {
            $this->adminRequest('GET', 'install');
        } catch (\RuntimeException | \TypeError $e) {
            $error = $e;
        }

        // Reached ThemeInstaller::installDefaults(), which needs the extension name and the
        // theme folder that only the CMS installers provide.
        self::assertNotNull($error, 'The shared installer cannot install a theme.');
        self::assertStringEndsWith('ThemeInstaller.php', str_replace('\\', '/', $error->getFile()), $error->getMessage());
    }
}
