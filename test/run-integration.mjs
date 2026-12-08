#!/usr/bin/env node

/**
 * Boots a fresh Joomla 3 test stack, installs Joomla, K2 and
 * dist/pkg_fastcomments.zip, seeds it and runs test/integration/. Build first
 * with `npm run build`.
 *
 *   JOOMLA_IMAGE=joomla:3.9-php5.6-apache node test/run-integration.mjs
 *
 * Flags:
 *   --reuse   keep a running stack and only reinstall + reseed
 *   --down    remove the stack afterwards
 */

import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Browser, SITE, compose, fixture, sleep, systemMessages } from './integration/helpers.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const cacheDir = join(root, 'test', '.cache');
const args = new Set(process.argv.slice(2));

// K2's only download is its rolling release.
const K2_URL = 'https://getk2.org/downloads/?f=K2_Rolling_Release.zip';

function step(msg) {
    console.log(`\n== ${msg}`);
}

function exec(...command) {
    return compose(['exec', '-T', '-u', 'www-data', 'joomla', ...command]);
}

function execAsRoot(...command) {
    return compose(['exec', '-T', 'joomla', ...command]);
}

async function downloadK2() {
    const zip = join(cacheDir, 'k2.zip');
    if (existsSync(zip)) {
        return;
    }
    mkdirSync(cacheDir, { recursive: true });
    const res = await fetch(K2_URL);
    if (!res.ok) {
        throw new Error(`could not download K2: ${res.status}`);
    }
    writeFileSync(zip, Buffer.from(await res.arrayBuffer()));
}

async function waitFor(check, what, timeoutMs = 300_000) {
    const deadline = Date.now() + timeoutMs;
    while (Date.now() < deadline) {
        try {
            if (await check()) {
                return;
            }
        } catch (e) {
            // Not ready yet.
        }
        await sleep(3000);
    }
    throw new Error(`timed out waiting for ${what}`);
}

/** Unpacks a zip inside the container, so the installer can install from the folder. */
function unpack(zip, directory) {
    exec('php', '-r', `
        $zip = new ZipArchive();
        if ($zip->open(${JSON.stringify(zip)}) !== true) { fwrite(STDERR, "cannot open zip\\n"); exit(1); }
        exec('rm -rf ' . escapeshellarg(${JSON.stringify(directory)}));
        $zip->extractTo(${JSON.stringify(directory)});
        $zip->close();
    `);
}

async function install(browser, name, directory) {
    const page = await browser.installFromFolder(directory);
    const messages = systemMessages(page.text);
    console.log(`${name}: ${messages.join(' | ') || '(no message)'}`);
    if (!messages.some((m) => /success/i.test(m))) {
        throw new Error(`${name} did not install`);
    }
}

async function main() {
    if (!existsSync(join(root, 'dist', 'pkg_fastcomments.zip'))) {
        throw new Error('dist/pkg_fastcomments.zip is missing: run `npm run build` first');
    }
    await downloadK2();

    if (!args.has('--reuse')) {
        step(`starting a fresh stack (${process.env.JOOMLA_IMAGE || 'joomla:3.10-php7.4-apache'})`);
        compose(['down', '-v', '--remove-orphans'], { stdio: 'inherit' });
        compose(['up', '-d', '--quiet-pull'], { stdio: 'inherit' });
    }

    step('installing Joomla');
    await waitFor(() => execAsRoot('test', '-f', '/var/www/html/libraries/src/Version.php') === '', 'the Joomla files');
    console.log(execAsRoot('php', '/opt/fixtures/install-joomla.php').trim());
    await waitFor(async () => {
        const res = await fetch(SITE + '/', { redirect: 'manual' });
        return res.status === 200 && (await res.text()).includes('FastComments Test');
    }, 'the site');
    console.log('Joomla ' + exec('php', '-r', 'define("_JEXEC", 1); define("JPATH_PLATFORM", 1); require "/var/www/html/libraries/src/Version.php"; echo (new Joomla\\CMS\\Version())->getShortVersion();').trim()
        + ' on PHP ' + exec('php', '-r', 'echo PHP_VERSION;').trim());

    step('installing K2 and the package');
    const browser = new Browser();
    await browser.loginAdmin();
    const installed = JSON.parse(fixture('extensions.php'));
    if (!installed.some((e) => e.element === 'com_k2')) {
        unpack('/opt/cache/k2.zip', '/var/www/html/tmp/k2');
        await install(browser, 'K2', '/var/www/html/tmp/k2/k2-master');
    }
    unpack('/opt/extensions/pkg_fastcomments.zip', '/var/www/html/tmp/pkg_fastcomments');
    await install(browser, 'FastComments', '/var/www/html/tmp/pkg_fastcomments');
    console.log(fixture('extensions.php'));

    step('seeding');
    console.log(fixture('seed.php'));

    step('running the integration tests');
    const result = spawnSync(process.execPath, ['--test', '--test-concurrency=1', 'test/integration/*.test.mjs'], {
        cwd: root,
        stdio: 'inherit',
        env: process.env,
    });

    const logs = exec('sh', '-c', 'cat /var/www/html/administrator/logs/*.php 2>/dev/null | tail -n 40 || true');
    if (logs.trim()) {
        step('Joomla logs (tail)');
        console.log(logs);
    }

    if (args.has('--down')) {
        compose(['down', '-v'], { stdio: 'inherit' });
    }
    process.exit(result.status ?? 1);
}

main().catch((e) => {
    console.error(e.stack || e.message);
    try {
        console.error(execFileSync('docker', ['compose', '-f', join(root, 'test', 'docker-compose.yml'), 'logs', '--tail', '60', 'joomla'], { encoding: 'utf8' }));
    } catch (ignored) {
        // No stack to read.
    }
    process.exit(1);
});
