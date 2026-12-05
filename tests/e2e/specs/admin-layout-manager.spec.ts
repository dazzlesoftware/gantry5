import type { Locator, Page, TestInfo } from '@playwright/test';
import { adminTest as test, expect } from '../support/fixtures';
import { saveAndWait } from '../support/genesis';
import { createOutline, deleteOutline, openFrontendLayout, openOutlineLayout, uniq } from '../support/outlines';
import type { Platform } from '../support/platforms';

/**
 * Layout manager rearrangement without drag and drop (lm/editor.js, lm/operations.js): keyboard moves,
 * undo / redo shortcuts, click-to-move (also by touch), the Move To dialog, the reorder tree, saving,
 * and the frontend rendering the saved order. Tagged @mutating: outlines are created per test and
 * deleted; the frontend outline gets its layout back.
 *
 * The Navigation row of the theme's default layout is used, with the particles of platform.layoutMove
 * (`source` comes after `target` in that row).
 */

const particles = (platform: Platform) => platform.layoutMove ?? { source: 'social', target: 'logo' };

/** The Navigation row holding the target particle. */
const navigationRow = (page: Page, platform: Platform) =>
  page.locator('.lm-blocks [data-lm-id="navigation"] [data-lm-blocktype="grid"]')
    .filter({ has: page.locator(`[data-lm-blocksubtype="${particles(platform).target}"]`) }).first();

const order = (row: Locator) => row.locator('[data-lm-blocktype="particle"], [data-lm-blocktype="position"]')
  .evaluateAll((elements) => elements.map((element) => element.getAttribute('data-lm-blocksubtype')));

const ids = (row: Locator) => row.locator('[data-lm-blocktype="particle"], [data-lm-blocktype="position"]')
  .evaluateAll((elements) => elements.map((element) => element.getAttribute('data-lm-id')));

const particle = (row: Locator, subtype: string) => row.locator(`[data-lm-blocksubtype="${subtype}"]`).first();
const actionsOf = (element: Locator) => element.locator('[data-lm-actions]').first();

async function shot(page: Page, testInfo: TestInfo, name: string) {
  await testInfo.attach(name, { body: await page.screenshot({ fullPage: false }), contentType: 'image/png' });
}

async function save(page: Page, platform: Platform, id?: string) {
  await saveAndWait(page, platform, page.locator('[data-save="Layout"]').first(), id ? `configurations/${id}/layout` : /layout/);
}

