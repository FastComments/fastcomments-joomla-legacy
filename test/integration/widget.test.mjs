import { after, before, describe, test } from 'node:test';
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import {
    API_SECRET, Browser, SITE, articlePath, categoryBlogPath, countBadges, inlineScripts, k2CategoryPath, k2ItemPath, phpErrors, scriptSrcs, seed, setModuleParams,
    setPluginEnabled, setPluginParams, widgets,
} from './helpers.mjs';

let s;

before(() => {
    s = seed();
});

after(() => {
    setPluginParams(s.plugin);
});

function articleWidgets(html) {
    return widgets(html).filter((w) => w.steps.some((step) => step.fn === 'FastCommentsUI'));
}

describe('single article', () => {
    test('renders one comment widget with the article thread and a canonical URL', async () => {
        const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog) + '&utm_source=newsletter');
        assert.equal(res.status, 200);
        assert.deepEqual(phpErrors(res.text), []);

        const found = articleWidgets(res.text);
        assert.equal(found.length, 1);
        const { config, steps } = found[0];
        assert.deepEqual(steps, [{ fn: 'FastCommentsUI', mode: 'widget' }]);
        assert.equal(config.tenantId, 'demo');
        assert.equal(config.urlId, `joomla-article-${s.articles.plain}`);
        assert.equal(config.pageTitle, 'FC Test Article 1');
        assert.equal(config.locale, 'en-GB');
        assert.ok(config.url.startsWith(SITE + '/'), config.url);
        assert.doesNotMatch(config.url, /utm_source/);
        assert.match(config.url, /fc-test-article-1/);
    });

    test('loads scripts as deferred files, with no inline script', async () => {
        const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
        const srcs = scriptSrcs(res.text);
        assert.ok(srcs.some((src) => src.includes('/media/lib_fastcomments/js/fastcomments.js')), srcs.join('\n'));
        assert.ok(srcs.includes('https://cdn.fastcomments.com/js/embed-v2.min.js'), srcs.join('\n'));
        assert.match(res.text, /<script src="https:\/\/cdn\.fastcomments\.com\/js\/embed-v2\.min\.js" defer/);
        for (const script of inlineScripts(res.text)) {
            assert.doesNotMatch(script, /fastcomments/i);
        }
    });

    test('has a noscript fallback for the same thread', async () => {
        const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
        const m = res.text.match(/<noscript><iframe src="([^"]+)"/);
        assert.ok(m, 'noscript iframe');
        const src = new URL(m[1].replaceAll('&amp;', '&'));
        assert.equal(src.origin + src.pathname, 'http://mockapi:9000/ssr/comments');
        assert.equal(src.searchParams.get('urlId'), `joomla-article-${s.articles.plain}`);
    });

    test('an article set to Hide has no widget', async () => {
        const res = await new Browser().get(articlePath(s.articles.hidden, s.categories.blog));
        assert.equal(res.status, 200);
        assert.equal(articleWidgets(res.text).length, 0);
    });

    test('a custom thread identifier is used as the urlId', async () => {
        const res = await new Browser().get(articlePath(s.articles.custom, s.categories.blog));
        assert.equal(articleWidgets(res.text)[0].config.urlId, 'legacy-thread-3');
    });

    test('an excluded category has no widget, unless the article is set to Show', async () => {
        const excluded = await new Browser().get(articlePath(s.articles.excluded, s.categories.other));
        assert.equal(articleWidgets(excluded.text).length, 0);

        const forced = await new Browser().get(articlePath(s.articles.forced, s.categories.other));
        assert.equal(articleWidgets(forced.text).length, 1);
    });

    test('the Access level hides the widget from guests only', async () => {
        setPluginParams({ access: 2 });
        try {
            const guest = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
            assert.equal(articleWidgets(guest.text).length, 0);

            const user = new Browser();
            await user.loginSite();
            const member = await user.get(articlePath(s.articles.plain, s.categories.blog));
            assert.equal(articleWidgets(member.text).length, 1);
        } finally {
            setPluginParams({ access: 1 });
        }
    });

    test('each commenting style loads its own script', async () => {
        const expected = {
            livechat: [['FastCommentsLiveChat', 'widget'], 'embed-live-chat.min.js'],
            collabchat: [['FastCommentsCollabChat', 'content'], 'embed-collab-chat.min.js'],
            imagechat: [['FastCommentsImageChat', 'images'], 'embed-image-chat.min.js'],
        };
        try {
            for (const [style, [[fn, mode], file]] of Object.entries(expected)) {
                setPluginParams({ comment_style: style });
                const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
                const widget = widgets(res.text).find((w) => w.config.urlId === `joomla-article-${s.articles.plain}`);
                assert.deepEqual(widget.steps, [{ fn, mode }], style);
                assert.ok(scriptSrcs(res.text).includes(`https://cdn.fastcomments.com/js/${file}`), style);
            }
        } finally {
            setPluginParams({ comment_style: 'comments' });
        }
    });

    test('the EU region loads from the EU CDN', async () => {
        try {
            setPluginParams({ region: 'eu' });
            const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
            assert.ok(scriptSrcs(res.text).includes('https://cdn-eu.fastcomments.com/js/embed-v2.min.js'));
            assert.match(res.text, /<noscript><iframe src="https:\/\/eu\.fastcomments\.com\/ssr\/comments\?/);
        } finally {
            setPluginParams({ region: 'custom' });
        }
    });
});

