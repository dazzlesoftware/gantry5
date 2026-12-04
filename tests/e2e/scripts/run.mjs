#!/usr/bin/env node
/**
 * Genesis E2E entry point (npm run test:e2e / bin/e2e):
 *   1. (optional, --build) builds the dev packages:   php bin/composer-install && php bin/build dev  (= composer build-dev)
 *   2. recreates the Docker test environments:        docker compose -f docker/testing/compose.yaml down -v; up -d --build --wait
 *      (with E2E_PLATFORMS only the selected environments are removed and recreated)
 *   3. provisions Joomla, WordPress, Grav 1.7 and 2, phpBB:  docker/testing/provision/*.sh
 *   4. runs Playwright: phase "readonly" (everything except @mutating, parallel)
 *                       phase "mutating" (@mutating admin changes, one worker)
 *   5. collects container + CMS logs into tests/e2e/artifacts/logs, prints the summary
 *   6. stops and deletes the environments (docker compose down -v) unless --keep
 *
 * Options: --build  --keep  --only-env (start + provision, then exit)  --skip-env (use running environments)
 *          --update-baselines (create missing visual baselines: --update-snapshots=missing)
 * Anything after "--" is passed to both Playwright phases (e.g. -- --project=grav-chromium-desktop).
 * Environment filters understood by playwright.config.ts: E2E_PLATFORMS, E2E_BROWSERS, E2E_VIEWPORTS, E2E_WORKERS.
 * E2E_PLATFORMS also limits the environments that are started and provisioned (and the packages required).
 * A second, separate set of environments: COMPOSE_PROJECT_NAME plus E2E_<PLATFORM>_PORT (compose.yaml) and
 * E2E_<PLATFORM>_URL (support/platforms.ts), e.g. COMPOSE_PROJECT_NAME=genesis-e2e-dev E2E_GRAV2_PORT=18094
 * E2E_GRAV2_URL=http://127.0.0.1:18094.
 */
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const e2eDir = path.resolve(here, '..');
const repo = path.resolve(e2eDir, '..', '..');
const composeFile = path.join(repo, 'docker', 'testing', 'compose.yaml');
const artifacts = path.join(e2eDir, 'artifacts');
const logs = path.join(artifacts, 'logs');

const argv = process.argv.slice(2);
const dashDash = argv.indexOf('--');
const flags = new Set(dashDash === -1 ? argv : argv.slice(0, dashDash));
const passthrough = dashDash === -1 ? [] : argv.slice(dashDash + 1);

// Docker / Git Bash on Windows must not rewrite container paths such as /provision/joomla.sh.
const env = { ...process.env, MSYS_NO_PATHCONV: '1', MSYS2_ARG_CONV_EXCL: '*' };

// Package suffix and theme of the packages to install (bin/build: _develop on develop, _dev-<branch> elsewhere).
const buildSuffix = process.env.GENESIS_BUILD_SUFFIX ?? 'develop';
const e2eTheme = process.env.GENESIS_E2E_THEME ?? 'argon';
// Published port of each environment (compose.yaml: E2E_<PLATFORM>_PORT). A moved port without its
// E2E_<PLATFORM>_URL would leave the tests (support/platforms.ts) on the default port: the URL follows the port.
const defaultPorts = { joomla: 18081, wordpress: 18082, grav: 18083, grav2: 18084, phpbb: 18085 };
const platformUrl = (name) => {
  const key = name.toUpperCase();
  return env[`E2E_${key}_URL`] ?? `http://127.0.0.1:${env[`E2E_${key}_PORT`] ?? defaultPorts[name]}`;
};
for (const name of Object.keys(defaultPorts)) {
  env[`E2E_${name.toUpperCase()}_URL`] = platformUrl(name);
}
// The provisioning scripts run inside the containers: docker compose exec/run does not pass the host's
// environment on, so the package suffix, the theme and WordPress' site URL are passed explicitly.
const provisionEnv = ['-e', `GENESIS_BUILD_SUFFIX=${buildSuffix}`, '-e', `GENESIS_E2E_THEME=${e2eTheme}`];

