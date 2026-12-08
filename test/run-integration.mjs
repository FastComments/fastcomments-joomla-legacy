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

import { spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { join } from 'node:path';
import { Browser, compose, fixture } from './integration/helpers.mjs';
import {
    downloadK2, dumpJoomlaLogs, exec, installFromFolder, installJoomla3, logsTail, root, startStack, step, unpack, versions,
} from './stack.mjs';

const args = new Set(process.argv.slice(2));

async function main() {
    if (!existsSync(join(root, 'dist', 'pkg_fastcomments.zip'))) {
        throw new Error('dist/pkg_fastcomments.zip is missing: run `npm run build` first');
    }
    await downloadK2();

    if (args.has('--reuse')) {
        console.log(versions());
    } else {
        startStack(process.env.JOOMLA_IMAGE || 'joomla:3.10-php7.4-apache');
        await installJoomla3();
    }

    step('installing K2 and the package');
    const browser = new Browser();
    await browser.loginAdmin();
    const installed = JSON.parse(fixture('extensions.php'));
    if (!installed.some((e) => e.element === 'com_k2')) {
        unpack('/opt/cache/k2.zip', '/var/www/html/tmp/k2');
        await installFromFolder(browser, 'K2', '/var/www/html/tmp/k2/k2-master');
    }
    unpack('/opt/extensions/pkg_fastcomments.zip', '/var/www/html/tmp/pkg_fastcomments');
    await installFromFolder(browser, 'FastComments', '/var/www/html/tmp/pkg_fastcomments');
    exec('sh', '-c', 'rm -rf /var/www/html/tmp/stafflabel && cp -r /opt/fixtures/plg_fastcomments_stafflabel /var/www/html/tmp/stafflabel');
    await installFromFolder(browser, 'Staff Label test plugin', '/var/www/html/tmp/stafflabel');
    fixture('plugin-enabled.php', 'fastcomments:stafflabel', '1');
    console.log(fixture('extensions.php'));

    step('seeding');
    console.log(fixture('seed.php'));

    step('running the integration tests');
    const result = spawnSync(process.execPath, ['--test', '--test-concurrency=1', 'test/integration/*.test.mjs'], {
        cwd: root,
        stdio: 'inherit',
        env: process.env,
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
