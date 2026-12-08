#!/usr/bin/env node

/**
 * Tests the documented upgrade route: a Joomla 3 site with this package
 * upgrades its core to Joomla 4.4, keeps working with this package for the
 * moment, then installs FastComments for Joomla over it.
 *
 *   npm run build
 *   (cd ../fastcomments-joomla && npm run build)
 *   node test/run-upgrade.mjs
 *
 * MAIN_PACKAGE is the package for Joomla 4.4 and later, by default
 * ../fastcomments-joomla/dist/pkg_fastcomments.zip. The Joomla 4.4 core comes
 * from the official joomla:4.4 image and is copied over the Joomla 3 site, then
 * Joomla's update finalisation runs, as the Joomla updater does.
 *
 * Flags:
 *   --down    remove the stack afterwards
 */

import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, rmSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { Browser, compose, fixture } from './integration/helpers.mjs';
import {
    cacheDir, dumpJoomlaLogs, execAsRoot, installFromFolder, installJoomla3, logsTail, root, startStack, step, unpack, versions, waitForSite,
} from './stack.mjs';

const args = new Set(process.argv.slice(2));
const FROM_IMAGE = 'joomla:3.10-php7.4-apache';
const TO_IMAGE = 'joomla:4.4-php8.1-apache';
const mainPackage = resolve(process.env.MAIN_PACKAGE || join(root, '..', 'fastcomments-joomla', 'dist', 'pkg_fastcomments.zip'));

/** The Joomla 4.4 core files, copied once out of the official image. */
function joomla44Files() {
    const dir = join(cacheDir, 'joomla-4.4');
    if (existsSync(join(dir, 'libraries', 'src', 'Version.php'))) {
        return;
    }
    rmSync(dir, { recursive: true, force: true });
    mkdirSync(cacheDir, { recursive: true });
    execFileSync('docker', ['pull', '-q', TO_IMAGE], { stdio: 'inherit' });
    const id = execFileSync('docker', ['create', TO_IMAGE], { encoding: 'utf8' }).trim();
    try {
        execFileSync('docker', ['cp', `${id}:/usr/src/joomla`, dir], { stdio: 'inherit' });
    } finally {
        execFileSync('docker', ['rm', id], { stdio: 'ignore' });
    }
}

async function main() {
    if (!existsSync(join(root, 'dist', 'pkg_fastcomments.zip'))) {
        throw new Error('dist/pkg_fastcomments.zip is missing: run `npm run build` first');
    }
    if (!existsSync(mainPackage)) {
        throw new Error(`${mainPackage} is missing: build FastComments for Joomla, or set MAIN_PACKAGE`);
    }
    joomla44Files();

    startStack(FROM_IMAGE);
    await installJoomla3();

    step('installing the Joomla 3 package and seeding');
    const browser = new Browser();
    await browser.loginAdmin();
    unpack('/opt/extensions/pkg_fastcomments.zip', '/var/www/html/tmp/pkg_fastcomments');
    await installFromFolder(browser, 'FastComments for Joomla 3', '/var/www/html/tmp/pkg_fastcomments');
    const seed = fixture('seed.php');
    console.log(seed);

    // Both update manifests, served by the site itself for find-updates.php.
    execAsRoot('mkdir', '-p', '/var/www/html/tmp/updates');
    compose(['cp', join(root, 'dist', 'pkg_fastcomments-update.xml'), 'joomla:/var/www/html/tmp/updates/fastcomments-joomla-legacy.xml']);
    compose(['cp', join(dirname(mainPackage), 'pkg_fastcomments-update.xml'), 'joomla:/var/www/html/tmp/updates/fastcomments-joomla.xml']);
    execAsRoot('chown', '-R', 'www-data:www-data', '/var/www/html/tmp/updates');
    const joomla3Updates = fixture('find-updates.php');
    console.log(joomla3Updates);

    step('upgrading the core to Joomla 4.4');
    execAsRoot('sh', '-c', 'cp -a /opt/cache/joomla-4.4/. /var/www/html/ && rm -rf /var/www/html/installation && chown -R www-data:www-data /var/www/html');
    console.log(fixture('upgrade-core.php'));
    await waitForSite();
    console.log(versions());

    // Copied in for the test that installs it.
    compose(['cp', mainPackage, 'joomla:/var/www/html/tmp/pkg_main.zip']);
    execAsRoot('chown', 'www-data:www-data', '/var/www/html/tmp/pkg_main.zip');

    step('running the upgrade tests');
    const result = spawnSync(process.execPath, ['--test', '--test-concurrency=1', 'test/upgrade/*.test.mjs'], {
        cwd: root,
        stdio: 'inherit',
        env: { ...process.env, FC_SEED: seed, FC_JOOMLA3_UPDATES: joomla3Updates },
    });

    const logs = logsTail();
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
    dumpJoomlaLogs();
    process.exit(1);
});
