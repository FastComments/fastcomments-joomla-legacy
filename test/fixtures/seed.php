<?php

/**
 * Seeds the test site and prints what it made as JSON. Idempotent.
 *
 *   php /opt/fixtures/seed.php
 *
 * Makes two article categories (FC Blog, FC Other), seven articles, the plugin
 * config (FC Other excluded), two modules on every page (Recent Comments and a
 * site-wide Live Chat), and a K2 category with three K2 items, one of them with
 * K2's comments turned off.
 */

use Joomla\Registry\Registry;

/** @var JDatabaseDriver $db */
$db = require __DIR__ . '/bootstrap.php';

JTable::addIncludePath(JPATH_ADMINISTRATOR . '/components/com_categories/tables');

$adminId = (int) $db->setQuery('SELECT id FROM #__users WHERE username = ' . $db->quote('admin'))->loadResult();
$now     = JFactory::getDate()->toSql();

function category($db, $alias, $title)
{
    $category = JTable::getInstance('Category');
    $category->load(array('extension' => 'com_content', 'alias' => $alias));
    if (!$category->id) {
        $category->extension   = 'com_content';
        $category->title       = $title;
        $category->alias       = $alias;
        $category->description = '';
        $category->published   = 1;
        $category->access      = 1;
        $category->params      = '{"category_layout":"","image":""}';
        $category->metadata    = '{}';
        $category->language    = '*';
        $category->setLocation(1, 'last-child');
        if (!$category->check() || !$category->store()) {
            throw new RuntimeException('category: ' . $category->getError());
        }
        $category->rebuildPath($category->id);
    }

    return (int) $category->id;
}

function article($db, $catid, $userId, $alias, $title, array $attribs)
{
    $article = JTable::getInstance('Content');
    $article->load(array('alias' => $alias, 'catid' => $catid));

    $article->title      = $title;
    $article->alias      = $alias;
    $article->introtext  = '<p>Intro text for ' . $title . '.</p>';
    $article->fulltext   = '<p>Full body for ' . $title . '.</p>';
    $article->state      = 1;
    $article->catid      = $catid;
    $article->created    = $article->created && $article->created !== $db->getNullDate() ? $article->created : JFactory::getDate()->toSql();
    $article->created_by = $userId;
    $article->publish_up = $article->created;
    $article->access     = 1;
    $article->language   = '*';
    $article->metadata   = '{}';
    $article->images     = '{}';
    $article->urls       = '{}';
    // Stored the way Joomla stores it, with escaped slashes and Unicode.
    $article->attribs    = (string) new Registry($attribs);
    if (!$article->check() || !$article->store()) {
        throw new RuntimeException('article: ' . $article->getError());
    }

    return (int) $article->id;
}

function module($db, $element, $title, array $params)
{
    $module = JTable::getInstance('Module');
    $module->load(array('module' => $element, 'title' => $title));
    $module->title     = $title;
    $module->module    = $element;
    $module->position  = 'position-7';
    $module->published = 1;
    $module->access    = 1;
    $module->showtitle = 1;
    $module->client_id = 0;
    $module->language  = '*';
    $module->params    = json_encode($params);
    if (!$module->check() || !$module->store()) {
        throw new RuntimeException('module: ' . $module->getError());
    }
    $db->setQuery('DELETE FROM #__modules_menu WHERE moduleid = ' . (int) $module->id)->execute();
    $db->setQuery('INSERT INTO #__modules_menu (moduleid, menuid) VALUES (' . (int) $module->id . ', 0)')->execute();

    return (int) $module->id;
}

/**
 * The defaults of every field under <fields name="params"> in one of K2's forms,
 * which is what K2 stores once a category or its options are saved.
 */
function k2Defaults($file, $fieldsName)
{
    $xml      = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_k2/' . $file);
    $defaults = array();
    $fields   = $fieldsName === null ? $xml->xpath('//fieldset/field') : $xml->xpath('//fields[@name="' . $fieldsName . '"]//field');
    foreach ($fields as $field) {
        // Joomla 3.9's Registry cannot store names with dots or other separators.
        if (isset($field['name']) && isset($field['default']) && preg_match('/^[A-Za-z0-9_]+$/', (string) $field['name'])) {
            $defaults[(string) $field['name']] = (string) $field['default'];
        }
    }

    return $defaults;
}

function k2Category($db, $alias, $title)
{
    $id = (int) $db->setQuery('SELECT id FROM #__k2_categories WHERE alias = ' . $db->quote($alias))->loadResult();
    if ($id) {
        return $id;
    }

    $row = (object) array(
        'name'             => $title,
        'alias'            => $alias,
        'description'      => '',
        'parent'           => 0,
        'extraFieldsGroup' => 0,
        'published'        => 1,
        'access'           => 1,
        'ordering'         => 1,
        'image'            => '',
        'params'           => json_encode(k2Defaults('models/category.xml', 'params')),
        'trash'            => 0,
        'plugins'          => '',
        'language'         => '*',
    );
    $db->insertObject('#__k2_categories', $row, 'id');

    return (int) $row->id;
}