function run(command, args, options = {}) {
  const label = `${command} ${args.join(' ')}`;
  console.log(`\n$ ${label}`);
  const result = spawnSync(command, args, { stdio: options.capture ? 'pipe' : 'inherit', cwd: options.cwd ?? repo, env, shell: process.platform === 'win32' && command === 'npx', encoding: 'utf8' });
  if (options.capture) {
    const output = `${result.stdout ?? ''}${result.stderr ?? ''}`;
    if (options.log) fs.writeFileSync(path.join(logs, options.log), output);
    process.stdout.write(output.split('\n').slice(-15).join('\n'));
  }
  if (result.status !== 0 && !options.allowFailure) {
    throw new Error(`Command failed (${result.status}): ${label}`);
  }
  return result.status ?? 1;
}

const compose = (...args) => ['compose', '-f', composeFile, ...args];

// Environments, in start order. Keep in sync with playwright.config.ts and support/platforms.ts.
const allPlatforms = ['joomla', 'wordpress', 'grav', 'grav2', 'phpbb'];
const onlyPlatforms = process.env.E2E_PLATFORMS ? process.env.E2E_PLATFORMS.split(',').map((v) => v.trim()).filter(Boolean) : null;
const selected = allPlatforms.filter((name) => !onlyPlatforms || onlyPlatforms.includes(name));
// Packages installed by each platform (without the build suffix). Grav 1.7 and Grav 2 install the same ones;
// phpBB installs the Genesis extension and the theme as a phpBB style.
const packageNames = {
  joomla: (theme) => ['joomla-pkg_genesis', `joomla-tpl_${theme}`],
  wordpress: (theme) => ['wordpress-pkg_genesis', `wordpress-tpl_${theme}`],
  grav: (theme) => ['grav-pkg_genesis', `grav-tpl_${theme}`],
  grav2: (theme) => ['grav-pkg_genesis', `grav-tpl_${theme}`],
  phpbb: (theme) => ['phpbb-ext_dazzlesoftware_genesis', `phpbb-style_${theme}`],
};

function requirePackages() {
  const needed = [...new Set(selected.flatMap((platform) => packageNames[platform](e2eTheme)))]
    .map((name) => path.join(repo, 'dist', `${name}_${buildSuffix}.zip`));
  const missing = needed.filter((file) => !fs.existsSync(file));
  if (missing.length) {
    throw new Error(`Missing packages (run with --build, or: composer build-dev):\n  ${missing.join('\n  ')}`);
  }
}

// Services and named volumes of each platform, for removing only the selected environments.
const platformResources = {
  joomla: { services: ['joomla', 'joomla-db'], volumes: ['joomla-db', 'joomla-html'] },
  wordpress: { services: ['wpcli', 'wordpress', 'wordpress-db'], volumes: ['wordpress-db', 'wordpress-html'] },
  grav: { services: ['grav'], volumes: ['grav-html'] },
  grav2: { services: ['grav2'], volumes: ['grav2-html'] },
  phpbb: { services: ['phpbb', 'phpbb-db'], volumes: ['phpbb-db', 'phpbb-html'] },
};

// Removes the selected environments with their data. With E2E_PLATFORMS, the environments of the other
// platforms are left running (docker compose down would remove the whole project).
function removeEnvironments() {
  if (!onlyPlatforms) {
    run('docker', compose('down', '-v', '--remove-orphans'), { allowFailure: true });
    return;
  }
  const services = selected.flatMap((platform) => platformResources[platform].services);
  if (!services.length) return;
  run('docker', compose('rm', '--stop', '--force', '-v', ...services), { allowFailure: true });
  const project = process.env.COMPOSE_PROJECT_NAME || 'genesis-e2e';
  const volumes = selected.flatMap((platform) => platformResources[platform].volumes).map((volume) => `${project}_${volume}`);
  run('docker', ['volume', 'rm', '--force', ...volumes], { allowFailure: true });
}

