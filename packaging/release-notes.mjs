#!/usr/bin/env node

/**
 * Prints one version's section of CHANGELOG.md, for the GitHub release notes.
 *
 *   node packaging/release-notes.mjs 1.0.0
 */

import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const version = process.argv[2];
const changelog = readFileSync(join(dirname(fileURLToPath(import.meta.url)), '..', 'CHANGELOG.md'), 'utf8');

const sections = changelog.split(/^## /m).slice(1);
const section = sections.find((s) => s.startsWith(`${version} `) || s.startsWith(`${version}\n`) || s.startsWith(`[${version}]`));
if (!section) {
    console.error(`CHANGELOG.md has no "## ${version}" section`);
    process.exit(1);
}

console.log(`For Joomla 3.9 and 3.10. Install \`pkg_fastcomments-joomla3-${version}.zip\` from the assets below under **Extensions > Manage > Install**. The Source code archives are the repository, not an installable package. For Joomla 4.4, 5 and 6, use [FastComments for Joomla](https://github.com/FastComments/fastcomments-joomla/releases/latest).\n`);
console.log(section.slice(section.indexOf('\n') + 1).trim());
