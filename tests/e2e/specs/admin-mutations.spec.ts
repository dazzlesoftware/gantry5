import { adminTest as test, expect } from '../support/fixtures';
import { gotoNav, mouseDrag, openGenesis, saveAndWait, waitForGenesisAjax } from '../support/genesis';
import { createOutline, deleteOutline, openOutlineLayout, openOutlines, titleMatch, uniq } from '../support/outlines';

/**
 * Admin checks that change data (desktop viewport only, tagged @mutating).
 * Tests of a file run in order in one worker (fullyParallel: false); bin/e2e runs them with one worker,
 * after the read-only checks. They restore what they change: outlines they create are deleted, edited particle/style values are put back.
 */

test.describe('@mutating Genesis admin changes', () => {
  test('outline create, duplicate and delete', async ({ page, platform }, testInfo) => {
    const title = `E2E ${uniq(testInfo)}`;
    const id = await createOutline(page, platform, title);

    // Duplicate it.
    const card = page.locator(`#outline-${id}`);
    const form = waitForGenesisAjax(page, platform, `${id}/duplicate`, 'POST');
    await card.locator('[data-genesis-outline-duplicate]').click();
    await form;
    const dialog = page.locator('.genesis-dialog');
    await dialog.locator('input[name="title"]').fill(`${title} Copy`);
    const duplicated = waitForGenesisAjax(page, platform, `${id}/duplicate/new`, 'POST');
    await dialog.locator('[data-g-outline-create-confirm]').click();
    const json = await (await duplicated).json();
    expect(json.success).not.toBe(false);
    const copyId = String(json.id ?? '').replace(/^outline-/, '');
    expect(copyId).not.toBe('');
    expect(copyId).not.toBe(id);

    // Both persist after a reload.
    await openOutlines(page, platform);
    await expect(page.locator(`#outline-${id}`)).toContainText(titleMatch(title));
    await expect(page.locator(`#outline-${copyId}`)).toContainText(titleMatch(`${title} Copy`));

    await deleteOutline(page, platform, copyId);
    await deleteOutline(page, platform, id);
  });

  test('layout manager: drag a particle to another position, save, persisted after reload', async ({ page, platform }, testInfo) => {
    // New particles are added through the "+" column picker (a click dialog) in this Genesis version;
    // drag & drop moves existing particles. Move "Social" (phpBB: the Tagline, see platform.layoutDrag) in
    // front of "Logo" in the Navigation row.
    const { source, target } = platform.layoutDrag ?? { source: 'social', target: 'logo' };
    const id = await createOutline(page, platform, `E2E Layout ${uniq(testInfo)}`);
    try {
      await openOutlineLayout(page, platform, id);
      const row = page.locator('.lm-blocks [data-lm-id="navigation"] [data-lm-blocktype="grid"]').filter({ has: page.locator(`[data-lm-blocksubtype="${target}"]`) }).first();
      const order = () => row.locator('[data-lm-blocktype="particle"]').evaluateAll((els) => els.map((e) => e.getAttribute('data-lm-blocksubtype')));
      const before = await order();
      expect(before).toEqual(expect.arrayContaining([target, source]));
      expect(before.indexOf(source)).toBeGreaterThan(before.indexOf(target));

      const moved = row.locator(`[data-lm-blocksubtype="${source}"]`).first();
      const anchor = row.locator(`[data-lm-blocksubtype="${target}"]`).first();
      // Drag and drop is off by default (layout manager toolbar toggle).
      const dragToggle = page.locator('[data-lm-dragdrop]').first();
      if ((await dragToggle.getAttribute('aria-pressed')) !== 'true') await dragToggle.click();
      await expect(dragToggle).toHaveAttribute('aria-pressed', 'true');
      await mouseDrag(page, moved.locator('.title').first(), anchor, { x: 4 });
      await expect.poll(order, { message: 'particle order after the drop' }).not.toEqual(before);
      const after = await order();
      expect(after.indexOf(source), `order after drop: ${after.join(', ')}`).toBeLessThan(after.indexOf(target));
      expect([...after].sort()).toEqual([...before].sort());

      await saveAndWait(page, platform, page.locator('[data-save="Layout"]').first(), `configurations/${id}/layout`);

      // Reload the layout of the outline from the server.
      await openOutlineLayout(page, platform, id);
      expect(await order()).toEqual(after);
    } finally {
      await deleteOutline(page, platform, id);
    }
  });

  test('assignments: toggle an assignment, save, persisted after reload', async ({ page, platform }, testInfo) => {
    const id = await createOutline(page, platform, `E2E Assign ${uniq(testInfo)}`);
    try {
      await openOutlineLayout(page, platform, id);
      await gotoNav(page, platform, 'assignments');
      const toggles = page.locator('.cards-wrapper .settings-param-wrapper .enabler[role="checkbox"]');
      await expect(toggles.first()).toBeVisible();
      const toggle = toggles.first();
      const label = await toggle.getAttribute('aria-label');
      expect(await toggle.getAttribute('aria-checked')).toBe('false');
      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-checked', 'true');

      await saveAndWait(page, platform, page.locator('[data-save="Assignments"]').first(), `configurations/${id}/assignments`);

      await openOutlineLayout(page, platform, id);
      await gotoNav(page, platform, 'assignments');
      const reloaded = page.locator('.cards-wrapper .settings-param-wrapper .enabler[role="checkbox"]').first();
      expect(await reloaded.getAttribute('aria-label')).toBe(label);
      await expect(reloaded).toHaveAttribute('aria-checked', 'true');
    } finally {
      await deleteOutline(page, platform, id);
    }
  });

  test('particle settings: edit, save, persisted after reload and visible on the frontend', async ({ page, platform }, testInfo) => {
    const owner = `E2E Owner ${uniq(testInfo)}`;
    const field = 'particles[copyright][owner]';

    async function openFrontendLayout() {
      if (!platform.frontendOutlineTitle) {
        await openGenesis(page, platform);
        await gotoNav(page, platform, 'layout');
        return;
      }
      await openOutlines(page, platform);
      const card = page.locator('[id^="outline-"]').filter({ has: page.locator('h4', { hasText: platform.frontendOutlineTitle }) }).first();
      const id = (await card.getAttribute('id'))!.replace(/^outline-/, '');
      await openOutlineLayout(page, platform, id);
    }

    async function editOwner(value: string): Promise<string> {
      await openFrontendLayout();
      const settings = waitForGenesisAjax(page, platform, /layout\/particle\/copyright-/, 'POST');
      await page.locator('.lm-blocks [data-lm-blocksubtype="copyright"] [data-lm-settings]').first().click();
      await settings;
      const dialog = page.locator('.genesis-dialog');
      const input = dialog.locator(`input[name="${field}"]`);
      await expect(input).toBeVisible();
      const previous = await input.inputValue();
      await input.fill(value);
      await input.dispatchEvent('change');
      // A layout particle inherits each field from Particle Defaults until its override toggle is on.
      const override = dialog.locator('.settings-param', { has: page.locator(`input[name="${field}"]`) }).locator('input.settings-param-toggle');
      await expect(override).toHaveCount(1);
      if (!(await override.isChecked())) await override.check({ force: true });
      await expect(override).toBeChecked();
      await expect(input).toHaveValue(value);
      await saveAndWait(page, platform, dialog.locator('[data-apply-and-save]').first(), /layout/);
      await expect(dialog).toBeHidden();
      return previous;
    }

    const original = await editOwner(owner);
    try {
      // Persisted: the settings dialog shows the new value after a full reload.
      await openFrontendLayout();
      await page.locator('.lm-blocks [data-lm-blocksubtype="copyright"] [data-lm-settings]').first().click();
      await expect(page.locator(`.genesis-dialog input[name="${field}"]`)).toHaveValue(owner);
      await page.locator('.genesis-dialog .genesis-dialog-close').first().click();

      // Visible on the frontend.
      const front = await page.context().newPage();
      await front.goto(platform.frontendPages[1].path);
      await expect(front.locator('.g-copyright')).toContainText(owner);
      await front.close();
    } finally {
      await editOwner(original);
    }
  });

  test('styles: change a colour, save, persisted after reload and applied on the frontend', async ({ page, platform }) => {
    const field = 'styles[base][background]';
    const color = '#f1f2f3';

    async function setColor(value: string): Promise<string> {
      await openGenesis(page, platform);
      await gotoNav(page, platform, 'styles');
      const input = page.locator(`input[name="${field}"]`);
      await expect(input).toBeAttached();
      const previous = await input.inputValue();
      await input.fill(value);
      await input.press('Tab');
      await saveAndWait(page, platform, page.locator('[data-save="Styles"]').first(), /styles/);
      return previous;
    }

    const original = await setColor(color);
    try {
      await openGenesis(page, platform);
      await gotoNav(page, platform, 'styles');
      await expect(page.locator(`input[name="${field}"]`)).toHaveValue(color);

      const front = await page.context().newPage();
      await front.goto(platform.frontendPages[1].path);
      await expect(front.locator('#g-page-surround')).toHaveCSS('background-color', 'rgb(241, 242, 243)');
      await front.close();
    } finally {
      await setColor(original);
    }
  });
});
