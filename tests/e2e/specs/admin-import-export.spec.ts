import fs from 'node:fs';
import type { Page } from '@playwright/test';
import { adminTest as test, expect } from '../support/fixtures';
import { gotoHeader, openGenesis, waitForGenesisAjax, waitForIdle } from '../support/genesis';
import type { Platform } from '../support/platforms';

/**
 * Outline export and import (Html\Export, Html\Import) on every platform, desktop viewport only,
 * tagged @mutating: the export of the site is downloaded from the Outlines page and imported again
 * through the Import page.
 *
 * - WordPress, Grav, Grav 2: the archive replaces the outlines with the same outlines (and menus,
 *   positions or widgets with the same ones): the Outlines page lists the same outlines afterwards.
 * - Joomla: every template style of the archive becomes a new template style (the base and system
 *   outlines replace their configuration); the test deletes the new styles at the end.
 */

interface OutlineCard {
  id: string;
  title: string;
}

/** The entry names of a zip file (its central directory). */
function zipEntryNames(zip: Buffer): string[] {
  const end = zip.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
  expect(end, 'end of central directory record').toBeGreaterThanOrEqual(0);
  const count = zip.readUInt16LE(end + 10);
  let offset = zip.readUInt32LE(end + 16);
  const names: string[] = [];
  for (let i = 0; i < count; i++) {
    expect(zip.readUInt32LE(offset), `central directory entry ${i}`).toBe(0x02014b50);
    const nameLength = zip.readUInt16LE(offset + 28);
    const extraLength = zip.readUInt16LE(offset + 30);
    const commentLength = zip.readUInt16LE(offset + 32);
    names.push(zip.subarray(offset + 46, offset + 46 + nameLength).toString('utf8'));
    offset += 46 + nameLength + extraLength + commentLength;
  }
  return names.sort();
}

async function openOutlines(page: Page, platform: Platform) {
  await openGenesis(page, platform);
  await gotoHeader(page, platform, 'Outlines');
  await expect(page.locator('[data-genesis-outline-create]').first()).toBeVisible();
}

