import { before, describe, test } from 'node:test';
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import {
    API_SECRET, Browser, WEBHOOK_PATH, articlePath, clearMail, clearMockApi, compose, csrfToken, fixture, mail, mockApiRequests, phpErrors, signWebhook,
    sleep, widgets,
} from '../integration/helpers.mjs';

// Seeded on Joomla 3 by test/run-upgrade.mjs, before the core upgrade.
const s = JSON.parse(process.env.FC_SEED);

function articleWidgets(html) {
    return widgets(html).filter((w) => w.steps.some((step) => step.fn === 'FastCommentsUI'));
}

function extensions() {
    return JSON.parse(fixture('extensions.php'));
}

function exists(path) {
    try {
        compose(['exec', '-T', 'joomla', 'test', '-e', path]);
        return true;
    } catch (e) {
        return false;
    }
}

async function signedInUser(browser, path) {
    const res = await browser.get(path);
    assert.equal(res.status, 200, `status ${res.status}`);
    assert.deepEqual(phpErrors(res.text), []);
    const { sso } = articleWidgets(res.text)[0].config;
    assert.equal(sso.verificationHash, createHmac('sha256', API_SECRET).update(sso.timestamp + sso.userDataJSONBase64).digest('hex'));
    return JSON.parse(Buffer.from(sso.userDataJSONBase64, 'base64').toString('utf8'));
}

const UPDATE_SERVERS = [
    'https://github.com/FastComments/fastcomments-joomla-legacy/releases/latest/download/pkg_fastcomments-update.xml',
    'https://github.com/FastComments/fastcomments-joomla/releases/latest/download/pkg_fastcomments-update.xml',
];

describe('updates offered', () => {
    test('Joomla 3 is offered nothing from the package for Joomla 4.4 and later', () => {
        const found = JSON.parse(process.env.FC_JOOMLA3_UPDATES);
        assert.deepEqual(found.servers, UPDATE_SERVERS);
        assert.deepEqual(found.updates, []);
    });

    test('after the core upgrade, Joomla 4.4 is offered FastComments for Joomla', () => {
        const found = JSON.parse(fixture('find-updates.php'));
        assert.equal(found.updates.length, 1, JSON.stringify(found));
        assert.notEqual(found.updates[0].version, '1.0.0');
        assert.match(found.updates[0].detailsurl, /\/fastcomments-joomla\.xml$/);
    });
});

describe('Joomla 4.4 with the Joomla 3 package still installed', () => {
    test('the core is on Joomla 4.4 and the Joomla 3 package is still there', () => {
        const pkg = extensions().find((e) => e.element === 'pkg_fastcomments');
        assert.equal(pkg.version, '1.0.0');
        assert.ok(exists('/var/www/html/plugins/content/fastcomments/fastcomments.php'), 'the Joomla 3 plugin file');
        assert.ok(exists('/var/www/html/libraries/src/Console/UpdateCoreCommand.php'), 'Joomla 4 core files');
    });

    test('a guest sees an article with its comments', async () => {
        const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
        assert.equal(res.status, 200, `status ${res.status}`);
        assert.deepEqual(phpErrors(res.text), []);
        assert.equal(articleWidgets(res.text)[0].config.urlId, `joomla-article-${s.articles.plain}`);
    });

    test('a logged-in user sees an article and is signed in to the comments', async () => {
        const browser = new Browser();
        await browser.loginSite();
        const user = await signedInUser(browser, articlePath(s.articles.plain, s.categories.blog));
        assert.equal(user.email, 'admin@example.com');
    });
});

