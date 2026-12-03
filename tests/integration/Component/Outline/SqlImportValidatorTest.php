<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Outline;

use Genesis\Component\Outline\SqlImportValidator;
use PHPUnit\Framework\TestCase;

/**
 * SqlImportValidator: the SQL of an import archive (joomla/mysql/custom.sql) is parsed into
 * INSERT and UPDATE statements of literal values into the allowed tables; everything
 * else refuses the whole file, and the SQL that runs is built from the parsed parts only.
 */
final class SqlImportValidatorTest extends TestCase
{
    private static function quoteName(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    private static function quote(string $value): string
    {
        return "'" . addcslashes($value, "\\'\0\n\r\x1a") . "'";
    }

    /**
     * @return list<string>
     */
    private static function sql(string $file): array
    {
        $result = (new SqlImportValidator())->validate($file);
        self::assertSame([], $result['errors']);

        return array_map(
            static fn (array $statement): string => SqlImportValidator::toSql($statement, 'site_' . $statement['table'], self::quoteName(...), self::quote(...)),
            $result['statements']
        );
    }

    public function testAcceptedStatementsAreRebuiltFromTheirParts(): void
    {
        $file = <<<'SQL'
            # Articles of the demo
            -- second comment line

            INSERT INTO `#__content` (`id`, `title`, `introtext`, `state`, `asset_id`, `hits`, `rating`)
            VALUES (12, 'It''s "quoted"; -- not a comment # nor this', 'Line\nbreak \' \\ /* no */', 1, 0, -3, 1.5e2),
                   (13, "Double ""quoted""", '', 0, NULL, 0, .5);
            insert ignore into `#__content_frontpage` (content_id, ordering) values (12, 1);
            INSERT IGNORE INTO `#__modules` (`title`, `client_id`, `module`) VALUES ('Ünïcödé — ok in strings', 0, 'mod_custom');
            UPDATE `#__menu` SET `title` = 'Blog', published = 1, `link` = 'index.php?option=com_content&view=category&id=8' WHERE `id` = 105;
            INSERT INTO `#__menu` (`id`, `parent_id`, `title`, `link`, `home`) VALUES (120, 105, 'Docs', 'https://example.org/docs', 0);
            UPDATE `#__workflow_associations` SET `stage_id` = 1 WHERE `extension` = 'com_content.article' AND `item_id` = 12;
            UPDATE `#__categories` SET `title` = 'News' WHERE `id` = 8
            SQL;

        self::assertSame([
            "INSERT INTO `site_content` (`id`, `title`, `introtext`, `state`, `asset_id`, `hits`, `rating`) VALUES "
                . "(12, 'It\\'s \"quoted\"; -- not a comment # nor this', 'Line\\nbreak \\' \\\\ /* no */', 1, 0, -3, 150), "
                . "(13, 'Double \"quoted\"', '', 0, NULL, 0, 0.5)",
            'INSERT IGNORE INTO `site_content_frontpage` (`content_id`, `ordering`) VALUES (12, 1)',
            "INSERT IGNORE INTO `site_modules` (`title`, `client_id`, `module`) VALUES ('Ünïcödé — ok in strings', 0, 'mod_custom')",
            "UPDATE `site_menu` SET `title` = 'Blog', `published` = 1, `link` = 'index.php?option=com_content&view=category&id=8' WHERE `id` = 105 AND `client_id` = 0 AND `id` > 1",
            "INSERT INTO `site_menu` (`id`, `parent_id`, `title`, `link`, `home`) VALUES (120, 105, 'Docs', 'https://example.org/docs', 0)",
            "UPDATE `site_workflow_associations` SET `stage_id` = 1 WHERE `extension` = 'com_content.article' AND `item_id` = 12",
            "UPDATE `site_categories` SET `title` = 'News' WHERE `id` = 8 AND `id` > 1",
        ], self::sql($file));
    }

    public function testStatementsKeepTheirLineAndValues(): void
    {
        $result = (new SqlImportValidator())->validate("\xEF\xBB\xBF\n\nINSERT INTO `#__content` (`id`, `title`) VALUES (2, 'a\\0b\\Zc\\%d');");

        self::assertSame([], $result['errors']);
        self::assertSame([[
            'type' => 'INSERT', 'table' => 'content', 'ignore' => false, 'columns' => ['id', 'title'],
            'rows' => [[2, "a\0b\x1Ac\\%d"]], 'set' => [], 'where' => [], 'line' => 3,
        ]], $result['statements']);
    }

    public function testAFileWithoutStatementsHasNothingToRun(): void
    {
        self::assertSame(['statements' => [], 'errors' => []], (new SqlImportValidator())->validate("# nothing\n-- here\n;;\n"));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedFiles(): array
    {
        $insert = "INSERT INTO `#__content` (`id`, `title`) VALUES ";

        return [
            // Other statements.
            'DROP' => ['DROP TABLE `#__users`;', 'only INSERT and UPDATE statements are allowed (found DROP).'],
            'DELETE' => ['DELETE FROM `#__content` WHERE `id` = 1;', 'only INSERT and UPDATE statements are allowed (found DELETE).'],
            'TRUNCATE' => ['TRUNCATE `#__menu`;', 'only INSERT and UPDATE statements are allowed (found TRUNCATE).'],
            'SET' => ["SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';", 'only INSERT and UPDATE statements are allowed (found SET).'],
            'SELECT INTO OUTFILE' => ["SELECT * FROM `#__users` INTO OUTFILE '/var/www/html/x.php';", "unexpected '*' outside a string."],
            'SELECT variable' => ["SELECT @id := 1;", "unexpected '@' outside a string."],
            'ALTER' => ['ALTER TABLE `#__content` ADD `x` INT;', 'only INSERT and UPDATE statements are allowed (found ALTER).'],
            'CREATE' => ['CREATE TABLE `#__x` (`a` INT);', 'only INSERT and UPDATE statements are allowed (found CREATE).'],
            'LOAD DATA' => ["LOAD DATA INFILE '/etc/passwd' INTO TABLE `#__content`;", 'only INSERT and UPDATE statements are allowed (found LOAD).'],
            'CALL' => ['CALL evil();', 'only INSERT and UPDATE statements are allowed (found CALL).'],
            'GRANT' => ["GRANT ALL ON *.* TO 'x'@'%';", "unexpected '*' outside a string."],
            'HANDLER' => ['HANDLER `#__users` OPEN;', 'only INSERT and UPDATE statements are allowed (found HANDLER).'],
            // Stacked statements: the second one is refused on its own.
            'stacked statement' => ["{$insert}(5, 'a'); DROP TABLE `#__users`", 'only INSERT and UPDATE statements are allowed (found DROP).'],
            'stacked on one line after a string' => ["{$insert}(5, 'a;'); DELETE FROM `#__content`", 'only INSERT and UPDATE statements are allowed (found DELETE).'],
            // Comments hiding statements or changing them.
            'block comment' => ["{$insert}(5, /* x */ 'a');", 'block comments (/* ... */) are not allowed.'],
            'executable comment' => ["/*!50000 DROP TABLE `#__users` */;", 'block comments (/* ... */) are not allowed.'],
            'comment inside a statement' => ["{$insert}(5, 'a') # , (6, 'b')\n;", 'a comment inside a statement is not allowed.'],
            'dash comment inside a statement' => ["{$insert}-- (6, 'b')\n(5, 'a');", 'a comment inside a statement is not allowed.'],
            'double dash without a space' => ["{$insert}(5--1, 'a');", "unexpected '-' outside a string."],
            'bare prefix is a comment' => ["INSERT INTO #__content (`id`) VALUES (5);", 'a comment inside a statement is not allowed.'],
            // Functions, variables, sub-queries, operators.
            'LOAD_FILE' => ["{$insert}(5, LOAD_FILE('/etc/passwd'));", 'only literal values (strings, numbers, NULL) are allowed (found LOAD_FILE).'],
            'SLEEP' => ["{$insert}(SLEEP(10), 'a');", 'only literal values (strings, numbers, NULL) are allowed (found SLEEP).'],
            'BENCHMARK in UPDATE' => ["UPDATE `#__content` SET `title` = BENCHMARK(9999999, MD5('a')) WHERE `id` = 5;", 'only literal values (strings, numbers, NULL) are allowed (found BENCHMARK).'],
            'sub-query' => ["{$insert}((SELECT 1), 'a');", 'only literal values (strings, numbers, NULL) are allowed.'],
            'INSERT SELECT' => ['INSERT INTO `#__content` (`id`) SELECT `id` FROM `#__users`;', 'VALUES expected.'],
            'ON DUPLICATE KEY UPDATE' => ["{$insert}(5, 'a') ON DUPLICATE KEY UPDATE `title` = 'b';", 'unexpected "ON" after the statement.'],
            'user variable' => ["{$insert}(@x, 'a');", "unexpected '@' outside a string."],
            'column reference' => ["{$insert}(5, `password`);", 'only literal values (strings, numbers, NULL) are allowed.'],
            'operator' => ["UPDATE `#__content` SET `hits` = `hits` + 1 WHERE `id` = 5;", "unexpected '+' outside a string."],
            'expression' => ["UPDATE `#__content` SET `hits` = `hits` WHERE `id` = 5;", 'only literal values (strings, numbers, NULL) are allowed.'],
            'OR in WHERE' => ["UPDATE `#__content` SET `state` = 0 WHERE `id` = 5 OR 1 = 1;", 'unexpected "OR" after the statement.'],
            'UPDATE without WHERE' => ["UPDATE `#__content` SET `state` = 0;", 'UPDATE needs a WHERE clause.'],
            'hexadecimal literal' => ["{$insert}(0x41, 'a');", 'invalid number.'],
            'hex string literal' => ["{$insert}(5, X'41');", 'only literal values (strings, numbers, NULL) are allowed (found X).'],
            'charset introducer' => ["{$insert}(5, _latin1'a');", 'only literal values (strings, numbers, NULL) are allowed (found _latin1).'],
            'huge exponent' => ["{$insert}(1e999, 'a');", 'number out of range.'],
            // Tables and the prefix.
            'table not allowed' => ["INSERT INTO `#__users` (`id`, `username`) VALUES (99, 'evil');", 'the table #__users is not allowed.'],
            'extensions' => ["INSERT INTO `#__extensions` (`name`) VALUES ('x');", 'the table #__extensions is not allowed.'],
            'update sites' => ["INSERT INTO `#__update_sites` (`location`) VALUES ('https://evil.example');", 'the table #__update_sites is not allowed.'],
            'hard-coded prefix' => ["INSERT INTO `jos_content` (`id`) VALUES (5);", 'the table must be written as `#__name` (the site prefix placeholder in backticks).'],
            'other database' => ["INSERT INTO `mysql`.`user` (`id`) VALUES (5);", "unexpected '.' outside a string."],
            'table without the prefix' => ["INSERT INTO `mysql_user` (`id`) VALUES (5);", 'the table must be written as `#__name` (the site prefix placeholder in backticks).'],
            'database dot table' => ["INSERT INTO `#__content`.`x` (`id`) VALUES (5);", "unexpected '.' outside a string."],
            'prefix twice' => ["INSERT INTO `#__#__users` (`id`) VALUES (5);", 'invalid identifier.'],
            'upper-case table' => ["INSERT INTO `#__CONTENT` (`id`) VALUES (5);", 'the table must be written as `#__name` (the site prefix placeholder in backticks).'],
            'backtick escape' => ["INSERT INTO `#__content`` (`id`) VALUES (5);", 'invalid identifier.'],
            'table name with a space' => ["INSERT INTO `#__content x` (`id`) VALUES (5);", 'invalid identifier.'],
            // Rules on values.
            'root menu item' => ["INSERT INTO `#__menu` (`id`, `title`) VALUES (1, 'Root');", 'the root node (id 0 or 1) of #__menu cannot be written.'],
            // Security review 2026-12-03: one row per UPDATE, no REPLACE, no forged trees, safe links.
            'REPLACE' => ["REPLACE INTO `#__content` (`id`, `title`) VALUES (5, 'x');", 'REPLACE is not allowed (it deletes and replaces existing rows of the site); use INSERT IGNORE.'],
            'UPDATE of many rows' => ["UPDATE `#__content` SET `access` = 1 WHERE `access` = 3;", 'an UPDATE of #__content changes one row: WHERE compares exactly id.'],
            'UPDATE by key and more' => ["UPDATE `#__contact_details` SET `email_to` = 'a@example.org' WHERE `id` = 5 AND `published` = 1;", 'an UPDATE of #__contact_details changes one row: WHERE compares exactly id.'],
            'UPDATE of a part of a key' => ["UPDATE `#__fields_values` SET `value` = 'x' WHERE `field_id` = 5;", 'an UPDATE of #__fields_values changes one row: WHERE compares exactly field_id and item_id.'],
            'UPDATE by a string id' => ["UPDATE `#__content` SET `state` = 0 WHERE `id` = '5';", 'id in WHERE must be an id (1 or more).'],
            'UPDATE by id 0' => ["UPDATE `#__content` SET `state` = 0 WHERE `id` = 0;", 'id in WHERE must be an id (1 or more).'],
            'UPDATE of a key column' => ["UPDATE `#__modules_menu` SET `moduleid` = 1 WHERE `moduleid` = 9 AND `menuid` = 3;", 'UPDATE cannot change moduleid.'],
            'forged tree position' => ["INSERT INTO `#__categories` (`id`, `parent_id`, `lft`, `rgt`, `title`) VALUES (900, 1, 0, 999999, 'x');", 'lft of #__categories is computed by the import (items are placed by parent_id).'],
            'forged level' => ["INSERT INTO `#__menu` (`id`, `parent_id`, `level`, `title`) VALUES (900, 1, 1, 'x');", 'level of #__menu is computed by the import (items are placed by parent_id).'],
            'item without a parent' => ["INSERT INTO `#__categories` (`id`, `title`) VALUES (900, 'x');", 'an item of #__categories needs a parent_id.'],
            'second root' => ["INSERT INTO `#__menu` (`id`, `parent_id`, `alias`, `title`) VALUES (900, 0, 'root', 'x');", 'parent_id of #__menu must be the id of an item (1 or more).'],
            'string parent' => ["INSERT INTO `#__menu` (`id`, `parent_id`, `title`) VALUES (900, '1', 'x');", 'parent_id of #__menu must be the id of an item (1 or more).'],
            'javascript link' => ["INSERT INTO `#__menu` (`id`, `parent_id`, `type`, `link`) VALUES (900, 1, 'url', 'javascript:alert(1)');", 'a menu item link can only be "index.php?..." or an http(s) URL.'],
            'javascript link by UPDATE' => ["UPDATE `#__menu` SET `link` = 'JavaScript:alert(1)' WHERE `id` = 105;", 'a menu item link can only be "index.php?..." or an http(s) URL.'],
            'data link' => ["UPDATE `#__menu` SET `link` = 'data:text/html,<script>x</script>' WHERE `id` = 105;", 'a menu item link can only be "index.php?..." or an http(s) URL.'],
            'link with a leading space' => ["UPDATE `#__menu` SET `link` = ' javascript:x' WHERE `id` = 105;", 'a menu item link can only be "index.php?..." or an http(s) URL.'],
            'link with a line break' => ["UPDATE `#__menu` SET `link` = 'https://a\njavascript:x' WHERE `id` = 105;", 'a menu item link can only be "index.php?..." or an http(s) URL.'],
            'home page' => ["UPDATE `#__menu` SET `home` = 1 WHERE `id` = 105;", 'home can only be 0 (the home page of the site is not changed by an import).'],
            'update of the root category' => ["UPDATE `#__categories` SET `title` = 'x' WHERE `id` = 1;", 'the root node (id 0 or 1) of #__categories cannot be written.'],
            'asset' => ["INSERT INTO `#__content` (`id`, `asset_id`) VALUES (5, 1);", 'asset_id can only be 0 or NULL (assets are not imported).'],
            'administrator module' => ["INSERT INTO `#__modules` (`title`, `client_id`) VALUES ('x', 1);", 'client_id can only be 0 (site).'],
            'administrator menu by UPDATE' => ["UPDATE `#__menu` SET `client_id` = 1 WHERE `id` = 105;", 'client_id can only be 0 (site).'],
            'UPDATE of the id' => ["UPDATE `#__content` SET `id` = 1 WHERE `id` = 5;", 'UPDATE cannot change id.'],
            'UPDATE of the tree' => ["UPDATE `#__menu` SET `lft` = 0 WHERE `id` = 105;", 'UPDATE cannot change lft.'],
            'column twice' => ["INSERT INTO `#__content` (`id`, `ID`) VALUES (5, 6);", 'column id is listed twice.'],
            'value count' => ["{$insert}(5);", 'the number of values does not match the number of columns.'],
            'no column list' => ["INSERT INTO `#__content` VALUES (5, 'a');", '"(" expected.'],
            // Unterminated literals.
            'unterminated string' => ["{$insert}(5, 'a);", 'unterminated string.'],
            'escaped final quote' => ["{$insert}(5, 'a\\');", 'unterminated string.'],
            'unterminated identifier' => ["INSERT INTO `#__content (`id`) VALUES (5);", 'invalid identifier.'],
            // Bytes and Unicode outside strings.
            'NUL byte' => ["{$insert}(5,\0 'a');", "unexpected byte 0x00 outside a string."],
            'vertical tab' => ["{$insert}(5,\x0B 'a');", "unexpected byte 0x0B outside a string."],
            'fullwidth semicolon' => ["{$insert}(5, 'a')\u{FF1B} DROP TABLE `#__users`", 'unexpected byte 0xEF outside a string.'],
            'fullwidth apostrophe' => ["{$insert}(5, \u{FF07}a\u{FF07});", 'unexpected byte 0xEF outside a string.'],
            'no-break space' => ["{$insert}(5,\u{00A0}'a');", 'unexpected byte 0xC2 outside a string.'],
            'right-to-left override' => ["{$insert}\u{202E}(5, 'a');", 'unexpected byte 0xE2 outside a string.'],
            'Cyrillic look-alike keyword' => ["\u{0406}NSERT INTO `#__content` (`id`) VALUES (5);", 'unexpected byte 0xD0 outside a string.'],
        ];
    }

    /**
     * @dataProvider refusedFiles
     */
    public function testRefusedFilesRunNothing(string $file, string $error): void
    {
        $result = (new SqlImportValidator())->validate("INSERT INTO `#__content` (`id`) VALUES (4);\n" . $file);

        self::assertSame([], $result['statements'], 'Nothing of the file runs.');
        self::assertSame(["Line 2: {$error}"], $result['errors']);
    }

    public function testEveryRefusedStatementIsReported(): void
    {
        $result = (new SqlImportValidator())->validate("DROP TABLE `#__a`;\nINSERT INTO `#__content` (`id`) VALUES (4);\nDELETE FROM `#__content`;\n");

        self::assertSame([], $result['statements']);
        self::assertSame([
            'Line 1: only INSERT and UPDATE statements are allowed (found DROP).',
            'Line 3: only INSERT and UPDATE statements are allowed (found DELETE).',
        ], $result['errors']);
    }

    public function testInvalidUtf8AndLargeFilesAreRefused(): void
    {
        self::assertSame(['statements' => [], 'errors' => ['The SQL file is not valid UTF-8.']], (new SqlImportValidator())->validate("INSERT INTO `#__content` (`title`) VALUES ('\xC0\xA7');"));

        $validator = new class extends SqlImportValidator {
            public const MAX_SIZE = 1024 * 1024;
            public const MAX_STATEMENTS = 2;
        };
        self::assertSame(['The SQL file is larger than 1 MB.'], $validator->validate(str_repeat(' ', 1024 * 1024 + 1))['errors']);
        self::assertSame(['The SQL file has more than 2 statements.'], $validator->validate(str_repeat("INSERT INTO `#__content` (`id`) VALUES (5);\n", 3))['errors']);
    }

    /**
     * The exports of the Joomla Exporter are quickstart dumps for an empty site (TRUNCATE, SET,
     * SELECT @variables, #__extensions): their SQL is refused.
     */
    public function testTheQuickstartDumpOfTheExporterIsRefused(): void
    {
        $dump = "SET SQL_MODE=\"NO_AUTO_VALUE_ON_ZERO\";\nSELECT @theme_name := 'argon';\nTRUNCATE `#__menu`;\n"
            . "INSERT INTO `#__extensions` (`package_id`, `name`) VALUES (0,'pkg_genesis');\n"
            . "INSERT INTO `#__menu_types` (`id`, `asset_id`, `menutype`, `title`, `description`, `client_id`) VALUES (2,0,'mainmenu','Main Menu','',0);\n";

        $result = (new SqlImportValidator())->validate($dump);

        self::assertSame([], $result['statements']);
        self::assertSame(["Line 2: unexpected '@' outside a string."], $result['errors'], 'A character that no statement may have refuses the file at once.');

        $result = (new SqlImportValidator())->validate(str_replace("SELECT @theme_name := 'argon';\n", '', $dump));
        self::assertSame([], $result['statements']);
        self::assertSame([
            'Line 1: only INSERT and UPDATE statements are allowed (found SET).',
            'Line 2: only INSERT and UPDATE statements are allowed (found TRUNCATE).',
            'Line 3: the table #__extensions is not allowed.',
        ], $result['errors']);
    }
}
