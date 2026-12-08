#!/usr/bin/env node

/**
 * Builds the FastComments package for Joomla 3.
 *
 * Writes to dist/:
 *   - pkg_fastcomments-joomla3-<version>.zip  the installable package (library, plugins, modules)
 *   - pkg_fastcomments.zip                    the same, under a fixed name for the Docker test stack
 *   - pkg_fastcomments-update.xml             the Joomla update server manifest for this release
 *
 * The package element is pkg_fastcomments, as in the package for Joomla 4 and
 * later, so a site that upgrades Joomla can install that package over this one.
 *
 * The version comes from package.json, the only place it is written down: every
 * manifest carries @VERSION@ and @DATE@ placeholders that are filled in here.
 *
 * Uses the system `zip` binary, so there are no npm dependencies.
 */

import { createHash } from 'node:crypto';
import { cpSync, existsSync, mkdirSync, readdirSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { dirname, extname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..');
const extDir = join(root, 'extensions');
const distDir = join(root, 'dist');
const stagingDir = join(distDir, '.staging');

const REPO = 'FastComments/fastcomments-joomla-legacy';
const STAMPED_EXTENSIONS = new Set(['.xml', '.json']);

// Installed in this order, so the library exists before anything that uses it.
const EXTENSIONS = [
    { dir: 'lib_fastcomments', manifest: '<file type="library" id="fastcomments">lib_fastcomments.zip</file>' },
    { dir: 'plg_content_fastcomments', manifest: '<file type="plugin" id="fastcomments" group="content">plg_content_fastcomments.zip</file>' },
    { dir: 'plg_k2_fastcomments', manifest: '<file type="plugin" id="fastcomments" group="k2">plg_k2_fastcomments.zip</file>' },
    { dir: 'mod_fastcomments', manifest: '<file type="module" id="mod_fastcomments" client="site">mod_fastcomments.zip</file>' },
    { dir: 'mod_fastcomments_recent_comments', manifest: '<file type="module" id="mod_fastcomments_recent_comments" client="site">mod_fastcomments_recent_comments.zip</file>' },
    { dir: 'mod_fastcomments_recent_discussions', manifest: '<file type="module" id="mod_fastcomments_recent_discussions" client="site">mod_fastcomments_recent_discussions.zip</file>' },
    { dir: 'mod_fastcomments_top_pages', manifest: '<file type="module" id="mod_fastcomments_top_pages" client="site">mod_fastcomments_top_pages.zip</file>' },
];

function fail(msg) {
    console.error('build: ' + msg);
    process.exit(1);
}

function readVersion() {
    const { version } = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8'));
    if (!/^\d+\.\d+\.\d+$/.test(version || '')) {
        fail(`package.json version "${version}" is not MAJOR.MINOR.PATCH`);
    }
    return version;
}

/** Fill in @VERSION@ and @DATE@ in every manifest and asset file under dir. */
function stamp(dir, version, date) {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) {
            stamp(path, version, date);
        } else if (STAMPED_EXTENSIONS.has(extname(name))) {
            const text = readFileSync(path, 'utf8');
            const stamped = text.replaceAll('@VERSION@', version).replaceAll('@DATE@', date);
            if (stamped !== text) {
                writeFileSync(path, stamped);
            }
        }
    }
}

/** Zip the contents of srcDir, so its manifest sits at the zip root. */
function zipContents(srcDir, destZip) {
    execFileSync('zip', ['-r', '-X', '-q', destZip, '.', '-x', '*.DS_Store'], { cwd: srcDir, stdio: 'inherit' });
}

function updateManifest(version, zipName, sha512) {
    return `<?xml version="1.0" encoding="utf-8"?>
<updates>
    <update>
        <name>FastComments</name>
        <description>FastComments for Joomla 3</description>
        <element>pkg_fastcomments</element>
        <type>package</type>
        <version>${version}</version>
        <client>site</client>
        <infourl title="FastComments ${version}">https://github.com/${REPO}/releases/tag/v${version}</infourl>
        <downloads>
            <downloadurl type="full" format="zip">https://github.com/${REPO}/releases/download/v${version}/${zipName}</downloadurl>
        </downloads>
        <sha512>${sha512}</sha512>
        <maintainer>FastComments</maintainer>
        <maintainerurl>https://fastcomments.com</maintainerurl>
        <targetplatform name="joomla" version="3\\.(9|10)" />
        <php_minimum>5.6</php_minimum>
    </update>
</updates>
`;
}

function main() {
    try {
        execFileSync('zip', ['-v'], { stdio: 'ignore' });
    } catch (e) {
        fail('the `zip` command is required but was not found on PATH.');
    }

    const version = readVersion();
    const date = new Date().toISOString().slice(0, 10);
    console.log(`build: FastComments package for Joomla 3, v${version}`);

    // Clear dist/'s contents rather than dist/ itself, so a live bind mount
    // (the Docker test stack) stays valid across rebuilds.
    mkdirSync(distDir, { recursive: true });
    for (const entry of readdirSync(distDir)) {
        rmSync(join(distDir, entry), { recursive: true, force: true });
    }
    const packagesDir = join(stagingDir, 'packages');
    mkdirSync(packagesDir, { recursive: true });

    const found = readdirSync(extDir).filter((name) => statSync(join(extDir, name)).isDirectory()).sort();
    const listed = EXTENSIONS.map((e) => e.dir).sort();
    if (JSON.stringify(found) !== JSON.stringify(listed)) {
        fail(`extensions/ holds [${found}] but build.mjs lists [${listed}]`);
    }

    for (const { dir } of EXTENSIONS) {
        const staged = join(stagingDir, 'src', dir);
        cpSync(join(extDir, dir), staged, { recursive: true });
        stamp(staged, version, date);
        zipContents(staged, join(packagesDir, `${dir}.zip`));
        console.log(`  + ${dir}`);
    }

    const pkgDir = join(stagingDir, 'pkg');
    cpSync(join(here, 'package'), pkgDir, { recursive: true });
    const pkgManifest = join(pkgDir, 'pkg_fastcomments.xml');
    writeFileSync(
        pkgManifest,
        readFileSync(pkgManifest, 'utf8').replace('@FILES@', EXTENSIONS.map((e) => e.manifest).join('\n        '))
    );
    stamp(pkgDir, version, date);
    cpSync(packagesDir, join(pkgDir, 'packages'), { recursive: true });
    // The Joomla Extensions Directory wants the GPL text inside the package.
    cpSync(join(root, 'LICENSE'), join(pkgDir, 'LICENSE.txt'));

    const zipName = `pkg_fastcomments-joomla3-${version}.zip`;
    const pkgZip = join(distDir, zipName);
    zipContents(pkgDir, pkgZip);
    cpSync(pkgZip, join(distDir, 'pkg_fastcomments.zip'));

    const sha512 = createHash('sha512').update(readFileSync(pkgZip)).digest('hex');
    writeFileSync(join(distDir, 'pkg_fastcomments-update.xml'), updateManifest(version, zipName, sha512));

    rmSync(stagingDir, { recursive: true, force: true });
    if (!existsSync(pkgZip)) {
        fail('package zip was not written');
    }
    console.log(`  = ${zipName}`);
    console.log(`build: done -> ${distDir}`);
}

main();
