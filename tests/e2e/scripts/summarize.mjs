#!/usr/bin/env node
// Summarises a Playwright JSON report: counts per project (platform x browser x viewport) and the
// first lines of every failure. Usage: node scripts/summarize.mjs [artifacts/results.json ...] [--failures]
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const args = process.argv.slice(2);
const showFailures = args.includes('--failures');
const files = args.filter((a) => !a.startsWith('--'));
if (!files.length) files.push(path.join(here, '..', 'artifacts', 'results.json'));

const strip = (s) => String(s ?? '').replace(/\x1b\[[0-9;]*m/g, '');
const counts = new Map();
const failures = [];

function walk(suite, titles = []) {
  for (const child of suite.suites ?? []) walk(child, suite.title ? [...titles, suite.title] : titles);
  for (const spec of suite.specs ?? []) {
    for (const test of spec.tests ?? []) {
      const project = test.projectName;
      const last = test.results?.[test.results.length - 1];
      let status = last?.status ?? 'skipped';
      if (test.status === 'skipped' || status === 'skipped') status = 'skipped';
      else if (status === 'passed') status = 'passed';
      else status = 'failed';
      const entry = counts.get(project) ?? { passed: 0, failed: 0, skipped: 0 };
      entry[status] += 1;
      counts.set(project, entry);
      if (status === 'failed') {
        const message = (last?.errors ?? []).map((e) => strip(e.message).split('\n').slice(0, 12).join('\n')).join('\n');
        failures.push({ project, title: [...titles, spec.title].filter(Boolean).join(' › '), message });
      }
    }
  }
}

for (const file of files) {
  if (!fs.existsSync(file)) {
    console.error(`missing report ${file}`);
    continue;
  }
  walk(JSON.parse(fs.readFileSync(file, 'utf8')));
}

const rows = [...counts.entries()].sort(([a], [b]) => a.localeCompare(b));
const total = { passed: 0, failed: 0, skipped: 0 };
console.log('project'.padEnd(32), 'passed', 'failed', 'skipped');
for (const [project, c] of rows) {
  console.log(project.padEnd(32), String(c.passed).padStart(6), String(c.failed).padStart(6), String(c.skipped).padStart(7));
  for (const k of Object.keys(total)) total[k] += c[k];
}
console.log('TOTAL'.padEnd(32), String(total.passed).padStart(6), String(total.failed).padStart(6), String(total.skipped).padStart(7));

if (showFailures) {
  for (const f of failures) {
    console.log(`\n--- [${f.project}] ${f.title}\n${f.message}`);
  }
}
process.exitCode = total.failed ? 1 : 0;