function k2Item($db, $catid, $userId, $alias, $title, array $params)
{
    $id   = (int) $db->setQuery('SELECT id FROM #__k2_items WHERE alias = ' . $db->quote($alias))->loadResult();
    $now  = JFactory::getDate()->toSql();
    $item = array(
        'title'      => $title,
        'alias'      => $alias,
        'catid'      => $catid,
        'published'  => 1,
        'introtext'  => '<p>Intro text for ' . $title . '.</p>',
        'fulltext'   => '<p>Full body for ' . $title . '.</p>',
        'created_by' => $userId,
        'access'     => 1,
        'trash'      => 0,
        'params'     => json_encode($params),
        'language'   => '*',
    );
    if ($id) {
        $row = (object) ($item + array('id' => $id));
        $db->updateObject('#__k2_items', $row, 'id');

        return $id;
    }

    $row = (object) ($item + array('created' => $now, 'publish_up' => $now, 'modified' => $now, 'ordering' => 1));
    $db->insertObject('#__k2_items', $row, 'id');

    return (int) $row->id;
}

const IMPORTED_THREAD = 'https://old.example.com/2019/café-review';

$blog  = category($db, 'fc-blog', 'FC Blog');
$other = category($db, 'fc-other', 'FC Other');

$articles = array(
    'plain'    => article($db, $blog, $adminId, 'fc-test-article-1', 'FC Test Article 1', array()),
    'hidden'   => article($db, $blog, $adminId, 'fc-test-article-2', 'FC Test Article 2', array('fastcomments_enabled' => '0')),
    'custom'   => article($db, $blog, $adminId, 'fc-test-article-3', 'FC Test Article 3', array('fastcomments_identifier' => 'legacy-thread-3')),
    'excluded' => article($db, $other, $adminId, 'fc-test-article-4', 'FC Test Article 4', array()),
    'forced'   => article($db, $other, $adminId, 'fc-test-article-5', 'FC Test Article 5', array('fastcomments_enabled' => '1')),
    'imported' => article($db, $other, $adminId, 'fc-test-article-6', 'FC Test Article 6', array('fastcomments_identifier' => IMPORTED_THREAD)),
);
// Shares article 1's thread.
$articles['shared'] = article($db, $other, $adminId, 'fc-test-article-7', 'FC Test Article 7', array('fastcomments_identifier' => 'joomla-article-' . $articles['plain']));

$plugin = array(
    'tenant_id'           => 'demo',
    'api_secret'          => 'test-secret',
    'region'              => 'custom',
    'cdn_url'             => 'https://cdn.fastcomments.com',
    'site_url'            => 'http://mockapi:9000',
    'comment_style'       => 'comments',
    'show_counts'         => 1,
    'access'              => 1,
    'category_mode'       => 'exclude',
    'categories'          => array($other),
    'k2_identifier'       => 'id',
    'sso_mode'            => 'secure',
    'sso_display_name'    => 'name',
    'sso_gravatar'        => 1,
    'sync_pages'          => 1,
    'email_notifications' => 1,
);
$db->setQuery(
    'UPDATE #__extensions SET enabled = 1, params = ' . $db->quote(json_encode($plugin))
    . ' WHERE type = ' . $db->quote('plugin') . ' AND element = ' . $db->quote('fastcomments') . ' AND folder = ' . $db->quote('content')
)->execute();

$modules = array(
    'recentComments' => module($db, 'mod_fastcomments_recent_comments', 'Recent Comments', array('count' => 7, 'cache' => 0)),
    'siteChat'       => module($db, 'mod_fastcomments', 'Site Chat', array('widget_style' => 'livechat', 'identifier' => 'site-chat')),
);

$k2 = null;
if (is_dir(JPATH_ADMINISTRATOR . '/components/com_k2')) {
    // K2's global options, as saved from its Options screen.
    $k2Options = new Registry((string) $db->setQuery(
        'SELECT params FROM #__extensions WHERE type = ' . $db->quote('component') . ' AND element = ' . $db->quote('com_k2')
    )->loadResult());
    $k2Options->loadArray(k2Defaults('config.xml', null));
    $k2Options->set('comments', '1');
    $db->setQuery(
        'UPDATE #__extensions SET params = ' . $db->quote($k2Options->toString())
        . ' WHERE type = ' . $db->quote('component') . ' AND element = ' . $db->quote('com_k2')
    )->execute();

    $k2Category = k2Category($db, 'fc-k2-reviews', 'FC K2 Reviews');
    $k2 = array(
        'category' => $k2Category,
        'items'    => array(
            'plain'     => k2Item($db, $k2Category, $adminId, 'fc-k2-item-1', 'FC K2 Item 1', array()),
            'second'    => k2Item($db, $k2Category, $adminId, 'fc-k2-item-2', 'FC K2 Item 2', array()),
            'noComments' => k2Item($db, $k2Category, $adminId, 'fc-k2-item-3', 'FC K2 Item 3', array('itemComments' => '0')),
        ),
    );
}

echo json_encode(array(
    'adminId'        => $adminId,
    'categories'     => array('blog' => $blog, 'other' => $other),
    'articles'       => $articles,
    'importedThread' => IMPORTED_THREAD,
    'plugin'         => $plugin,
    'modules'        => $modules,
    'k2'             => $k2,
)), "\n";
