import fs from 'node:fs';
import type { Page } from '@playwright/test';
import { adminTest as test, expect } from '../support/fixtures';
import { gotoHeader, gotoNav, openGenesis, waitForGenesisAjax, waitForIdle } from '../support/genesis';
import type { Platform } from '../support/platforms';
import { readZip, writeZip } from '../support/zip';

/**
 * The Joomla options of the outline import (menus, assignments, SQL), against the real Joomla site,
 * desktop viewport only, tagged @mutating. The site's own export is changed into archives that
 * describe another site (JSON is YAML):
 *
 * - joomla/menus.yaml: the site's Main Menu items Home and Article One (on the site: matched,
 *   not duplicated) and a menu "e2e-import" the site does not have, whose archive ids collide with
 *   ids of the site, with a first-level alias that the site already uses (home), a child, an alias
 *   item, and an item of a component the site does not have (with a child).
 * - outlines/<the style with assignments>/assignments.yaml: two items of e2e-import and one menu
 *   item that exists nowhere.
 * - joomla/mysql/custom.sql: an UPDATE of one existing site item by its id (accepted), or a DROP (refused).
 *
 * The archive is imported twice (the second import creates no menu item), a refused SQL file
 * changes nothing, a POST without the security token is refused. The new styles and the menu are
 * deleted at the end.
 */

interface OutlineCard {
  id: string;
  title: string;
}

const MENU = 'e2e-import';
const MENU_TITLE = 'E2E Import';

async function openOutlines(page: Page, platform: Platform) {
  await openGenesis(page, platform);
  await gotoHeader(page, platform, 'Outlines');
  await expect(page.locator('[data-genesis-outline-create]').first()).toBeVisible();
}

async function outlineCards(page: Page): Promise<OutlineCard[]> {
  return (await page.locator('[id^="outline-"]').evaluateAll((elements) =>
    elements.map((element) => ({
      id: element.id.replace(/^outline-/, ''),
      title: (element.querySelector('h4 > span:not(.float-end)')?.textContent ?? '').replace(/\s+/g, ' ').trim(),
    })),
  )).sort((a, b) => a.id.localeCompare(b.id));
}

async function deleteOutline(page: Page, platform: Platform, id: string) {
  await openOutlines(page, platform);
  const card = page.locator(`#outline-${id}`);
  await expect(card).toBeVisible();
  const confirm = waitForGenesisAjax(page, platform, new RegExp(`${id}/delete(?!/)`), 'GET');
  await card.locator('[data-g-config="delete"]').click();
  await confirm;
  const deleted = waitForGenesisAjax(page, platform, `${id}/delete/confirm`, 'POST');
  await page.locator('.genesis-dialog [data-g-delete-confirm]').click();
  const json = await (await deleted).json();
  expect(json.success, JSON.stringify(json).slice(0, 300)).not.toBe(false);
  await expect(card).toHaveCount(0);
}

/** Opens the Import page and returns its form. */
async function openImport(page: Page, platform: Platform) {
  await openOutlines(page, platform);
  await page.locator('[data-genesis-outline-import]').first().click();
  const form = page.locator('form[enctype="multipart/form-data"]').filter({ has: page.locator('input[type="file"][name="file"]') });
  await expect(form).toBeVisible({ timeout: 30_000 });
  await waitForIdle(page);
  return form;
}

/** Imports an archive with the options checked; returns the answer status and the report lines. */
async function importArchive(page: Page, platform: Platform, file: string, options: string[]): Promise<{ status: number; report: string[]; body: string }> {
  const form = await openImport(page, platform);
  for (const option of ['menus', 'assignments', 'sql']) {
    const box = form.locator(`input[type="checkbox"][name="${option}"]`);
    await expect(box, `option ${option}`).toHaveCount(1);
    await expect(box, `option ${option} is off by default`).not.toBeChecked();
    if (options.includes(option)) await box.check();
  }
  await form.locator('input[type="file"][name="file"]').setInputFiles(file);
  const answer = page.waitForResponse((response) => response.request().method() === 'POST' && response.request().resourceType() === 'document', { timeout: 120_000 });
  await form.locator('button[type="submit"]').click();
  const response = await answer;
  const status = response.status();
  const body = await response.text();
  await page.waitForLoadState('domcontentloaded');
  const report = status === 200 ? await page.locator('[data-genesis-import-message]').allTextContents() : [];
  return { status, report: report.map((line) => line.replace(/\s+/g, ' ').trim()), body };
}

/**
 * The items of a menu in the Joomla menu manager: the title cell (title, alias, note, type) of each
 * row of that menu (the manager lists the items of every menu when the menu does not exist).
 */