function startEnvironments() {
  removeEnvironments();
  // The service of each platform has the platform's name; its database starts with it (depends_on).
  run('docker', compose('up', '-d', '--build', '--wait', ...selected));
  if (selected.includes('joomla')) {
    run('docker', compose('exec', '-T', ...provisionEnv, 'joomla', 'bash', '/provision/joomla.sh'), { capture: true, log: 'provision-joomla.log' });
  }
  if (selected.includes('wordpress')) {
    run('docker', compose('run', '--rm', '-T', ...provisionEnv, '-e', `WP_E2E_URL=${platformUrl('wordpress')}`, 'wpcli'), { capture: true, log: 'provision-wordpress.log' });
  }
  for (const grav of ['grav', 'grav2'].filter((platform) => selected.includes(platform))) {
    run('docker', compose('exec', '-T', ...provisionEnv, grav, 'bash', '/provision/grav.sh'), { capture: true, log: `provision-${grav}.log` });
  }
  if (selected.includes('phpbb')) {
    run('docker', compose('exec', '-T', ...provisionEnv, 'phpbb', 'bash', '/provision/phpbb.sh'), { capture: true, log: 'provision-phpbb.log' });
  }
}

function collectLogs() {
  run('docker', compose('logs', '--no-color', '--timestamps'), { capture: true, log: 'compose.log', allowFailure: true });
  const copies = [
    ['joomla', '/var/www/html/administrator/logs/.', 'joomla-logs'],
    ['grav', '/var/www/html/logs/.', 'grav-logs'],
    ['grav2', '/var/www/html/logs/.', 'grav2-logs'],
    ['wordpress', '/var/www/html/wp-content/debug.log', 'wordpress-debug.log'],
  ];
  for (const [service, source, target] of copies) {
    const container = spawnSync('docker', compose('ps', '-q', service), { env, encoding: 'utf8' }).stdout.trim();
    if (!container) continue;
    spawnSync('docker', ['cp', `${container}:${source}`, path.join(logs, target)], { env, stdio: 'ignore' });
  }
}

function stopEnvironments() {
  removeEnvironments();
}

let exitCode = 0;
fs.mkdirSync(logs, { recursive: true });
try {
  // Results of an earlier run must never be summarised as this run's.
  for (const f of ['results-readonly.json', 'results-mutating.json']) {
    fs.rmSync(path.join(artifacts, f), { force: true });
  }
  if (flags.has('--build')) {
    // = composer build-dev. bin/build refuses vendor folders with dev dependencies, bin/composer-install
    // installs them --no-dev first. Called through php: Composer on Windows cannot run the extensionless scripts.
    run('php', ['bin/composer-install']);
    run('php', ['bin/build', 'dev']);
  }
  requirePackages();
  if (!flags.has('--skip-env')) {
    startEnvironments();
  }
  if (flags.has('--only-env')) {
    console.log(`\nEnvironments are up: ${selected.map((name) => `${name} ${platformUrl(name)}`).join('  ')}`);
    console.log(`Stop them with: docker compose -f ${path.relative(process.cwd(), composeFile)} down -v`);
    process.exit(0);
  }

  const update = flags.has('--update-baselines') ? ['--update-snapshots=missing'] : [];
  env.E2E_PHASE = 'readonly';
  // --pass-with-no-tests: a spec filter (for example one theme's spec) may select tests of one phase only.
  const readonly = run('npx', ['playwright', 'test', '--pass-with-no-tests', '--grep-invert', '@mutating', ...update, ...passthrough], { cwd: e2eDir, allowFailure: true });
  env.E2E_PHASE = 'mutating';
  const mutating = run('npx', ['playwright', 'test', '--pass-with-no-tests', '--grep', '@mutating', '--workers=1', ...passthrough], { cwd: e2eDir, allowFailure: true });
  delete env.E2E_PHASE;
  exitCode = readonly || mutating ? 1 : 0;
} catch (error) {
  console.error(`\n${error.message}`);
  exitCode = 1;
} finally {
  if (!flags.has('--only-env')) {
    collectLogs();
    const reports = ['results-readonly.json', 'results-mutating.json'].map((f) => path.join(artifacts, f)).filter((f) => fs.existsSync(f));
    if (reports.length) {
      spawnSync(process.execPath, [path.join(here, 'summarize.mjs'), ...reports], { stdio: 'inherit' });
    }
    if (!flags.has('--keep') && !flags.has('--skip-env')) {
      stopEnvironments();
    } else {
      console.log(`\nEnvironments kept. Stop them with: docker compose -f docker/testing/compose.yaml down -v`);
    }
    console.log(`\nArtifacts (reports, traces, logs): ${artifacts}`);
  }
}
process.exit(exitCode);
