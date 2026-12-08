import { execFileSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const testDir = join(dirname(fileURLToPath(import.meta.url)), '..');

export const SITE = `http://localhost:${process.env.JOOMLA_PORT || 8088}`;
export const MAILPIT = `http://localhost:${process.env.MAILPIT_PORT || 8098}`;
export const MOCK_API = `http://localhost:${process.env.MOCK_API_PORT || 9088}`;
export const API_SECRET = 'test-secret';
export const WEBHOOK_PATH = '/index.php?option=com_ajax&group=content&plugin=fastcomments&format=raw';

export function compose(args, options = {}) {
    return execFileSync('docker', ['compose', '-f', join(testDir, 'docker-compose.yml'), ...args], {
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
        ...options,
    });
}

/** Runs a PHP fixture in the Joomla container as the web server user and returns its last output line. */
export function fixture(name, ...args) {
    const out = compose(['exec', '-T', '-u', 'www-data', 'joomla', 'php', `/opt/fixtures/${name}`, ...args]);
    return out.trim().split('\n').pop();
}

export function seed() {
    return JSON.parse(fixture('seed.php'));
}

export function setPluginParams(changes) {
    return JSON.parse(fixture('plugin-params.php', JSON.stringify(changes)));
}

export function setPluginEnabled(folder, enabled) {
    return JSON.parse(fixture('plugin-enabled.php', folder, enabled ? '1' : '0'));
}

export function setModuleParams(moduleId, changes) {
    return JSON.parse(fixture('module-params.php', String(moduleId), JSON.stringify(changes)));
}

export function articlePath(id, catid) {
    return `/index.php?option=com_content&view=article&id=${id}&catid=${catid}`;
}

export function categoryBlogPath(catid) {
    return `/index.php?option=com_content&view=category&layout=blog&id=${catid}`;
}

export function k2ItemPath(id) {
    return `/index.php?option=com_k2&view=item&id=${id}`;
}

export function k2CategoryPath(catid) {
    return `/index.php?option=com_k2&view=itemlist&task=category&id=${catid}`;
}

const ENTITIES = { '&quot;': '"', '&#039;': "'", '&#39;': "'", '&lt;': '<', '&gt;': '>', '&amp;': '&' };

export function decodeHtml(value) {
    return value.replace(/&(quot|#039|#39|lt|gt|amp);/g, (m) => ENTITIES[m]);
}

/** Every widget container on the page, with its decoded config. */
export function widgets(html) {
    return [...html.matchAll(/data-fastcomments-widget="([^"]*)"/g)].map((m) => JSON.parse(decodeHtml(m[1])));
}

export function countBadges(html) {
    return [...html.matchAll(/<span class="fast-comments-count" data-fast-comments-url-id="([^"]*)"/g)].map((m) => decodeHtml(m[1]));
}

export function scriptSrcs(html) {
    return [...html.matchAll(/<script[^>]*\ssrc="([^"]+)"/g)].map((m) => decodeHtml(m[1]));
}

/** Inline scripts that the browser would execute (not JSON data blocks). */
export function inlineScripts(html) {
    return [...html.matchAll(/<script(\s[^>]*)?>([\s\S]*?)<\/script>/g)]
        .filter((m) => !/\ssrc=/.test(m[1] || '') && !/type="application\/(ld\+)?json"/.test(m[1] || ''))
        .map((m) => m[2]);
}

/** A cookie-keeping HTTP client that does not follow redirects. */
export class Browser {
    constructor() {
        this.cookies = new Map();
    }

    async request(path, { method = 'GET', form = null, headers = {}, body = null } = {}) {
        const url = path.startsWith('http') ? path : SITE + path;
        const sendHeaders = { ...headers };
        if (this.cookies.size) {
            sendHeaders.cookie = [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; ');
        }
        if (form) {
            body = new URLSearchParams(form).toString();
            sendHeaders['content-type'] = 'application/x-www-form-urlencoded';
        }
        const res = await fetch(url, { method, headers: sendHeaders, body, redirect: 'manual' });
        for (const cookie of res.headers.getSetCookie()) {
            const [pair] = cookie.split(';');
            const eq = pair.indexOf('=');
            const value = pair.slice(eq + 1);
            if (value === 'deleted' || /expires=Thu, 01 Jan 1970/i.test(cookie)) {
                this.cookies.delete(pair.slice(0, eq));
            } else {
                this.cookies.set(pair.slice(0, eq), value);
            }
        }
        return { status: res.status, location: res.headers.get('location'), headers: res.headers, text: await res.text() };
    }

    async get(path) {
        return this.request(path);
    }

    /** GETs a page and follows redirects, returning the final response. */
    async follow(path, limit = 5) {
        let res = await this.get(path);
        for (let i = 0; i < limit && res.location; i++) {
            res = await this.get(res.location);
        }
        return res;
    }

    async loginSite(username = 'admin', password = 'AdminPass123456') {
        const page = await this.follow('/index.php?option=com_users&view=login');
        const res = await this.request('/index.php?option=com_users&task=user.login', {
            method: 'POST',
            form: { username, password, return: '', [csrfToken(page.text)]: '1' },
        });
        if (res.status !== 303 && res.status !== 302) {
            throw new Error('site login failed: ' + res.status);
        }
    }

    async loginAdmin(username = 'admin', password = 'AdminPass123456') {
        const page = await this.get('/administrator/index.php');
        const res = await this.request('/administrator/index.php', {
            method: 'POST',
            form: { username, passwd: password, option: 'com_login', task: 'login', return: '', [csrfToken(page.text)]: '1' },
        });
        const home = await this.follow(res.location || '/administrator/index.php');
        if (!/task=logout|com_login&task=logout|cpanel/.test(home.text)) {
            throw new Error('admin login failed');
        }
    }

    /** Installs an unpacked extension through Extensions > Manage > Install, and returns the result page. */
    async installFromFolder(directory) {
        const page = await this.get('/administrator/index.php?option=com_installer&view=install');
        const res = await this.request('/administrator/index.php?option=com_installer&view=install', {
            method: 'POST',
            form: { installtype: 'folder', install_directory: directory, task: 'install.install', [csrfToken(page.text)]: '1' },
        });
        return this.follow(res.location || '/administrator/index.php?option=com_installer&view=install');
    }
}

/** The messages Joomla 3 shows at the top of an administrator page. */
export function systemMessages(html) {
    return [...html.matchAll(/<div class="alert-message">([\s\S]*?)<\/div>/g)].map((m) => m[1].replace(/<[^>]+>/g, '').trim());
}

/** The form token: a hidden input named with 32 hex characters and the value 1. */
export function csrfToken(html) {
    const m = html.match(/<input type="hidden" name="([0-9a-f]{32})" value="1"/);
    if (!m) {
        throw new Error('no form token on the page');
    }
    return m[1];
}

export function signWebhook(body, timestamp = Math.floor(Date.now() / 1000).toString(), secret = API_SECRET) {
    return {
        'X-FastComments-Timestamp': timestamp,
        'X-FastComments-Signature': 'sha256=' + createHmac('sha256', secret).update(`${timestamp}.${body}`).digest('hex'),
        'Content-Type': 'application/json',
    };
}

export async function mail() {
    const res = await fetch(`${MAILPIT}/api/v1/messages`);
    return (await res.json()).messages || [];
}

export async function clearMail() {
    await fetch(`${MAILPIT}/api/v1/messages`, { method: 'DELETE' });
}

export async function mockApiRequests() {
    return (await fetch(`${MOCK_API}/__requests`)).json();
}

export async function clearMockApi() {
    await fetch(`${MOCK_API}/__requests`, { method: 'DELETE' });
}

/** The stack runs with error_reporting=maximum, so PHP warnings show up in the page. */
export function phpErrors(html) {
    return [...html.matchAll(/(?:<b>)?(Warning|Notice|Deprecated|Fatal error)(?:<\/b>)?: .{0,200}? in .{0,200}? on line/g)].map((m) => m[0]);
}

export const sleep =(ms) => new Promise((r) => setTimeout(r, ms));
