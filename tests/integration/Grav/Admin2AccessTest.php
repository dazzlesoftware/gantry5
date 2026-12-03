<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Grav;

use Genesis\Grav\Admin2\Access;
use PHPUnit\Framework\TestCase;

require_once GENESIS_ROOT . '/src/platforms/grav/classes/Genesis/Grav/Admin2/Access.php';

/**
 * Grav 2 with Admin2: rules of the standalone Genesis administration (src/platforms/grav, loadable without
 * Grav): who may use it, the routes it answers, where the handoff may lead, the handoff ticket and the session.
 */
final class Admin2AccessTest extends TestCase
{
    private const SECRET = 'test-secret-not-a-real-key';

    /**
     * @param string[] $granted
     */
    private static function user(array $granted): \Closure
    {
        return static fn (string $permission): ?bool => in_array($permission, $granted, true) ? true : null;
    }

    public function testClassicAdminPermissionsOfGrav17AreAccepted(): void
    {
        // Grav 1.7 accounts created with bin/plugin login new-user: admin.login + admin.super.
        self::assertTrue(Access::canUseGenesis(self::user(['admin.login', 'admin.super'])));
        self::assertTrue(Access::canUseGenesis(self::user(['admin.login', 'admin.genesis'])));
        self::assertTrue(Access::canUseGenesis(self::user(['admin.login', 'admin.themes'])));
    }

    public function testAdmin2PermissionsAreAccepted(): void
    {
        // Grav 2 accounts created for Admin2 (new-user --admin-type api): api.login + api.super.
        self::assertTrue(Access::canUseGenesis(self::user(['api.login', 'api.super'])));
        self::assertTrue(Access::canUseGenesis(self::user(['api.access', 'admin.genesis'])));
    }

    public function testUsersWithoutBothLoginAndGenesisPermissionsAreRefused(): void
    {
        self::assertFalse(Access::canUseGenesis(self::user([])));
        self::assertFalse(Access::canUseGenesis(self::user(['site.login'])));
        // Signs in to the administration, but has no Genesis permission.
        self::assertFalse(Access::canUseGenesis(self::user(['admin.login', 'admin.pages'])));
        self::assertFalse(Access::canUseGenesis(self::user(['api.login', 'api.pages.read'])));
        // Genesis permission without being allowed to sign in to the administration.
        self::assertFalse(Access::canUseGenesis(self::user(['admin.genesis'])));
        // authorize() answers false or null: only true grants.
        self::assertFalse(Access::canUseGenesis(static fn (string $permission) => $permission === 'api.super' ? 1 : null));
    }

    public function testClassicPermissionsAcceptTheirAdmin2Equivalents(): void
    {
        self::assertTrue(Access::authorize(self::user(['admin.plugins']), 'admin.plugins'));
        self::assertTrue(Access::authorize(self::user(['api.config.write']), 'admin.plugins'));
        self::assertTrue(Access::authorize(self::user(['api.super']), 'admin.plugins'));
        self::assertFalse(Access::authorize(self::user(['api.config.read', 'api.login']), 'admin.plugins'));
        // No equivalent: only the permission itself.
        self::assertTrue(Access::authorize(self::user(['admin.genesis']), 'admin.genesis'));
        self::assertFalse(Access::authorize(self::user(['api.super']), 'admin.genesis'));
    }

    public function testRoutes(): void
    {
        self::assertSame('/admin', Access::normalizeRoute('admin'));
        self::assertSame('/admin', Access::normalizeRoute('/admin/'));
        self::assertSame('/my/admin', Access::normalizeRoute('//my/admin//'));
        self::assertNull(Access::normalizeRoute('/'));
        self::assertNull(Access::normalizeRoute(null));

        self::assertSame('', Access::subRoute('/admin/genesis', '/admin/genesis'));
        self::assertSame('', Access::subRoute('/admin/genesis/', '/admin/genesis'));
        self::assertSame('configurations/default/layout', Access::subRoute('/admin/genesis/configurations/default/layout', '/admin/genesis'));
        self::assertNull(Access::subRoute('/admin/genesisx', '/admin/genesis'));
        self::assertNull(Access::subRoute('/admin', '/admin/genesis'));
        self::assertNull(Access::subRoute('/genesis', '/admin/genesis'));
        self::assertNull(Access::subRoute('/anything', '/'));
    }

    public function testHandoffOnlyLeadsInsideTheGenesisAdministration(): void
    {
        $base = '/admin/genesis';
        self::assertSame('/admin/genesis/menu', Access::safeReturn('/admin/genesis/menu', $base));
        self::assertSame('/admin/genesis/configurations/default/layout?nonce=x', Access::safeReturn('/admin/genesis/configurations/default/layout?nonce=x', $base));
        self::assertSame('/admin/genesis', Access::safeReturn('/admin/genesis', $base));

        foreach ([null, '', 'https://example.test/admin/genesis', '//example.test/admin/genesis', '/admin/pages',
            '/admin/genesis/../pages', '/admin/genesis/./x', '/admin/genesisx', 'admin/genesis/menu', "/admin/genesis/menu\r\nX: y",
            '/admin/genesis\\..\\pages', 'javascript:alert(1)'] as $target) {
            self::assertSame($base, Access::safeReturn($target, $base), var_export($target, true));
        }
    }