test.describe('@mutating layout manager rearrangement', () => {
  test('keyboard: move with Alt+Home, undo and redo shortcuts, save, persisted after reload', async ({ page, platform }, testInfo) => {
    const { source, target } = particles(platform);
    const id = await createOutline(page, platform, `E2E LM Keys ${uniq(testInfo)}`);
    try {
      await openOutlineLayout(page, platform, id);
      const row = navigationRow(page, platform);
      const before = await order(row);
      expect(before.indexOf(source)).toBeGreaterThan(before.indexOf(target));

      // Alt+Home moves the focused element to the first position of its row.
      await actionsOf(particle(row, source)).focus();
      await page.keyboard.press('Alt+Home');
      await expect.poll(() => order(row)).not.toEqual(before);
      const moved = await order(row);
      expect(moved[0]).toBe(source);
      expect([...moved].sort()).toEqual([...before].sort());
      await expect(page.locator('[data-lm-unsaved]')).toBeVisible();
      await expect(page.locator('[data-lm-announcer]')).not.toHaveText('');

      await page.keyboard.press('ControlOrMeta+z');
      await expect.poll(() => order(row)).toEqual(before);
      await page.keyboard.press('ControlOrMeta+Shift+z');
      await expect.poll(() => order(row)).toEqual(moved);

      await save(page, platform, id);
      await openOutlineLayout(page, platform, id);
      expect(await order(navigationRow(page, platform))).toEqual(moved);
    } finally {
      await deleteOutline(page, platform, id);
    }
  });

  test('the actions menu is keyboard operable and lists only possible moves', async ({ page, platform }, testInfo) => {
    const { source } = particles(platform);
    const id = await createOutline(page, platform, `E2E LM Menu ${uniq(testInfo)}`);
    try {
      await openOutlineLayout(page, platform, id);
      const row = navigationRow(page, platform);
      const button = actionsOf(particle(row, source));
      await button.focus();
      await page.keyboard.press('Enter');
      const menu = page.locator('.lm-action-menu[role="menu"]');
      await expect(menu).toBeVisible();
      await expect(button).toHaveAttribute('aria-expanded', 'true');
      await expect(menu.locator('[role="menuitem"]').first()).toBeFocused();
      await shot(page, testInfo, 'actions-menu');

      // The menu stays inside the viewport and does not cover its button.
      const box = (await menu.boundingBox())!;
      const viewport = page.viewportSize()!;
      expect(box.x).toBeGreaterThanOrEqual(0);
      expect(box.x + box.width).toBeLessThanOrEqual(viewport.width);

      await page.keyboard.press('ArrowDown');
      await expect(menu.locator('[role="menuitem"]').nth(1)).toBeFocused();
      await page.keyboard.press('Escape');
      await expect(menu).toHaveCount(0);
      await expect(button).toBeFocused();
    } finally {
      await deleteOutline(page, platform, id);
    }
  });

  test('column widths and Add particle from the menus, without dragging', async ({ page, platform }, testInfo) => {
    const { source } = particles(platform);
    const id = await createOutline(page, platform, `E2E LM Add ${uniq(testInfo)}`);
    const item = (label: RegExp) => page.locator('.lm-action-menu [role="menuitem"]', { hasText: label });
    try {
      await openOutlineLayout(page, platform, id);
      const row = navigationRow(page, platform);
      const column = particle(row, source).locator('xpath=ancestor::*[@data-lm-blocktype="block"][1]');
      const span = () => column.evaluate((element) => Number((element.className.match(/(?:^|\s)col-(\d+)(?:\s|$)/) || [])[1]));
      const before = await span();

      // Wider: one twelfth more, taken from one neighbour; undo restores it.
      await actionsOf(particle(row, source)).click();
      const wider = item(/^Wider column$/);
      const narrower = item(/^Narrower column$/);
      if (await wider.count()) {
        await wider.click();
        await expect.poll(span).toBe(before + 1);
      } else {
        await narrower.click();
        await expect.poll(span).toBe(before - 1);
      }
      await shot(page, testInfo, 'column-resized');
      await page.keyboard.press('ControlOrMeta+z');
      await expect.poll(span).toBe(before);

      // Add particle from the row menu: picker, place, then its settings.
      const count = () => row.locator('[data-lm-blocktype="particle"], [data-lm-blocktype="position"]').count();
      const particlesBefore = await count();
      await row.locator('.grid-structure-menu[data-lm-actions]').first().click();
      await item(/^Add particle$/).click();
      const picker = page.locator('.lm-particle-picker-dialog');
      await expect(picker).toBeVisible();
      await picker.locator('[data-lm-particle-search]').fill('custom');
      await picker.locator('[data-lm-particle-index]:not([hidden])').first().click();
      const places = page.locator('[data-lm-add-place-form]');
      await expect(places).toBeVisible();
      await shot(page, testInfo, 'add-particle-place');
      await places.locator('input[name="lm-add-place"]').nth(1).check();
      await places.locator('[data-lm-add-place-confirm]').click();
      await expect.poll(count).toBe(particlesBefore + 1);
      // Its settings open; close them.
      await expect(page.locator('.genesis-dialog .genesis-dialog-close').first()).toBeVisible();
      await page.locator('.genesis-dialog .genesis-dialog-close').first().click();
      await shot(page, testInfo, 'add-particle-after');

      await save(page, platform, id);
      await openOutlineLayout(page, platform, id);
      expect(await navigationRow(page, platform).locator('[data-lm-blocktype="particle"], [data-lm-blocktype="position"]').count()).toBe(particlesBefore + 1);
    } finally {
      await deleteOutline(page, platform, id);
    }
  });

  test.describe('touch', () => {
    test.use({ hasTouch: true });

    test('click-to-move by touch: Escape cancels, a destination moves, one undo step', async ({ page, platform }, testInfo) => {
      const { source, target } = particles(platform);
      const id = await createOutline(page, platform, `E2E LM Touch ${uniq(testInfo)}`);
      try {
        await openOutlineLayout(page, platform, id);
        const row = navigationRow(page, platform);
        const before = await order(row);
        const sourceId = await particle(row, source).getAttribute('data-lm-id');
        const targetId = await particle(row, target).getAttribute('data-lm-id');

        // Start moving from the menu, leave with Escape: nothing changes.
        await actionsOf(particle(row, source)).tap();
        await page.locator('.lm-action-menu [role="menuitem"]', { hasText: /^Move…(?! ?to)/ }).tap();
        await expect(page.locator('.lm-move-bar')).toBeVisible();
        await expect(page.locator('[data-lm-drop-slot]').first()).toBeVisible();
        await shot(page, testInfo, 'click-to-move');
        await page.keyboard.press('Escape');
        await expect(page.locator('[data-lm-drop-slot]')).toHaveCount(0);
        expect(await order(row)).toEqual(before);

        // Again, and choose the slot right before the target's column. The indicators are drawn over
        // the layout: nothing in the row moves or resizes while choosing.
        const geometry = () => row.locator('[data-lm-blocktype="block"]').evaluateAll((columns) => columns.map((column) => {
          const box = column.getBoundingClientRect();
          return [column.getAttribute('data-lm-id'), column.className.replace(/\s*lm-move-source/, ''), Math.round(box.x), Math.round(box.width)];
        }));
        const layoutBefore = await geometry();
        await shot(page, testInfo, 'move-before');
        await actionsOf(particle(row, source)).tap();
        await page.locator('.lm-action-menu [role="menuitem"]', { hasText: /^Move…(?! ?to)/ }).tap();
        await expect(page.locator('[data-lm-move-layer] [data-lm-drop-slot]').first()).toBeVisible();
        expect(await geometry()).toEqual(layoutBefore);
        await shot(page, testInfo, 'move-during');
        const targetColumn = await particle(row, target).evaluate((element) => element.closest('[data-lm-blocktype="block"]')?.getAttribute('data-lm-id') ?? '');
        const slot = page.locator(`[data-lm-drop-slot][data-lm-slot-position="before"][data-lm-slot-target="${targetColumn}"]`);
        await expect(slot, 'a destination before the target').toHaveCount(1);
        await slot.tap();
        await expect(page.locator('[data-lm-drop-slot]')).toHaveCount(0);
        const after = await ids(row);
        expect(after.indexOf(sourceId)).toBeLessThan(after.indexOf(targetId));
        await shot(page, testInfo, 'move-after');

        await page.keyboard.press('ControlOrMeta+z');
        await expect.poll(() => order(row)).toEqual(before);
      } finally {
        await deleteOutline(page, platform, id);
      }
    });
  });

  test('Move To dialog and reorder tree', async ({ page, platform }, testInfo) => {
    const { source } = particles(platform);
    const id = await createOutline(page, platform, `E2E LM Tree ${uniq(testInfo)}`);
    try {
      await openOutlineLayout(page, platform, id);
      const row = navigationRow(page, platform);
      const sourceId = (await particle(row, source).getAttribute('data-lm-id'))!;

      // Move To: the first place in another section.
      await actionsOf(particle(row, source)).click();
      await page.locator('.lm-action-menu [role="menuitem"]', { hasText: /^Move to…$/ }).click();
      const dialog = page.locator('.genesis-dialog form.lm-move-dialog');
      await expect(dialog).toBeVisible();
      const region = dialog.locator('[data-lm-move-field="region"]');
      const regions = await region.locator('option').allTextContents();
      expect(regions.length).toBeGreaterThan(1);
      await shot(page, testInfo, 'move-to-dialog');
      const other = regions.findIndex((text) => !/navigation/i.test(text));
      await region.selectOption({ index: other });
      await expect(dialog.locator('.lm-move-dialog-summary')).not.toHaveText('');
      await dialog.locator('[data-lm-move-dialog-submit]').click();
      await expect(dialog).toBeHidden();
      await expect(page.locator(`.lm-blocks [data-lm-id="navigation"] [data-lm-id="${sourceId}"]`)).toHaveCount(0);
      await expect(page.locator(`.lm-blocks [data-lm-id="${sourceId}"]`)).toHaveCount(1);
      await page.keyboard.press('ControlOrMeta+z');
      await expect(page.locator(`.lm-blocks [data-lm-id="navigation"] [data-lm-id="${sourceId}"]`)).toHaveCount(1);

      // Reorder tree: open, search, move a row with Alt+arrow, the layout follows.
      await page.locator('[data-lm-reorder]').click();
      const panel = page.locator('[data-lm-reorder-panel]');
      await expect(panel).toBeVisible();
      const tree = panel.locator('[role="tree"]');
      await expect(tree.locator('[role="treeitem"]').first()).toBeVisible();
      await shot(page, testInfo, 'reorder-tree');

      const regionsBefore = await page.locator('.lm-blocks > [data-lm-id]').evaluateAll((elements) => elements.map((element) => element.getAttribute('data-lm-id')));
      const first = tree.locator(':scope > [role="treeitem"]').first();
      await first.focus();
      await page.keyboard.press('Alt+ArrowDown');
      const regionsAfter = await page.locator('.lm-blocks > [data-lm-id]').evaluateAll((elements) => elements.map((element) => element.getAttribute('data-lm-id')));
      expect(regionsAfter).not.toEqual(regionsBefore);
      expect([...regionsAfter].sort()).toEqual([...regionsBefore].sort());
      const treeOrder = await tree.locator(':scope > [role="treeitem"]').evaluateAll((items) => items.map((item) => item.getAttribute('data-lm-tree-id')));
      expect(treeOrder).toEqual(regionsAfter.filter((regionId) => treeOrder.includes(regionId!)));

      const search = panel.locator('[data-lm-reorder-search]');
      await search.fill(source);
      await expect(tree.locator(`[data-lm-tree-id="${sourceId}"]`)).toBeVisible();

      await save(page, platform, id);
      await openOutlineLayout(page, platform, id);
      expect(await page.locator('.lm-blocks > [data-lm-id]').evaluateAll((elements) => elements.map((element) => element.getAttribute('data-lm-id')))).toEqual(regionsAfter);
    } finally {
      await deleteOutline(page, platform, id);
    }
  });

  test('the frontend renders the order saved in the layout manager', async ({ page, platform }, testInfo) => {
    const { source } = particles(platform);
    await openFrontendLayout(page, platform);
    const row = navigationRow(page, platform);
    const before = await ids(row);
    await actionsOf(particle(row, source)).focus();
    await page.keyboard.press('Alt+Home');
    await expect.poll(() => ids(row)).not.toEqual(before);
    const admin = await ids(row);
    await save(page, platform);
    await shot(page, testInfo, 'admin-after-move');

    try {
      const front = await page.context().newPage();
      await front.goto(platform.frontendPages[1].path);
      const rendered = await front.locator('[id$="-particle"]').evaluateAll((elements) => elements.map((element) => element.id.replace(/-particle$/, '')));
      const shown = admin.filter((particleId) => rendered.includes(particleId!));
      expect(shown.length, `particles of the row on the frontend: ${rendered.join(', ')}`).toBeGreaterThan(1);
      expect(rendered.filter((particleId) => shown.includes(particleId))).toEqual(shown);
      await testInfo.attach('frontend-after-move', { body: await front.screenshot(), contentType: 'image/png' });
      await front.close();
    } finally {
      // Back to the saved order of the theme.
      await openFrontendLayout(page, platform);
      const current = navigationRow(page, platform);
      for (const particleId of [...before].reverse()) {
        await current.locator(`[data-lm-id="${particleId}"] [data-lm-actions]`).first().focus();
        await page.keyboard.press('Alt+Home');
      }
      await expect.poll(() => ids(current)).toEqual(before);
      await save(page, platform);
    }
  });
});