/** The outline cards of the Outlines page: id and title (without the "(ID: ...)" part). */
async function outlineCards(page: Page): Promise<OutlineCard[]> {
  const cards = await page.locator('[id^="outline-"]').evaluateAll((elements) =>
    elements.map((element) => ({
      id: element.id.replace(/^outline-/, ''),
      title: (element.querySelector('h4 > span:not(.float-end)')?.textContent ?? '').replace(/\s+/g, ' ').trim(),
    })),
  );
  expect(cards.length, 'outline cards').toBeGreaterThan(0);
  return cards.sort((a, b) => a.id.localeCompare(b.id));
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

test.describe('@mutating Genesis outline export and import', () => {
  test('export the outlines, then import the export file again', async ({ page, platform }, testInfo) => {
    await openOutlines(page, platform);
    const before = await outlineCards(page);

    // Export: the Outlines page links to the Export page, which sends the archive.
    const exportLink = page.locator('[data-genesis-outline-export]').first();
    await expect(exportLink).toBeVisible();
    const downloading = page.waitForEvent('download');
    await exportLink.click();
    const download = await downloading;
    expect(download.suggestedFilename()).toMatch(/^[A-Za-z0-9_.-]+-export\.zip$/);
    const file = testInfo.outputPath(download.suggestedFilename());
    await download.saveAs(file);
    const zip = fs.readFileSync(file);
    expect(zip.subarray(0, 4).toString('latin1'), 'zip file signature').toBe('PK\u0003\u0004');
    const entries = zipEntryNames(zip);
    expect(entries).toEqual(expect.arrayContaining(['export.yaml', 'outlines/outlines.yaml']));
    expect(entries.some((name) => /^outlines\/default\/[^/]+\.yaml$/.test(name)), `base outline files in ${entries.join(', ')}`).toBe(true);
    for (const name of entries) {
      expect(name, 'archive entry names').toMatch(/^(export\.yaml|outlines\/|menus\/|positions\/|files\/|content\/|joomla\/mysql\/custom\.sql$|joomla\/menus\.yaml$)/);
    }
    if (platform.name === 'joomla') {
      expect(entries).toContain('joomla/mysql/custom.sql');
      expect(entries).toContain('joomla/menus.yaml');
    }

    // Import: the Outlines page links to the Import page (every platform has the outline import).
    await openOutlines(page, platform);
    const importLink = page.locator('[data-genesis-outline-import]').first();
    await expect(importLink).toBeVisible();
    await importLink.click();
    const form = page.locator('form[enctype="multipart/form-data"]').filter({ has: page.locator('input[type="file"][name="file"]') });
    await expect(form).toBeVisible({ timeout: 30_000 });
    await waitForIdle(page);
    // Only Grav converts the pages of Joomla archives, and only when asked (it replaces all pages).
    const pages = form.locator('input[type="checkbox"][name="pages"]');
    if (platform.name === 'grav' || platform.name === 'grav2') {
      await expect(pages).toHaveCount(1);
      await expect(pages).not.toBeChecked();
    } else {
      await expect(pages).toHaveCount(0);
    }
    // Only WordPress imports widgets; adding them as copies is an option, off by default.
    const copies = form.locator('input[type="checkbox"][name="widget_copies"]');
    if (platform.name === 'wordpress') {
      await expect(copies).toHaveCount(1);
      await expect(copies).not.toBeChecked();
    } else {
      await expect(copies).toHaveCount(0);
    }

    await form.locator('input[type="file"][name="file"]').setInputFiles(file);
    const answer = page.waitForResponse((response) => response.request().method() === 'POST' && response.request().resourceType() === 'document', { timeout: 120_000 });
    await form.locator('button[type="submit"]').click();
    expect((await answer).status(), 'import answer').toBe(200);
    await expect(page.locator('.alert-success')).toBeVisible({ timeout: 60_000 });

    // WordPress: the site's own export brings back its own widgets, no new ones (WidgetImporter). The test
    // site has the default block widgets of WordPress in its sidebar, so the report always lists them.
    const widgetReport = page.locator('[data-genesis-import-widgets] li');
    if (platform.name === 'wordpress') {
      await expect(widgetReport, 'the widget report of the import').toHaveCount(1);
      expect(await widgetReport.getAttribute('data-action'), 'widget import action').toBe('unchanged');
      await expect(widgetReport).toContainText(/: [1-9]\d*$/);
    } else {
      await expect(widgetReport).toHaveCount(0);
    }

    await openOutlines(page, platform);
    const after = await outlineCards(page);

    if (platform.name !== 'joomla') {
      // The archive replaced the outlines with the same outlines.
      expect(after).toEqual(before);
      return;
    }

    // Joomla: one new template style for each template style of the archive, with its title.
    const known = new Set(before.map((card) => card.id));
    const added = after.filter((card) => !known.has(card.id));
    try {
      const styles = before.filter((card) => /^\d+$/.test(card.id));
      expect(styles.length, 'template styles before the import').toBeGreaterThan(0);
      for (const card of before) {
        expect(after, `outline ${card.id} is kept`).toContainEqual(card);
      }
      expect(added.map((card) => card.title).sort(), 'titles of the new styles').toEqual(styles.map((card) => card.title).sort());
      for (const card of added) {
        expect(card.id, 'new outlines are template styles').toMatch(/^\d+$/);
      }

      // The new styles have their configuration: the layout manager opens them.
      const first = added[0];
      const layout = waitForGenesisAjax(page, platform, `configurations/${first.id}/layout`);
      await page.locator(`#outline-${first.id} .outline-actions a.button-primary`).click();
      expect((await layout).status()).toBe(200);
      await expect(page.locator('.lm-blocks[data-lm-root]')).toBeVisible();
      await expect(page.locator('.lm-blocks [data-lm-blocktype="particle"]').first()).toBeAttached();
      await waitForIdle(page);
    } finally {
      for (const card of added) {
        await deleteOutline(page, platform, card.id);
      }
    }

    await openOutlines(page, platform);
    expect(await outlineCards(page)).toEqual(before);
  });
});