describe('list views', () => {
    test('the category blog shows a count badge per article and no widget', async () => {
        const res = await new Browser().get(categoryBlogPath(s.categories.blog));
        assert.equal(res.status, 200);
        assert.deepEqual(phpErrors(res.text), []);
        assert.equal(articleWidgets(res.text).length, 0);

        const badges = countBadges(res.text).sort();
        assert.deepEqual(badges, [`joomla-article-${s.articles.plain}`, 'legacy-thread-3'].sort());

        const bulk = scriptSrcs(res.text).filter((src) => src.endsWith('/embed-widget-comment-count-bulk.min.js'));
        assert.equal(bulk.length, 1);
        assert.match(res.text, /data-fastcomments-tenant="demo"/);
    });
});

describe('fresh install', () => {
    test('with only a Tenant ID, guests and logged-in users get the comment form, not a login prompt', async () => {
        setPluginParams({ api_secret: '', sso_mode: '' });
        try {
            const guest = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
            assert.equal(articleWidgets(guest.text)[0].config.sso, undefined);

            const browser = new Browser();
            await browser.loginSite();
            const member = await browser.get(articlePath(s.articles.plain, s.categories.blog));
            const { config } = articleWidgets(member.text)[0];
            assert.equal(config.sso, undefined);
            assert.equal(config.simpleSSO, undefined);
        } finally {
            setPluginParams({ api_secret: s.plugin.api_secret, sso_mode: s.plugin.sso_mode });
        }
    });

    test('Secure SSO without an API Secret sends no SSO config', async () => {
        setPluginParams({ api_secret: '', sso_mode: 'secure' });
        try {
            const browser = new Browser();
            await browser.loginSite();
            const res = await browser.get(articlePath(s.articles.plain, s.categories.blog));
            assert.equal(articleWidgets(res.text)[0].config.sso, undefined);
        } finally {
            setPluginParams({ api_secret: s.plugin.api_secret });
        }
    });
});