async function menuItems(page: Page, menutype: string, title: string): Promise<string[]> {
  await page.goto(`/administrator/index.php?option=com_menus&view=items&menutype=${menutype}&list[limit]=100&filter[search]=`);
  const rows = await page.locator('#menuitemList tbody tr').evaluateAll((elements) => elements.map((row) => ({
    item: row.querySelector('th[scope="row"]')?.textContent ?? '',
    menu: row.querySelector('th[scope="row"] + td')?.textContent ?? '',
  })));
  return rows.filter((row) => row.menu.trim() === title).map((row) => row.item.replace(/\s+/g, ' ').trim());
}

test.describe('@mutating Joomla import of menus, assignments and SQL', () => {
  test.skip(({ platform }) => platform.name !== 'joomla', 'Joomla options of the outline import');

  test('menus, assignments and SQL of an archive; repeated import; refused SQL; missing token', async ({ page, platform, diagnostics }, testInfo) => {
    // The import of the archive with refused SQL answers 400 (checked below).
    diagnostics.expectProblem(/^POST \S+option=com_genesis&view=import\S* -> HTTP 400$/, 'refused SQL answers 400');
    diagnostics.expectProblem(/status of 400 \(Bad Request\) \(\S+option=com_genesis&view=import/, 'the browser logs the 400 answer (Chromium, WebKit)', false);
    // The site's export.
    await openOutlines(page, platform);
    const before = await outlineCards(page);
    const downloading = page.waitForEvent('download');
    await page.locator('[data-genesis-outline-export]').first().click();
    const exported = testInfo.outputPath('site-export.zip');
    await (await downloading).saveAs(exported);
    const entries = readZip(fs.readFileSync(exported));
    expect([...entries.keys()]).toContain('joomla/menus.yaml');
    const menusYaml = entries.get('joomla/menus.yaml')!.toString('utf8');
    expect(menusYaml).toMatch(/menutype: mainmenu/);
    expect(menusYaml).toMatch(/component: com_content/);

    // The outline whose style has the site's menu items (provisioning assigns Main Menu to the default style).
    const assigned = [...entries.keys()].map((name) => /^outlines\/([^/]+)\/assignments\.yaml$/.exec(name)?.[1]).filter((name): name is string => !!name);
    expect(assigned.length, 'an exported style has assignments').toBeGreaterThan(0);
    const outline = assigned[0];
    const exportedAssignments = entries.get(`outlines/${outline}/assignments.yaml`)!.toString('utf8');
    expect(exportedAssignments, 'assignments by menu, path and language').toMatch(/id: \d+\s+menutype: mainmenu\s+path: [a-z0-9-]+\s+alias: [a-z0-9-]+\s+language: '\*'/);

    const item = (id: number, menutype: string, parent: number, title: string, alias: string, path: string, type: string, link: string, component = '', params: Record<string, string> = {}) =>
      ({ id, menutype, parent, title, alias, path, type, link, component, language: '*', published: 1, access: 1, browserNav: 0, home: 0, img: '', note: '', params });
    const menus = {
      menus: { mainmenu: { title: 'Main Menu', description: '' }, [MENU]: { title: MENU_TITLE, description: 'Created by the import test' } },
      items: [
        { ...item(101, 'mainmenu', 0, 'Home', 'home', 'home', 'component', 'index.php?option=com_content&view=featured', 'com_content'), home: 1 },
        item(102, 'mainmenu', 0, 'Article One', 'article-one', 'article-one', 'component', 'index.php?option=com_content&view=article&id=1', 'com_content'),
        // Archive ids that the site uses for its own items.
        item(103, MENU, 0, 'E2E Import Parent', 'e2e-parent', 'e2e-parent', 'component', 'index.php?option=com_content&view=featured', 'com_content'),
        item(104, MENU, 103, 'E2E Import Child', 'e2e-child', 'e2e-parent/e2e-child', 'url', 'https://example.com/e2e'),
        item(105, MENU, 0, 'E2E Import Home', 'home', 'home', 'heading', ''),
        item(106, MENU, 0, 'E2E Import Alias', 'e2e-alias', 'e2e-alias', 'alias', 'index.php?Itemid=', '', { aliasoptions: '103', alias_redirect: '0' }),
        item(107, MENU, 0, 'E2E Missing Component', 'e2e-missing', 'e2e-missing', 'component', 'index.php?option=com_e2emissing&view=x', 'com_e2emissing'),
        item(108, MENU, 107, 'E2E Missing Child', 'e2e-missing-child', 'e2e-missing/e2e-missing-child', 'separator', ''),
      ],
    };
    const assignments = {
      menu: [
        { id: 103, menutype: MENU, path: 'e2e-parent', alias: 'e2e-parent', language: '*', link: '', title: 'E2E Import Parent' },
        { id: 104, menutype: MENU, path: 'e2e-parent/e2e-child', alias: 'e2e-child', language: '*', link: '', title: 'E2E Import Child' },
        { id: 999, menutype: 'nomenu', path: 'nowhere', alias: 'nowhere', language: '*', link: '', title: 'Nowhere' },
      ],
    };
    const archive = (sql: string) => {
      const changed = new Map<string, Buffer | string>(entries);
      changed.set('joomla/menus.yaml', JSON.stringify(menus));
      changed.set(`outlines/${outline}/assignments.yaml`, JSON.stringify(assignments));
      changed.set('joomla/mysql/custom.sql', sql);
      return changed;
    };
    // An UPDATE changes one row, by its id: the site's "Article One" menu item (the test site is disposable).
    await page.goto('/administrator/index.php?option=com_menus&view=items&menutype=mainmenu&list[limit]=100&filter[search]=');
    const articleOne = await page.locator('#menuitemList tbody tr').filter({ hasText: 'Article One' }).locator('input[name="cid[]"]').first().getAttribute('value');
    expect(articleOne, 'id of the Article One menu item').toMatch(/^\d+$/);
    // A note of its own per run: the browsers share the site, and an UPDATE that sets the value a
    // previous browser set changes 0 rows.
    const sqlNote = `e2e-sql-${testInfo.project.name}-${Date.now()}`;
    const good = testInfo.outputPath('import-good.zip');
    fs.writeFileSync(good, writeZip(archive(`# Accepted: one UPDATE of a site item, by its id\nUPDATE \`#__menu\` SET \`note\` = '${sqlNote}' WHERE \`id\` = ${articleOne};\n`)));
    const evil = testInfo.outputPath('import-evil.zip');
    fs.writeFileSync(evil, writeZip(archive(`UPDATE \`#__menu\` SET \`note\` = 'x' WHERE \`id\` = 2;\nDROP TABLE \`#__users\`;\nSELECT LOAD_FILE('/etc/passwd') INTO OUTFILE '/tmp/x';\n`)));

    let added: OutlineCard[] = [];
    try {
      // A POST without the security token of the administration is refused.
      const form = await openImport(page, platform);
      const action = new URL((await form.getAttribute('action'))!, page.url());
      const tokens = [...action.searchParams.keys()].filter((key) => /^[0-9a-f]{32}$/.test(key));
      expect(tokens, 'the form URL carries the token').toHaveLength(1);
      action.searchParams.delete(tokens[0]);
      const forged = await page.request.post(action.toString(), {
        multipart: { file: { name: 'import.zip', mimeType: 'application/zip', buffer: fs.readFileSync(good) }, sql: '1', menus: '1' },
        maxRedirects: 0,
      });
      expect(forged.status(), 'POST without token').toBe(403);
      expect(await menuItems(page, MENU, MENU_TITLE), 'the forged request created nothing').toEqual([]);

      // A refused SQL file refuses the whole archive: nothing is created.
      const refused = await importArchive(page, platform, evil, ['menus', 'assignments', 'sql']);
      expect(refused.status, 'refused SQL').toBe(400);
      expect(refused.body).toContain('The SQL of the export file was refused, nothing was imported.');
      expect(refused.body).toContain('Line 2: only INSERT and UPDATE statements are allowed (found DROP).');
      await openOutlines(page, platform);
      expect(await outlineCards(page), 'no style was created').toEqual(before);
      expect(await menuItems(page, MENU, MENU_TITLE)).toEqual([]);

      // First import: menus, assignments and SQL.
      const first = await importArchive(page, platform, good, ['menus', 'assignments', 'sql']);
      expect(first.status, first.body.slice(0, 500)).toBe(200);
      expect(first.report).toContain(`Menus: 4 menu item(s) created, 2 already on the site, 2 not imported. New menus: ${MENU}.`);
      expect(first.report).toContain(`Menu item ${MENU}/home: the alias home is already used at that level, the item was imported as home-2.`);
      expect(first.report).toContain(`Menu item ${MENU}/e2e-missing was not imported: the site does not have the component com_e2emissing.`);
      expect(first.report).toContain(`Menu item ${MENU}/e2e-missing/e2e-missing-child was not imported: its parent item was not imported.`);
      expect(first.report).toContain('Assignments: 2 menu item(s) assigned, 1 not found on this site.');
      expect(first.report).toContain('Assignment of menu item nomenu/nowhere was not imported: the site has no such menu item.');
      expect(first.report).toContain('SQL: 1 statement(s) run, 1 row(s) changed.');

      await openOutlines(page, platform);
      const afterFirst = await outlineCards(page);
      added = afterFirst.filter((card) => !before.some((known) => known.id === card.id));
      expect(added.length, 'one new style per exported style').toBe(before.filter((card) => /^\d+$/.test(card.id)).length);

      const items = await menuItems(page, MENU, MENU_TITLE);
      expect(items.join('\n')).toContain('E2E Import Parent');
      expect(items.join('\n')).toContain('E2E Import Child');
      expect(items.join('\n')).toContain('home-2');
      expect(items.join('\n')).toContain('E2E Import Alias');
      expect(items.join('\n')).not.toContain('E2E Missing');
      expect(items, items.join('\n')).toHaveLength(4);
      const mainBefore = await menuItems(page, 'mainmenu', 'Main Menu');
      expect(mainBefore.join('\n'), 'the SQL changed the note of Article One').toContain(sqlNote);

      // The new style of the outline has the imported items assigned.
      const sourceTitle = before.find((card) => card.id !== 'default' && !card.id.startsWith('_') && card.title && afterFirst.filter((c) => c.title === card.title).length > 1);
      expect(sourceTitle, 'the copied style').toBeTruthy();
      const copies = added.filter((card) => card.title === sourceTitle!.title);
      const assignedStyle = [];
      for (const copy of copies) {
        await page.locator(`#outline-${copy.id} .outline-actions a.button-primary`).click().catch(async () => {
          await openOutlines(page, platform);
          await page.locator(`#outline-${copy.id} .outline-actions a.button-primary`).click();
        });
        await expect(page.locator('.lm-blocks[data-lm-root]')).toBeVisible({ timeout: 30_000 });
        await gotoNav(page, platform, 'assignments');
        const parent = page.locator('label.settings-param').filter({ hasText: /^\s*E2E Import Parent\s*$/ }).locator('.enabler');
        if (await parent.count() && (await parent.first().getAttribute('aria-checked')) === 'true') {
          await expect(page.locator('label.settings-param').filter({ hasText: /E2E Import Child\s*$/ }).locator('.enabler').first()).toHaveAttribute('aria-checked', 'true');
          assignedStyle.push(copy.id);
        }
        await openOutlines(page, platform);
      }
      expect(assignedStyle, 'a new style has the imported menu items').toHaveLength(1);

      // Second import of the same archive (menus and assignments): no menu item is created.
      const second = await importArchive(page, platform, good, ['menus', 'assignments']);
      expect(second.status).toBe(200);
      expect(second.report).toContain('Menus: 0 menu item(s) created, 6 already on the site, 2 not imported.');
      expect(second.report).toContain('Assignments: 2 menu item(s) assigned, 1 not found on this site.');
      expect(await menuItems(page, MENU, MENU_TITLE)).toEqual(items);
      expect(await menuItems(page, 'mainmenu', 'Main Menu')).toEqual(mainBefore);
      await openOutlines(page, platform);
      added = (await outlineCards(page)).filter((card) => !before.some((known) => known.id === card.id));

      // The imported menu items work on the site.
      const response = await page.goto('/index.php/e2e-parent');
      expect(response?.status()).toBe(200);
      // The alias item points to the new id of its target (archive id 103).
      const alias = await page.goto('/index.php/e2e-alias');
      expect(alias?.status(), 'alias of the imported parent').toBe(200);
    } finally {
      for (const card of added) {
        await deleteOutline(page, platform, card.id);
      }
      // Remove the imported menu (and its items) through the menu manager.
      await page.goto('/administrator/index.php?option=com_menus&view=menus');
      const row = page.locator('#menuList tbody tr').filter({ hasText: 'E2E Import' });
      if (await row.count()) {
        await row.locator('input[name="cid[]"]').check();
        // Joomla asks with a browser dialog or its own joomla-dialog, depending on the version.
        page.once('dialog', (dialog) => dialog.accept());
        await page.locator('#toolbar-delete button').click();
        const ok = page.locator('joomla-dialog button[data-button-ok]');
        // isVisible() does not wait (its timeout is ignored): a dialog that opened a moment later was never
        // confirmed, and the menu was left for the next browser's run.
        if (await ok.waitFor({ state: 'visible', timeout: 5_000 }).then(() => true, () => false)) await ok.click();
        await expect(page.locator('#menuList tbody tr').filter({ hasText: 'E2E Import' })).toHaveCount(0, { timeout: 30_000 });
      }
      expect(await menuItems(page, MENU, MENU_TITLE), 'the imported menu items are deleted').toEqual([]);
    }

    await openOutlines(page, platform);
    expect(await outlineCards(page)).toEqual(before);
  });
});
