import { after, before, beforeEach, describe, test } from 'node:test';
import assert from 'node:assert/strict';
import { Browser, SITE, clearMockApi, csrfToken, decodeHtml, mockApiRequests, seed, setPluginParams, systemMessages } from './helpers.mjs';

let s;
let admin;

before(async () => {
    s = seed();
    admin = new Browser();
    await admin.loginAdmin();
});

after(() => {
    setPluginParams(s.plugin);
    seed();
});

beforeEach(async () => {
    await clearMockApi();
});

/** Opens an article in the backend editor and returns the form's HTML. */
async function openArticle(id) {
    const res = await admin.follow(`/administrator/index.php?option=com_content&task=article.edit&id=${id}`);
    assert.equal(res.status, 200);
    return res.text;
}

function fieldValue(html, name) {
    const escaped = name.replace(/[[\]]/g, '\\$&');
    const input = html.match(new RegExp(`<input[^>]*name="${escaped}"[^>]*>`));
    if (input) {
        const value = input[0].match(/value="([^"]*)"/);
        return value ? decodeHtml(value[1]) : '';
    }
    const select = html.match(new RegExp(`<select[^>]*name="${escaped}"[^>]*>([\\s\\S]*?)</select>`));
    if (select) {
        const selected = select[1].match(/<option value="([^"]*)"[^>]*selected/);
        return selected ? decodeHtml(selected[1]) : '';
    }
    return null;
}

async function saveArticle(id, html, changes) {
    const form = {
        'jform[title]': fieldValue(html, 'jform[title]'),
        'jform[alias]': fieldValue(html, 'jform[alias]'),
        'jform[catid]': fieldValue(html, 'jform[catid]'),
        'jform[state]': fieldValue(html, 'jform[state]') || '1',
        'jform[access]': fieldValue(html, 'jform[access]') || '1',
        'jform[language]': fieldValue(html, 'jform[language]') || '*',
        'jform[articletext]': '<p>Edited body.</p>',
        'jform[attribs][fastcomments_enabled]': fieldValue(html, 'jform[attribs][fastcomments_enabled]') ?? '',
        'jform[attribs][fastcomments_identifier]': fieldValue(html, 'jform[attribs][fastcomments_identifier]') ?? '',
        task: 'article.save',
        [csrfToken(html)]: '1',
        ...changes,
    };
    const res = await admin.request(`/administrator/index.php?option=com_content&layout=edit&id=${id}`, { method: 'POST', form });
    assert.ok([302, 303].includes(res.status), `save status ${res.status}`);
    const list = await admin.follow(res.location);
    const messages = systemMessages(list.text);
    assert.ok(messages.includes('Article saved.'), messages.join(' | ') || 'no messages');
}

async function saveK2Item(id, changes) {
    const page = await admin.follow(`/administrator/index.php?option=com_k2&view=item&cid=${id}`);
    const html = page.text;
    const form = {
        title: fieldValue(html, 'title'),
        alias: fieldValue(html, 'alias'),
        catid: fieldValue(html, 'catid'),
        published: '1',
        access: fieldValue(html, 'access') || '1',
        language: fieldValue(html, 'language') || '*',
        created_by: fieldValue(html, 'created_by'),
        text: '<p>Edited body.</p>',
        id: String(id),
        option: 'com_k2',
        view: 'item',
        task: 'save',
        [csrfToken(html)]: '1',
        ...changes,
    };
    const res = await admin.request('/administrator/index.php', { method: 'POST', form });
    assert.ok([302, 303].includes(res.status), `K2 save status ${res.status}`);
    const list = await admin.follow(res.location);
    const messages = systemMessages(list.text);
    assert.ok(messages.some((m) => /saved/i.test(m)), messages.join(' | ') || 'no messages');
}

describe('article editor', () => {
    test('has a FastComments tab with the per-article options', async () => {
        const html = await openArticle(s.articles.custom);
        assert.match(html, /name="jform\[attribs\]\[fastcomments_enabled\]"/);
        // Joomla 3 adds the tab with a script, under the translated label.
        assert.match(html, /<div id="attrib-fastcomments" class="tab-pane">/);
        assert.match(html, /href=\\"#attrib-fastcomments\\" data-toggle=\\"tab\\">FastComments</);
        assert.equal(fieldValue(html, 'jform[attribs][fastcomments_identifier]'), 'legacy-thread-3');
        await admin.get(`/administrator/index.php?option=com_content&task=article.cancel&id=${s.articles.custom}&${csrfToken(html)}=1`);
    });
});