describe('secure SSO', () => {
    test('a guest gets login and logout links but no identity', async () => {
        const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
        const { sso } = articleWidgets(res.text)[0].config;
        assert.ok(sso.loginURL.startsWith(SITE));
        assert.equal(sso.userDataJSONBase64, undefined);
    });

    test('a logged-in user is signed in with a valid signature', async () => {
        const browser = new Browser();
        await browser.loginSite();
        const res = await browser.get(articlePath(s.articles.plain, s.categories.blog));
        const { sso } = articleWidgets(res.text)[0].config;

        const expected = createHmac('sha256', API_SECRET).update(sso.timestamp + sso.userDataJSONBase64).digest('hex');
        assert.equal(sso.verificationHash, expected);

        const user = JSON.parse(Buffer.from(sso.userDataJSONBase64, 'base64').toString('utf8'));
        assert.equal(user.id, String(s.adminId));
        assert.equal(user.email, 'admin@example.com');
        assert.equal(user.username, 'Site Admin');
        assert.equal(user.isAdmin, true);
        assert.match(user.avatar, /^https:\/\/www\.gravatar\.com\/avatar\/[0-9a-f]{32}/);
    });

    test('a fastcomments plugin can change the user data before it is signed', async () => {
        // test/fixtures/plg_fastcomments_stafflabel, the README example.
        const browser = new Browser();
        await browser.loginSite();
        const res = await browser.get(articlePath(s.articles.plain, s.categories.blog));
        const { sso } = articleWidgets(res.text)[0].config;
        assert.equal(sso.verificationHash, createHmac('sha256', API_SECRET).update(sso.timestamp + sso.userDataJSONBase64).digest('hex'));
        const user = JSON.parse(Buffer.from(sso.userDataJSONBase64, 'base64').toString('utf8'));
        assert.equal(user.displayLabel, 'Staff');
        assert.equal(user.isModerator, true);
    });

    test('the display name and Gravatar follow the settings', async () => {
        setPluginParams({ sso_display_name: 'username', sso_gravatar: 0 });
        try {
            const browser = new Browser();
            await browser.loginSite();
            const res = await browser.get(articlePath(s.articles.plain, s.categories.blog));
            const { sso } = articleWidgets(res.text)[0].config;
            const user = JSON.parse(Buffer.from(sso.userDataJSONBase64, 'base64').toString('utf8'));
            assert.equal(user.username, 'admin');
            assert.equal(user.avatar, undefined);
        } finally {
            setPluginParams({ sso_display_name: 'name', sso_gravatar: 1 });
        }
    });

    test('the logout link logs the user out and returns to the article', async () => {
        const browser = new Browser();
        await browser.loginSite();
        const articleUrl = articlePath(s.articles.plain, s.categories.blog);
        const page = await browser.get(articleUrl);
        const { sso, url } = articleWidgets(page.text)[0].config;

        assert.ok(sso.logoutURL.startsWith(SITE), sso.logoutURL);

        const res = await browser.get(sso.logoutURL);
        assert.ok([302, 303].includes(res.status), `logout status ${res.status}`);
        assert.equal(new URL(res.location, SITE).href, url);

        const after = await browser.get(articleUrl);
        assert.equal(articleWidgets(after.text)[0].config.sso.userDataJSONBase64, undefined);
    });

    test('the login link returns to the article', async () => {
        const page = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
        const { sso, url } = articleWidgets(page.text)[0].config;
        const ret = new URL(sso.loginURL).searchParams.get('return');
        assert.equal(Buffer.from(ret, 'base64').toString('utf8'), url);
    });
});