describe('after installing FastComments for Joomla over it', () => {
    before(async () => {
        console.log(compose(['exec', '-T', '-u', 'www-data', 'joomla', 'php', '/var/www/html/cli/joomla.php', 'extension:install', '--path=/var/www/html/tmp/pkg_main.zip', '--no-interaction']));
        // The install rewrites Joomla's namespace map, which the web server's
        // opcache rereads only after opcache.revalidate_freq (2 seconds here).
        // Joomla 4.4 does not invalidate it, for any extension.
        await sleep(3000);
    });

    test('the package is replaced, not installed beside the old one', () => {
        const all = extensions();
        assert.equal(all.filter((e) => e.element === 'pkg_fastcomments').length, 1);
        assert.notEqual(all.find((e) => e.element === 'pkg_fastcomments').version, '1.0.0');
        assert.equal(all.filter((e) => e.type === 'plugin' && e.folder === 'content' && e.element === 'fastcomments').length, 1);
    });

    test('the Joomla 3 plugin and library files are replaced by the new ones', () => {
        assert.ok(!exists('/var/www/html/plugins/content/fastcomments/fastcomments.php'), 'old plugin file removed');
        assert.ok(exists('/var/www/html/plugins/content/fastcomments/services/provider.php'), 'new plugin installed');
        assert.ok(exists('/var/www/html/libraries/fastcomments/src/Settings.php'), 'library installed');
        assert.ok(!exists('/var/www/html/libraries/fastcomments/loader.php'), 'old library loader removed');
        // Joomla keeps a module's old entry file on update, but loads the module
        // through its services/provider.php when it has one.
        assert.ok(exists('/var/www/html/modules/mod_fastcomments/services/provider.php'), 'new module installed');
    });

    test('the plugin keeps its settings', () => {
        const params = JSON.parse(fixture('plugin-params.php', '{}'));
        for (const key of ['tenant_id', 'api_secret', 'region', 'site_url', 'sso_mode', 'category_mode', 'email_notifications']) {
            assert.deepEqual(params[key], s.plugin[key], key);
        }
    });

    test('articles keep their threads', async () => {
        const plain = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
        assert.equal(plain.status, 200);
        assert.deepEqual(phpErrors(plain.text), []);
        assert.equal(articleWidgets(plain.text)[0].config.urlId, `joomla-article-${s.articles.plain}`);

        const custom = await new Browser().get(articlePath(s.articles.custom, s.categories.blog));
        assert.equal(articleWidgets(custom.text)[0].config.urlId, 'legacy-thread-3');

        // The category rules carried over: FC Other is excluded.
        const excluded = await new Browser().get(articlePath(s.articles.excluded, s.categories.other));
        assert.equal(articleWidgets(excluded.text).length, 0);
    });

    test('a logged-in user is signed in to the comments', async () => {
        const browser = new Browser();
        await browser.loginSite();
        const user = await signedInUser(browser, articlePath(s.articles.plain, s.categories.blog));
        assert.equal(user.email, 'admin@example.com');
        assert.equal(user.isAdmin, true);
    });

    test('the modules keep their settings', async () => {
        const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
        const recent = widgets(res.text).find((w) => w.steps[0].fn === 'FastCommentsRecentCommentsV2');
        assert.equal(recent.config.count, 7);
        assert.ok(widgets(res.text).some((w) => w.config.urlId === 'site-chat'), 'site chat');
    });

    test('new comments still email the article author', async () => {
        await clearMail();
        const payload = {
            id: `c-upgrade-${Date.now()}`,
            urlId: `joomla-article-${s.articles.plain}`,
            commenterName: 'Jane Reader',
            commenterEmail: 'jane@example.com',
            comment: 'Still here after the upgrade.',
            date: new Date().toISOString(),
            approved: true,
        };
        const body = JSON.stringify(payload);
        const res = await new Browser().request(WEBHOOK_PATH, { method: 'PUT', body, headers: signWebhook(body) });
        assert.equal(res.status, 200, res.text);
        await sleep(300);
        const messages = await mail();
        assert.equal(messages.length, 1);
        assert.equal(messages[0].Subject, 'New comment on FC Test Article 1');
    });

    test('saving an article still syncs its page', async () => {
        await clearMockApi();
        const admin = new Browser();
        await admin.loginAdmin();
        const edit = await admin.follow(`/administrator/index.php?option=com_content&task=article.edit&id=${s.articles.plain}`);
        const form = {
            'jform[title]': 'FC Test Article 1 After Upgrade',
            'jform[alias]': 'fc-test-article-1',
            'jform[catid]': String(s.categories.blog),
            'jform[state]': '1',
            'jform[access]': '1',
            'jform[language]': '*',
            'jform[articletext]': '<p>Edited after the upgrade.</p>',
            task: 'article.save',
            [csrfToken(edit.text)]: '1',
        };
        const res = await admin.request(`/administrator/index.php?option=com_content&layout=edit&id=${s.articles.plain}`, { method: 'POST', form });
        assert.ok([302, 303].includes(res.status), `save status ${res.status}`);

        const patch = (await mockApiRequests()).find((r) => r.method === 'PATCH');
        assert.ok(patch, 'PATCH request');
        assert.equal(patch.path, `/api/v1/pages/page-joomla-article-${s.articles.plain}`);
        assert.equal(patch.body.title, 'FC Test Article 1 After Upgrade');
    });
});
