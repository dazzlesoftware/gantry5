import type { Page, Response, TestInfo } from '@playwright/test';
import type { Platform } from './platforms';

/**
 * Collects browser problems during a test: console errors, uncaught page errors, failed requests and
 * HTTP 4xx/5xx responses, plus invalid Genesis admin AJAX answers (not JSON, or JSON with success=false).
 * Any collected problem fails the test (see fixtures.ts).
 *
 * KNOWN_ISSUES lists problems that are deliberately not failed. Every entry must name the platform,
 * the exact pattern and the reason; keep it empty unless the cause is outside Genesis and documented.
 */
interface KnownIssue {
  platform: Platform['name'] | '*';
  pattern: RegExp;
  reason: string;
}

export const KNOWN_ISSUES: KnownIssue[] = [
  // (intentionally empty: every console error / failed request is a failure)
];

/** Requests cancelled by the browser because the page navigated away are not failures. */
const ABORTED = /net::ERR_ABORTED|NS_BINDING_ABORTED|cancelled|Load request cancelled|Frame load interrupted/i;
/**
 * Firefox also logs a console error when a navigation cancels a web font download:
 * "downloadable font: download failed (...): status=2152398850" (0x804B0002 = NS_BINDING_ABORTED).
 * Only that status is ignored; any other font failure (404, CORS, ...) is still an error.
 */
const ABORTED_FONT = /downloadable font: download failed .*status=2152398850\b/;

export interface Problem {
  kind: 'console' | 'pageerror' | 'requestfailed' | 'http' | 'ajax';
  message: string;
}

export class Diagnostics {
  readonly problems: Problem[] = [];
  readonly warnings: string[] = [];
  readonly ajax: { url: string; status: number; ok: boolean }[] = [];
  private pending: Promise<void>[] = [];

  constructor(private readonly platform: Platform) {}

  attach(page: Page): void {
    page.on('console', (msg) => {
      if (msg.type() === 'error') {
        if (ABORTED_FONT.test(msg.text())) return;
        const location = msg.location();
        this.add('console', `${msg.text()}${location.url ? ` (${location.url}:${location.lineNumber})` : ''}`);
      } else if (msg.type() === 'warning') {
        this.warnings.push(msg.text());
      }
    });
    page.on('pageerror', (error) => this.add('pageerror', `${error.name}: ${error.message}`));
    page.on('requestfailed', (request) => {
      const failure = request.failure()?.errorText ?? 'unknown';
      if (ABORTED.test(failure)) return;
      this.add('requestfailed', `${request.method()} ${request.url()} -> ${failure}`);
    });
    page.on('response', (response) => {
      if (response.status() >= 400) {
        this.add('http', `${response.request().method()} ${response.url()} -> HTTP ${response.status()}`);
      }
      const url = new URL(response.url());
      if (this.platform.isGenesisAjax(url)) {
        this.pending.push(this.checkAjax(response));
      }
    });
  }

  private async checkAjax(response: Response): Promise<void> {
    const url = response.url();
    const status = response.status();
    let ok = false;
    try {
      const type = response.headers()['content-type'] ?? '';
      const body = await response.text();
      if (!/json/i.test(type)) {
        this.add('ajax', `${url} answered "${type}" instead of JSON: ${body.slice(0, 200)}`);
      } else {
        let json: unknown;
        try {
          json = JSON.parse(body);
        } catch (error) {
          this.add('ajax', `${url} answered invalid JSON (${(error as Error).message}): ${body.slice(0, 200)}`);
          return;
        }
        if (json && typeof json === 'object' && (json as { success?: unknown }).success === false) {
          const message = (json as { message?: string; html?: string }).message ?? (json as { html?: string }).html ?? '';
          this.add('ajax', `${url} answered success=false: ${String(message).replace(/\s+/g, ' ').slice(0, 300)}`);
        } else {
          ok = true;
        }
      }
    } catch {
      // The body is gone when the page navigated away before it was read: not an AJAX defect.
      ok = true;
    } finally {
      this.ajax.push({ url, status, ok });
    }
  }

  /** Problems a test causes on purpose (expectProblem()); each must occur at least once. */
  readonly expected: { pattern: RegExp; reason: string; seen: number; required: boolean }[] = [];

  /**
   * Declares a problem the test causes on purpose (e.g. an error answer it checks): matching problems
   * are not failures, but the test fails if none occurs (fixtures.ts), unless it is not required
   * (problems that only some browsers report, such as their console message about the answer).
   */
  expectProblem(pattern: RegExp, reason: string, required = true): void {
    this.expected.push({ pattern, reason, seen: 0, required });
  }

  private add(kind: Problem['kind'], message: string): void {
    const expected = this.expected.find((entry) => entry.pattern.test(message));
    if (expected) {
      expected.seen++;
      this.warnings.push(`[expected: ${expected.reason}] ${message}`);
      return;
    }
    const known = KNOWN_ISSUES.find((issue) => (issue.platform === '*' || issue.platform === this.platform.name) && issue.pattern.test(message));
    if (known) {
      this.warnings.push(`[known issue: ${known.reason}] ${message}`);
      return;
    }
    this.problems.push({ kind, message });
  }

  async settle(): Promise<void> {
    await Promise.all(this.pending);
  }

  async report(testInfo: TestInfo): Promise<void> {
    await this.settle();
    if (this.warnings.length) {
      await testInfo.attach('console-warnings.txt', { body: this.warnings.join('\n'), contentType: 'text/plain' });
    }
    if (this.ajax.length) {
      await testInfo.attach('genesis-ajax.json', { body: JSON.stringify(this.ajax, null, 2), contentType: 'application/json' });
    }
    if (this.problems.length) {
      await testInfo.attach('browser-problems.txt', {
        body: this.problems.map((p) => `[${p.kind}] ${p.message}`).join('\n'),
        contentType: 'text/plain',
      });
    }
  }
}