describe('modules', () => {
    test('Recent Comments uses the plugin Tenant ID and its own count', async () => {
        const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
        const widget = widgets(res.text).find((w) => w.steps[0].fn === 'FastCommentsRecentCommentsV2');
        assert.ok(widget, 'recent comments widget');
        assert.equal(widget.config.tenantId, 'demo');
        assert.equal(widget.config.count, 7);
        assert.ok(scriptSrcs(res.text).includes('https://cdn.fastcomments.com/js/widget-recent-comments-v2.min.js'));
    });

    test('the Widget module places a live chat with its own thread on any page', async () => {
        const res = await new Browser().get(categoryBlogPath(s.categories.blog));
        const widget = widgets(res.text).find((w) => w.config.urlId === 'site-chat');
        assert.ok(widget, 'site chat widget');
        assert.deepEqual(widget.steps, [{ fn: 'FastCommentsLiveChat', mode: 'widget' }]);
        assert.ok(widget.config.sso.loginURL);
    });

    test('without an identifier the Widget module gives each page its own thread', async () => {
        setModuleParams(s.modules.siteChat, { identifier: '' });
        try {
            const isChat = (w) => w.steps[0].fn === 'FastCommentsLiveChat';
            const blog = widgets((await new Browser().get(categoryBlogPath(s.categories.blog) + '&utm_source=x')).text).find(isChat);
            const other = widgets((await new Browser().get(categoryBlogPath(s.categories.other))).text).find(isChat);

            assert.equal(blog.config.urlId, blog.config.url);
            assert.match(blog.config.url, new RegExp(`[?&]id=${s.categories.blog}(&|$)`));
            assert.doesNotMatch(blog.config.url, /utm_source/);
            assert.notEqual(blog.config.urlId, other.config.urlId);

            // The plugin hides comments on this article, so the module shows the article's thread.
            const onHidden = widgets((await new Browser().get(articlePath(s.articles.hidden, s.categories.blog))).text).find(isChat);
            assert.equal(onHidden.config.urlId, `joomla-article-${s.articles.hidden}`);
        } finally {
            setModuleParams(s.modules.siteChat, { identifier: 'site-chat' });
        }
    });

    test('the Widget module adds a live chat or collab chat beside the article comments', async () => {
        try {
            for (const [style, fn] of [['livechat', 'FastCommentsLiveChat'], ['collabchat', 'FastCommentsCollabChat']]) {
                setModuleParams(s.modules.siteChat, { identifier: '', widget_style: style });
                const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
                const fns = widgets(res.text)
                    .filter((w) => w.config.urlId === `joomla-article-${s.articles.plain}`)
                    .map((w) => w.steps[0].fn)
                    .sort();
                assert.deepEqual(fns, [fn, 'FastCommentsUI'].sort(), style);
                // One thread, one server-rendered fallback.
                assert.equal((res.text.match(/<noscript><iframe/g) || []).length, 1, style);
            }
        } finally {
            setModuleParams(s.modules.siteChat, { identifier: 'site-chat', widget_style: 'livechat' });
        }
    });

    test('the Widget module skips a style that would mount the same widget twice', async () => {
        setModuleParams(s.modules.siteChat, { identifier: '', widget_style: 'collabchat_comments' });
        try {
            const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
            const threads = widgets(res.text).filter((w) => w.config.urlId === `joomla-article-${s.articles.plain}`);
            assert.equal(threads.length, 1);
            assert.deepEqual(threads[0].steps, [{ fn: 'FastCommentsUI', mode: 'widget' }]);
        } finally {
            setModuleParams(s.modules.siteChat, { identifier: 'site-chat', widget_style: 'livechat' });
        }
    });

    test('the Widget module skips a thread the plugin already shows on the page', async () => {
        setModuleParams(s.modules.siteChat, { identifier: '', widget_style: 'comments' });
        try {
            const res = await new Browser().get(articlePath(s.articles.plain, s.categories.blog));
            const threads = widgets(res.text).filter((w) => w.config.urlId === `joomla-article-${s.articles.plain}`);
            assert.equal(threads.length, 1);
            assert.equal((res.text.match(/<noscript><iframe/g) || []).length, 1);
        } finally {
            setModuleParams(s.modules.siteChat, { identifier: 'site-chat', widget_style: 'livechat' });
        }
    });

    test('on a K2 item the Widget module uses the item thread', async () => {
        setModuleParams(s.modules.siteChat, { identifier: '' });
        try {
            const res = await new Browser().get(k2ItemPath(s.k2.items.plain));
            const chat = widgets(res.text).find((w) => w.steps[0].fn === 'FastCommentsLiveChat');
            assert.equal(chat.config.urlId, String(s.k2.items.plain));
        } finally {
            setModuleParams(s.modules.siteChat, { identifier: 'site-chat' });
        }
    });
});

