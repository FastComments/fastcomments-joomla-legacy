/**
 * Steps shared by the test runners: starting the Docker stack, installing
 * Joomla 3, and installing extensions through the administrator.
 */

import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { SITE, compose, sleep, systemMessages } from './integration/helpers.mjs';

export const root = join(dirname(fileURLToPath(import.meta.url)), '..');
export const cacheDir = join(root, 'test', '.cache');

// K2's only download is its rolling release.
const K2_URL = 'https://getk2.org/downloads/?f=K2_Rolling_Release.zip';

export function step(msg) {
    console.log(`\n== ${msg}`);
}

export function exec(...command) {
    return compose(['exec', '-T', '-u', 'www-data', 'joomla', ...command]);
}

export function execAsRoot(...command) {
    return compose(['exec', '-T', 'joomla', ...command]);
}

export async function downloadK2() {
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

export async function waitFor(check, what, timeoutMs = 300_000) {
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

export function startStack(image) {
    step(`starting a fresh stack (${image})`);
    compose(['down', '-v', '--remove-orphans'], { stdio: 'inherit', env: { ...process.env, JOOMLA_IMAGE: image } });
    compose(['up', '-d', '--quiet-pull'], { stdio: 'inherit', env: { ...process.env, JOOMLA_IMAGE: image } });
}

/** The Joomla and PHP versions the site runs, for the log. */
export function versions() {
    const joomla = exec('php', '-r', 'define("_JEXEC", 1); define("JPATH_PLATFORM", 1); require "/var/www/html/libraries/src/Version.php"; echo (new Joomla\\CMS\\Version())->getShortVersion();').trim();
    return `Joomla ${joomla} on PHP ${exec('php', '-r', 'echo PHP_VERSION;').trim()}`;
}

export async function waitForSite() {
    await waitFor(async () => {
        const res = await fetch(SITE + '/', { redirect: 'manual' });
        return res.status === 200 && (await res.text()).includes('FastComments Test');
    }, 'the site');
}

export async function installJoomla3() {
    step('installing Joomla');
    await waitFor(() => execAsRoot('test', '-f', '/var/www/html/libraries/src/Version.php') === '', 'the Joomla files');
    console.log(execAsRoot('php', '/opt/fixtures/install-joomla.php').trim());
    console.log(exec('php', '/opt/fixtures/refresh-manifests.php').trim());
    await waitForSite();
    console.log(versions());
}

/** Unpacks a zip inside the container, so the installer can install from the folder. */
export function unpack(zip, directory) {
    exec('php', '-r', `
        $zip = new ZipArchive();
        if ($zip->open(${JSON.stringify(zip)}) !== true) { fwrite(STDERR, "cannot open zip\\n"); exit(1); }
        exec('rm -rf ' . escapeshellarg(${JSON.stringify(directory)}));
        $zip->extractTo(${JSON.stringify(directory)});
        $zip->close();
    `);
}

/** Installs an unpacked extension through Extensions > Manage > Install. */
export async function installFromFolder(browser, name, directory) {
    const page = await browser.installFromFolder(directory);
    const messages = systemMessages(page.text);
    console.log(`${name}: ${messages.join(' | ') || '(no message)'}`);
    if (!messages.some((m) => /success/i.test(m))) {
        throw new Error(`${name} did not install`);
    }
}

export function logsTail() {
    return exec('sh', '-c', 'cat /var/www/html/administrator/logs/*.php 2>/dev/null | tail -n 40 || true');
}

export function dumpJoomlaLogs() {
    try {
        console.error(execFileSync('docker', ['compose', '-f', join(root, 'test', 'docker-compose.yml'), 'logs', '--tail', '60', 'joomla'], { encoding: 'utf8' }));
    } catch (ignored) {
        // No stack to read.
    }
}