describe('page sync', () => {
    test('saving an article updates its FastComments page title and URL', async () => {
        const html = await openArticle(s.articles.plain);
        await saveArticle(s.articles.plain, html, { 'jform[title]': 'FC Test Article 1 Renamed' });

        const requests = await mockApiRequests();
        const lookup = requests.find((r) => r.method === 'GET');
        assert.equal(lookup.query.urlId, `joomla-article-${s.articles.plain}`);
        assert.equal(lookup.query.tenantId, 'demo');
        assert.equal(lookup.apiKey, 'test-secret');

        const patch = requests.find((r) => r.method === 'PATCH');
        assert.ok(patch, JSON.stringify(requests));
        assert.equal(patch.path, `/api/v1/pages/page-joomla-article-${s.articles.plain}`);
        assert.equal(patch.body.title, 'FC Test Article 1 Renamed');
        assert.ok(patch.body.url.startsWith(SITE + '/'), patch.body.url);
        assert.doesNotMatch(patch.body.url, /administrator/);
    });

    test('a custom identifier is synced under that identifier', async () => {
        const html = await openArticle(s.articles.custom);
        await saveArticle(s.articles.custom, html, {});
        const patch = (await mockApiRequests()).find((r) => r.method === 'PATCH');
        assert.equal(patch.path, '/api/v1/pages/page-legacy-thread-3');
    });

    test('sync can be turned off', async () => {
        setPluginParams({ sync_pages: 0 });
        try {
            const html = await openArticle(s.articles.plain);
            await saveArticle(s.articles.plain, html, {});
            assert.deepEqual(await mockApiRequests(), []);
        } finally {
            setPluginParams({ sync_pages: 1 });
        }
    });

    test('deleting an article deletes its FastComments page', async () => {
        await deleteArticle(s.articles.forced);

        const deleted = (await mockApiRequests()).find((r) => r.method === 'DELETE');
        assert.ok(deleted, 'DELETE request');
        assert.equal(deleted.path, `/api/v1/pages/page-joomla-article-${s.articles.forced}`);
    });

    test('deleting an article keeps a thread another article still uses', async () => {
        // Article 7's custom identifier is article 1's thread.
        await deleteArticle(s.articles.shared);
        assert.equal((await mockApiRequests()).filter((r) => r.method === 'DELETE').length, 0);
    });

    async function deleteArticle(id) {
        const list = await admin.follow('/administrator/index.php?option=com_content&view=articles');
        const token = csrfToken(list.text);

        const trash = await admin.request('/administrator/index.php?option=com_content&view=articles', {
            method: 'POST',
            form: { task: 'articles.trash', 'cid[]': String(id), boxchecked: '1', [token]: '1' },
        });
        assert.ok([302, 303].includes(trash.status));
        const del = await admin.request('/administrator/index.php?option=com_content&view=articles', {
            method: 'POST',
            form: { task: 'articles.delete', 'cid[]': String(id), boxchecked: '1', 'filter[published]': '-2', [token]: '1' },
        });
        assert.ok([302, 303].includes(del.status));
        const after = await admin.follow(del.location);
        const messages = systemMessages(after.text);
        assert.ok(messages.some((m) => /deleted/i.test(m)), messages.join(' | ') || 'no messages');
    }
});

describe('K2 page sync', () => {
    test('saving a K2 item updates its FastComments page title and URL', async () => {
        await saveK2Item(s.k2.items.plain, { title: 'FC K2 Item 1 Renamed' });

        const requests = await mockApiRequests();
        const lookup = requests.find((r) => r.method === 'GET');
        assert.ok(lookup, JSON.stringify(requests));
        assert.equal(lookup.query.urlId, String(s.k2.items.plain));

        const patch = requests.find((r) => r.method === 'PATCH');
        assert.equal(patch.path, `/api/v1/pages/page-${s.k2.items.plain}`);
        assert.equal(patch.body.title, 'FC K2 Item 1 Renamed');
        assert.ok(patch.body.url.startsWith(SITE + '/'), patch.body.url);
        assert.match(patch.body.url, /fc-k2-item-1/);
        assert.doesNotMatch(patch.body.url, /administrator/);
    });

    test('deleting a K2 item deletes its FastComments page', async () => {
        const list = await admin.follow('/administrator/index.php?option=com_k2&view=items');
        const token = csrfToken(list.text);
        const id = String(s.k2.items.second);

        const trash = await admin.request('/administrator/index.php', {
            method: 'POST',
            form: { option: 'com_k2', view: 'items', task: 'trash', 'cid[]': id, boxchecked: '1', [token]: '1' },
        });
        assert.ok([302, 303].includes(trash.status), `trash status ${trash.status}`);
        assert.equal((await mockApiRequests()).filter((r) => r.method === 'DELETE').length, 0, 'trashing keeps the comments');

        const remove = await admin.request('/administrator/index.php', {
            method: 'POST',
            form: { option: 'com_k2', view: 'items', task: 'remove', 'cid[]': id, boxchecked: '1', filter_trash: '1', [token]: '1' },
        });
        assert.ok([302, 303].includes(remove.status), `remove status ${remove.status}`);

        const deleted = (await mockApiRequests()).find((r) => r.method === 'DELETE');
        assert.ok(deleted, 'DELETE request');
        assert.equal(deleted.path, `/api/v1/pages/page-${id}`);
    });
});