describe('K2', () => {
    test('a K2 item gets the comment widget on its own thread, in place of K2 comments', async () => {
        const res = await new Browser().get(k2ItemPath(s.k2.items.plain) + '&utm_source=newsletter');
        assert.equal(res.status, 200);
        assert.deepEqual(phpErrors(res.text), []);

        const found = articleWidgets(res.text);
        assert.equal(found.length, 1);
        const { config } = found[0];
        // The bare item id, as the Disqus K2 plugin names threads.
        assert.equal(config.urlId, String(s.k2.items.plain));
        assert.equal(config.pageTitle, 'FC K2 Item 1');
        assert.ok(config.url.startsWith(SITE + '/'), config.url);
        assert.match(config.url, /fc-k2-item-1/);
        assert.doesNotMatch(config.url, /utm_source/);
        assert.ok(config.sso.loginURL.startsWith(SITE));

        assert.match(res.text, /<a name="itemCommentsAnchor" id="itemCommentsAnchor"><\/a><div id="fastcomments-widget-/);
        // K2's own comment form is gone.
        assert.doesNotMatch(res.text, /id="comment-form"|class="itemCommentsForm"/);
        const m = res.text.match(/<noscript><iframe src="([^"]+)"/);
        assert.equal(new URL(m[1].replaceAll('&amp;', '&')).searchParams.get('urlId'), String(s.k2.items.plain));
    });

    test('with the K2 plugin off, K2 shows its own comments again', async () => {
        setPluginEnabled('k2', false);
        try {
            const res = await new Browser().get(k2ItemPath(s.k2.items.plain));
            assert.equal(articleWidgets(res.text).length, 0);
            assert.match(res.text, /id="comment-form"|class="itemCommentsForm"/);
        } finally {
            setPluginEnabled('k2', true);
        }
    });

    test('the item page links its comment count to the comments', async () => {
        const res = await new Browser().get(k2ItemPath(s.k2.items.plain));
        assert.deepEqual(countBadges(res.text), [String(s.k2.items.plain)]);
        assert.match(res.text, /<a class="itemCommentsLink k2Anchor" href="[^"]*fc-k2-item-1[^"]*#itemCommentsAnchor"><span class="fast-comments-count"/);
    });

    test('an item with K2 comments turned off gets no widget', async () => {
        const res = await new Browser().get(k2ItemPath(s.k2.items.noComments));
        assert.equal(res.status, 200);
        assert.equal(articleWidgets(res.text).length, 0);
    });

    test('the K2 category listing shows a count per item and no widget', async () => {
        const res = await new Browser().get(k2CategoryPath(s.k2.category));
        assert.equal(res.status, 200);
        assert.deepEqual(phpErrors(res.text), []);
        assert.equal(articleWidgets(res.text).length, 0);

        const badges = countBadges(res.text).sort();
        // Item 3 has K2 comments turned off, so it has no count, and no K2 link, to comments it does not have.
        assert.deepEqual(badges, [String(s.k2.items.plain), String(s.k2.items.second)].sort());
        assert.doesNotMatch(res.text, /Be the first to comment/);
        assert.equal(scriptSrcs(res.text).filter((src) => src.endsWith('/embed-widget-comment-count-bulk.min.js')).length, 1);
    });

    test('the k2-item-ID identifier setting names threads with a prefix', async () => {
        setPluginParams({ k2_identifier: 'prefixed' });
        try {
            const res = await new Browser().get(k2ItemPath(s.k2.items.plain));
            assert.equal(articleWidgets(res.text)[0].config.urlId, `k2-item-${s.k2.items.plain}`);
        } finally {
            setPluginParams({ k2_identifier: 'id' });
        }
    });

    test('the Access level applies to K2 items too', async () => {
        setPluginParams({ access: 2 });
        try {
            const guest = await new Browser().get(k2ItemPath(s.k2.items.plain));
            assert.equal(articleWidgets(guest.text).length, 0);
        } finally {
            setPluginParams({ access: 1 });
        }
    });
});