    public function testTicketRoundTrip(): void
    {
        $now = 1_800_000_000;
        $payload = ['u' => 'e2eadmin', 'c' => 1_700_000_000, 'n' => str_repeat('ab', 16), 'e' => $now + Access::TICKET_LIFETIME];
        $ticket = Access::signTicket($payload, self::SECRET);

        self::assertSame($payload, Access::readTicket($ticket, self::SECRET, $now));
        self::assertSame($payload, Access::readTicket($ticket, self::SECRET, $now + Access::TICKET_LIFETIME));
    }

    public function testExpiredForgedOrMalformedTicketsAreRefused(): void
    {
        $now = 1_800_000_000;
        $payload = ['u' => 'e2eadmin', 'c' => 0, 'n' => str_repeat('ab', 16), 'e' => $now + 30];
        $ticket = Access::signTicket($payload, self::SECRET);

        // Expired.
        self::assertNull(Access::readTicket($ticket, self::SECRET, $now + 31));
        // Other site (other secret), or no secret.
        self::assertNull(Access::readTicket($ticket, 'another-secret', $now));
        self::assertNull(Access::readTicket($ticket, '', $now));
        // Payload changed (other user) with the old signature.
        [, $signature] = explode('.', $ticket);
        $forged = rtrim(strtr(base64_encode((string) json_encode(['u' => 'admin'] + $payload)), '+/', '-_'), '=') . '.' . $signature;
        self::assertNull(Access::readTicket($forged, self::SECRET, $now));
        // Valid for longer than a ticket may live.
        self::assertNull(Access::readTicket(Access::signTicket(['e' => $now + 3600] + $payload, self::SECRET), self::SECRET, $now));
        // Malformed.
        foreach (['', '.', 'abc', 'a.b.c', str_repeat('a', 3000) . '.b', $ticket . 'x'] as $bad) {
            self::assertNull(Access::readTicket($bad, self::SECRET, $now), $bad);
        }
        // Signed, but not the expected fields.
        self::assertNull(Access::readTicket(Access::signTicket(['u' => '', 'c' => 0, 'n' => str_repeat('ab', 16), 'e' => $now + 30], self::SECRET), self::SECRET, $now));
        self::assertNull(Access::readTicket(Access::signTicket(['u' => 'x', 'c' => 0, 'n' => 'not-hex', 'e' => $now + 30], self::SECRET), self::SECRET, $now));

        $this->expectException(\InvalidArgumentException::class);
        Access::signTicket($payload, '');
    }

    /**
     * The Genesis page follows Admin2's appearance: the user's setting, else the site default, else the operating
     * system's (Admin2's own default, colorMode '').
     */
    public function testColorModeFollowsAdmin2(): void
    {
        self::assertSame('dark', Access::colorMode('light', 'dark'));
        self::assertSame('light', Access::colorMode('dark', 'light'));
        // The user follows the operating system although the site default is dark.
        self::assertSame('system', Access::colorMode('dark', ''));
        // No user value (null removes it in Admin2): the site default.
        self::assertSame('dark', Access::colorMode('dark', null));
        self::assertSame('light', Access::colorMode('light', null));
        self::assertSame('system', Access::colorMode('', null));
        self::assertSame('system', Access::colorMode(null, null));
        // Values Admin2 does not know (hand-edited files) count as missing.
        self::assertSame('dark', Access::colorMode('dark', 'purple'));
        self::assertSame('system', Access::colorMode(['dark'], 1));
        self::assertSame('system', Access::colorMode('auto', 'Dark'));
    }

    public function testSession(): void
    {
        $now = 1_800_000_000;
        $session = ['username' => 'e2eadmin', 'created' => 1_700_000_000, 'started' => $now - 100, 'last' => $now - 100];
        $account = ['exists' => true, 'enabled' => true, 'created' => 1_700_000_000, 'valid_after' => 0];

        self::assertTrue(Access::sessionIsValid($session, $account, $now, 1800));
        // Idle for longer than the timeout.
        self::assertFalse(Access::sessionIsValid(['last' => $now - 1801] + $session, $account, $now, 1800));
        self::assertTrue(Access::sessionIsValid(['last' => $now - 1801] + $session, $account, $now, 0));
        // Account deleted, disabled, or replaced by another account of the same name.
        self::assertFalse(Access::sessionIsValid($session, ['exists' => false] + $account, $now, 1800));
        self::assertFalse(Access::sessionIsValid($session, ['enabled' => false] + $account, $now, 1800));
        self::assertFalse(Access::sessionIsValid($session, ['created' => 1_750_000_000] + $account, $now, 1800));
        // Password changed after the session started.
        self::assertFalse(Access::sessionIsValid($session, ['valid_after' => $now - 50] + $account, $now, 1800));
        self::assertTrue(Access::sessionIsValid($session, ['valid_after' => $now - 500] + $account, $now, 1800));
        // Nothing stored.
        self::assertFalse(Access::sessionIsValid([], $account, $now, 1800));
    }
}
