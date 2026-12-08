import { after, before, beforeEach, describe, test } from 'node:test';
import assert from 'node:assert/strict';
import { Browser, MAILPIT, WEBHOOK_PATH, clearMail, mail, seed, setPluginParams, signWebhook, sleep } from './helpers.mjs';

let s;
let seq = 0;

before(() => {
    s = seed();
});

after(() => {
    setPluginParams(s.plugin);
});

beforeEach(async () => {
    await clearMail();
});

function comment(overrides = {}) {
    seq++;
    return {
        id: `c-${Date.now()}-${seq}`,
        urlId: `joomla-article-${s.articles.plain}`,
        commenterName: 'Jane Reader',
        commenterEmail: 'jane@example.com',
        comment: 'Great article, thanks!',
        commentHTML: '<p>Great article, thanks!</p>',
        date: new Date().toISOString(),
        approved: true,
        isSpam: false,
        ...overrides,
    };
}

async function deliver(payload, { method = 'PUT', headers = null } = {}) {
    const body = JSON.stringify(payload);
    return new Browser().request(WEBHOOK_PATH, { method, body, headers: headers || signWebhook(body) });
}

async function mailCount() {
    // Mail delivery from PHP to Mailpit is synchronous, but give it a moment.
    await sleep(300);
    return (await mail()).length;
}

describe('webhook', () => {
    test('rejects a missing or wrong signature with 403', async () => {
        const payload = comment();
        const unsigned = await deliver(payload, { headers: { 'Content-Type': 'application/json' } });
        assert.equal(unsigned.status, 403);

        const body = JSON.stringify(payload);
        const wrong = await deliver(payload, { headers: signWebhook(body, undefined, 'not-the-secret') });
        assert.equal(wrong.status, 403);
        assert.equal(await mailCount(), 0);
    });

    test('emails the article author once for a new comment', async () => {
        const payload = comment();
        const res = await deliver(payload);
        assert.equal(res.status, 200, res.text);

        const messages = await mail();
        assert.equal(messages.length, 1);
        assert.equal(messages[0].To[0].Address, 'admin@example.com');
        assert.equal(messages[0].Subject, 'New comment on FC Test Article 1');

        const again = await deliver(payload);
        assert.equal(again.status, 200);
        assert.equal(await mailCount(), 1);
    });

    test('maps a custom thread identifier back to its article', async () => {
        await deliver(comment({ urlId: 'legacy-thread-3' }));
        const messages = await mail();
        assert.equal(messages.length, 1);
        assert.equal(messages[0].Subject, 'New comment on FC Test Article 3');
    });

    test('maps an identifier with slashes and non-ASCII characters back to its article', async () => {
        await deliver(comment({ urlId: s.importedThread }));
        const messages = await mail();
        assert.equal(messages.length, 1);
        assert.equal(messages[0].Subject, 'New comment on FC Test Article 6');
    });

    test('a thread shared by two articles emails the article that owns the identifier', async () => {
        await deliver(comment());
        const messages = await mail();
        assert.equal(messages.length, 1);
        assert.equal(messages[0].Subject, 'New comment on FC Test Article 1');
    });

    test('waits for approval, then notifies on the approving update', async () => {
        const pending = comment({ approved: false });
        await deliver(pending);
        assert.equal(await mailCount(), 0);

        await deliver({ ...pending, approved: true });
        assert.equal(await mailCount(), 1);
    });

    test('skips spam, old comments, the author\'s own comments, unknown pages and deletes', async () => {
        await deliver(comment({ isSpam: true }));
        await deliver(comment({ date: new Date(Date.now() - 3 * 86400 * 1000).toISOString() }));
        await deliver(comment({ commenterEmail: 'ADMIN@example.com' }));
        await deliver(comment({ urlId: 'some-other-page' }));
        const del = await deliver({ id: 'gone' }, { method: 'DELETE' });
        assert.equal(del.status, 200);
        assert.equal(await mailCount(), 0);
    });

    test('emails the author of a K2 item, found by its item id', async () => {
        await deliver(comment({ urlId: String(s.k2.items.plain) }));
        const messages = await mail();
        assert.equal(messages.length, 1);
        assert.equal(messages[0].To[0].Address, 'admin@example.com');
        assert.equal(messages[0].Subject, 'New comment on FC K2 Item 1');

        const message = await (await fetch(`${MAILPIT}/api/v1/message/${messages[0].ID}`)).json();
        assert.match(message.Text, /fc-k2-item-1/);
        assert.doesNotMatch(message.Text, /administrator/);
    });

    test('with k2-item-ID identifiers, only prefixed threads map to K2 items', async () => {
        setPluginParams({ k2_identifier: 'prefixed' });
        try {
            await deliver(comment({ urlId: String(s.k2.items.plain) }));
            assert.equal(await mailCount(), 0);

            await deliver(comment({ urlId: `k2-item-${s.k2.items.plain}` }));
            const messages = await mail();
            assert.equal(messages.length, 1);
            assert.equal(messages[0].Subject, 'New comment on FC K2 Item 1');
        } finally {
            setPluginParams({ k2_identifier: 'id' });
        }
    });

    test('accepts but does not email when notifications are off', async () => {
        setPluginParams({ email_notifications: 0 });
        try {
            const res = await deliver(comment());
            assert.equal(res.status, 200);
            assert.equal(await mailCount(), 0);
        } finally {
            setPluginParams({ email_notifications: 1 });
        }
    });
});
