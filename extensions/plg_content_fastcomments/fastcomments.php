<?php

/**
 * @package     FastComments\Plugin\Content\FastComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use FastComments\Library\Api\PagesApi;
use FastComments\Library\Api\PagesApiException;
use FastComments\Library\ArticleThread;
use FastComments\Library\K2Thread;
use FastComments\Library\Settings;
use FastComments\Library\SiteUrl;
use FastComments\Library\Webhook\CommentNotification;
use FastComments\Library\Webhook\WebhookSignature;
use FastComments\Library\Widget\ThreadWidget;
use FastComments\Library\Widget\WidgetRenderer;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

if (is_file(JPATH_LIBRARIES . '/fastcomments/loader.php')) {
    require_once JPATH_LIBRARIES . '/fastcomments/loader.php';
}

/**
 * Comments below Joomla articles, comment counts in article lists, page sync for
 * articles and K2 items, and the webhook that emails authors.
 *
 * The K2 comment block itself comes from the K2 - FastComments plugin.
 */
class PlgContentFastcomments extends CMSPlugin
{
    /**
     * Contexts of the list views (category, blog, featured, archive) that show count badges.
     */
    const LIST_CONTEXTS = 'com_content.category,com_content.featured,com_content.archive';

    /**
     * Contexts an article is saved or deleted in, from the backend and the frontend editor.
     */
    const ARTICLE_SAVE_CONTEXTS = 'com_content.article,com_content.form';

    const K2_ITEM_CONTEXT = 'com_k2.item';

    const NOTIFIED_TABLE = '#__fastcomments_notified';

    protected $autoloadLanguage = true;

    /**
     * @var \Joomla\CMS\Application\CMSApplication  Set by Joomla.
     */
    protected $app;

    /**
     * @var \JDatabaseDriver  Set by Joomla.
     */
    protected $db;

    /**
     * @var array<int, bool>  Articles whose widget was rendered this request.
     */
    private $renderedArticles = array();

    /**
     * The comment widget below a single article.
     *
     * @return string
     */
    public function onContentAfterDisplay($context, &$article, &$params, $page = 0)
    {
        if ($context !== 'com_content.article' || !$this->ready() || !$this->app->isClient('site')) {
            return '';
        }

        $settings = $this->settings();
        if ($settings->tenantId() === '' || empty($article->id) || !$this->canView($settings)) {
            return '';
        }

        $id = (int) $article->id;

        // The com_content.article context also fires for every teaser in some
        // list layouts, so only the article's own page gets the widget.
        if (!$this->isSingleArticleView($id) || isset($this->renderedArticles[$id])) {
            return '';
        }

        $attribs = $this->attribs($article);
        if (!ArticleThread::isEnabled($settings, isset($article->catid) ? (int) $article->catid : 0, $attribs)) {
            return '';
        }
        $this->renderedArticles[$id] = true;

        $urlId = ArticleThread::urlId($id, $attribs);
        $style = $settings->commentStyle();
        if (WidgetRenderer::hasRendered($style, $urlId)) {
            // A FastComments - Widget module loaded into the article text already mounts this widget on this thread.
            return '';
        }

        return ThreadWidget::render($settings, $style, $urlId, $this->articleUrl($article), isset($article->title) ? (string) $article->title : '');
    }

    /**
     * A comment count badge on each article teaser in list views.
     *
     * Uses the before-display slot because the default blog layout only shows the
     * after-title slot when the intro text is hidden.
     *
     * @return string
     */
    public function onContentBeforeDisplay($context, &$article, &$params, $page = 0)
    {
        if (!\in_array($context, explode(',', self::LIST_CONTEXTS), true) || !$this->ready() || !$this->app->isClient('site')) {
            return '';
        }

        $settings = $this->settings();
        if (!$settings->showCounts() || $settings->tenantId() === '' || empty($article->id) || !$this->canView($settings)) {
            return '';
        }

        $attribs = $this->attribs($article);
        if (!ArticleThread::isEnabled($settings, isset($article->catid) ? (int) $article->catid : 0, $attribs)) {
            return '';
        }

        return WidgetRenderer::countBadge($settings, ArticleThread::urlId((int) $article->id, $attribs));
    }

    /**
     * Adds the per-article FastComments options to the article editor.
     *
     * @return bool
     */
    public function onContentPrepareForm($form, $data)
    {
        if (!$form instanceof Form || $form->getName() !== 'com_content.article') {
            return true;
        }

        Form::addFormPath(__DIR__ . '/forms');
        $form->loadFile('article', false);

        return true;
    }

    /**
     * Keeps the FastComments page title and URL in step with the article or K2 item.
     */
    public function onContentAfterSave($context, $item, $isNew)
    {
        if ($isNew || empty($item->id) || !$this->ready()) {
            return;
        }

        $thread = $this->savedThread($context, $item);
        $api    = $thread === null ? null : $this->pagesApi();
        if ($api === null) {
            return;
        }

        // A save must never fail because FastComments is unreachable.
        try {
            $page = $api->getPageByUrlId($thread['urlId']);
            if ($page !== null) {
                $api->updatePage((string) $page['id'], array('title' => $thread['title'], 'url' => $thread['url']));
            }
        } catch (PagesApiException $e) {
            Log::add('FastComments: could not sync ' . $context . ' ' . (int) $item->id . ': ' . $e->getMessage(), Log::WARNING, 'fastcomments');
        }
    }

    /**
     * Removes the FastComments page, with its comments, when the article or K2 item is deleted.
     */
    public function onContentAfterDelete($context, $item)
    {
        if (empty($item->id) || !$this->ready()) {
            return;
        }

        $settings = $this->settings();
        if ($context === self::K2_ITEM_CONTEXT) {
            $urlId = K2Thread::urlId($settings, (int) $item->id);
        } elseif (\in_array($context, explode(',', self::ARTICLE_SAVE_CONTEXTS), true)) {
            // A thread other articles still show, through a shared identifier, keeps its comments.
            $urlId = ArticleThread::urlId((int) $item->id, $this->attribs($item));
            foreach ($this->articlesUsing($urlId) as $article) {
                if ((int) $article->id !== (int) $item->id) {
                    return;
                }
            }
        } else {
            return;
        }

        $api = $this->pagesApi();
        if ($api === null) {
            return;
        }

        try {
            $page = $api->getPageByUrlId($urlId);
            if ($page !== null) {
                $api->deletePage((string) $page['id']);
            }
        } catch (PagesApiException $e) {
            Log::add('FastComments: could not delete the page of ' . $context . ' ' . (int) $item->id . ': ' . $e->getMessage(), Log::WARNING, 'fastcomments');
        }
    }

    /**
     * The webhook endpoint:
     * index.php?option=com_ajax&group=content&plugin=fastcomments&format=raw
     *
     * Emails the author of an article or K2 item when a new comment is posted on it.
     *
     * @return string
     */
    public function onAjaxFastcomments()
    {
        if (!$this->ready()) {
            return '';
        }

        list($status, $body) = $this->handleWebhook();

        $this->app->setHeader('status', (string) $status, true);
        Factory::getDocument()->setMimeEncoding('application/json');

        return json_encode($body);
    }

    /**
     * The thread a saved article or K2 item belongs to, or null for any other content.
     *
     * @return array|null  urlId, title and url.
     */
    private function savedThread($context, $item)
    {
        if ($context === self::K2_ITEM_CONTEXT) {
            $k2Item = $this->k2Item((int) $item->id);

            return $k2Item === null ? null : array(
                'urlId' => K2Thread::urlId($this->settings(), (int) $item->id),
                'title' => (string) $k2Item->title,
                'url'   => K2Thread::url($k2Item->id, $k2Item->alias, $k2Item->catid, $k2Item->category_alias),
            );
        }

        if (!\in_array($context, explode(',', self::ARTICLE_SAVE_CONTEXTS), true)) {
            return null;
        }

        return array(
            'urlId' => ArticleThread::urlId((int) $item->id, $this->attribs($item)),
            'title' => (string) $item->title,
            'url'   => $this->articleUrl($item),
        );
    }

    /**
     * @return array  The HTTP status and the JSON body.
     */
    private function handleWebhook()
    {
        $settings = $this->settings();
        if ($settings->apiSecret() === '') {
            return array(500, array('error' => 'Not configured'));
        }

        $server = $this->app->input->server;
        $body   = (string) file_get_contents('php://input');
        if (!WebhookSignature::isValid(
            $settings->apiSecret(),
            $server->getString('HTTP_X_FASTCOMMENTS_TIMESTAMP', ''),
            $server->getString('HTTP_X_FASTCOMMENTS_SIGNATURE', ''),
            $body
        )) {
            return array(403, array('error' => 'Invalid signature'));
        }

        if (strtoupper($server->getString('REQUEST_METHOD', '')) === 'DELETE' || !$settings->emailNotifications()) {
            return array(200, array('status' => 'ok'));
        }

        $payload = json_decode($body, true);
        if (!\is_array($payload) || !isset($payload['urlId']) || !\is_string($payload['urlId']) || $payload['urlId'] === '') {
            return array(400, array('error' => 'Invalid payload'));
        }

        $target = $this->notificationTarget($settings, $payload['urlId']);
        if ($target === null) {
            return array(200, array('status' => 'ok'));
        }

        $author = new User((int) $target['createdBy']);
        if (empty($author->id) || $author->block || empty($author->email)) {
            return array(200, array('status' => 'ok'));
        }

        $commentId = CommentNotification::commentToNotify($payload, time(), (string) $author->email);
        if ($commentId === null || !$this->claimNotification($commentId)) {
            return array(200, array('status' => 'ok'));
        }

        $this->sendNotification($author, $target, $payload);

        return array(200, array('status' => 'ok'));
    }

    /**
     * The article or K2 item a thread belongs to: an article whose identifier it
     * is, otherwise the K2 item it names.
     *
     * @return array|null  id, title, url and createdBy.
     */
    private function notificationTarget(Settings $settings, $urlId)
    {
        $articles = $this->articlesUsing($urlId);
        if ($articles !== array()) {
            return array(
                'id'        => (int) $articles[0]->id,
                'title'     => (string) $articles[0]->title,
                'url'       => $this->articleUrl($articles[0]),
                'createdBy' => (int) $articles[0]->created_by,
            );
        }

        $itemId = K2Thread::itemIdFromUrlId($settings, $urlId);
        $item   = $itemId === null ? null : $this->k2Item($itemId);
        if ($item === null) {
            return null;
        }

        return array(
            'id'        => (int) $item->id,
            'title'     => (string) $item->title,
            'url'       => K2Thread::url($item->id, $item->alias, $item->catid, $item->category_alias),
            'createdBy' => (int) $item->created_by,
        );
    }

    /**
     * Every article whose thread is $urlId, the identifier's owner first.
     *
     * @return object[]
     */
    private function articlesUsing($urlId)
    {
        $db         = $this->db;
        $conditions = array();
        $ownerId    = ArticleThread::articleIdFromUrlId($urlId);
        if ($ownerId !== null) {
            $conditions[] = $db->quoteName('id') . ' = ' . (int) $ownerId;
        }

        // Joomla stores attribs with escaped slashes and Unicode; other code may
        // not, so both spellings are searched and each match is checked below.
        $spellings = array_unique(array(
            json_encode(array(ArticleThread::ATTRIB_IDENTIFIER => $urlId)),
            json_encode(array(ArticleThread::ATTRIB_IDENTIFIER => $urlId), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ));
        foreach ($spellings as $json) {
            // Backslash is the LIKE escape character, so the backslashes in the JSON need escaping too.
            $conditions[] = $db->quoteName('attribs') . ' LIKE ' . $db->quote('%' . addcslashes(substr($json, 1, -1), '\\%_') . '%');
        }

        $query = $db->getQuery(true)
            ->select($db->quoteName(array('id', 'title', 'alias', 'catid', 'language', 'created_by', 'attribs')))
            ->from($db->quoteName('#__content'))
            ->where('(' . implode(' OR ', $conditions) . ')')
            ->order($db->quoteName('id') . ' ASC');

        $articles = array();
        foreach ($db->setQuery($query, 0, 50)->loadObjectList() as $article) {
            if (ArticleThread::urlId((int) $article->id, $this->attribs($article)) === $urlId) {
                $articles[] = $article;
            }
        }

        usort($articles, function ($a, $b) use ($ownerId) {
            return (int) ((int) $b->id === $ownerId) - (int) ((int) $a->id === $ownerId);
        });

        return $articles;
    }

    /**
     * A K2 item with its category alias, or null when K2 is not installed or has no such item.
     *
     * @return object|null
     */
    private function k2Item($itemId)
    {
        if (!ComponentHelper::isEnabled('com_k2')) {
            return null;
        }

        $db   = $this->db;
        $item = $db->setQuery(
            $db->getQuery(true)
                ->select('i.' . $db->quoteName('id') . ', i.' . $db->quoteName('title') . ', i.' . $db->quoteName('alias'))
                ->select('i.' . $db->quoteName('catid') . ', i.' . $db->quoteName('created_by'))
                ->select('c.' . $db->quoteName('alias') . ' AS ' . $db->quoteName('category_alias'))
                ->from($db->quoteName('#__k2_items', 'i'))
                ->join('LEFT', $db->quoteName('#__k2_categories', 'c') . ' ON c.' . $db->quoteName('id') . ' = i.' . $db->quoteName('catid'))
                ->where('i.' . $db->quoteName('id') . ' = ' . (int) $itemId)
        )->loadObject();

        return $item ?: null;
    }

    /**
     * Records that a comment was notified. False when it already was, so each comment emails once.
     *
     * @return bool
     */
    private function claimNotification($commentId)
    {
        $db  = $this->db;
        $now = time();

        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::NOTIFIED_TABLE))
                ->where($db->quoteName('created') . ' < ' . $db->quote(gmdate('Y-m-d H:i:s', $now - 2 * CommentNotification::MAX_AGE)))
        )->execute();

        try {
            $db->setQuery(
                $db->getQuery(true)
                    ->insert($db->quoteName(self::NOTIFIED_TABLE))
                    ->columns($db->quoteName(array('comment_id', 'created')))
                    ->values($db->quote($commentId) . ', ' . $db->quote(gmdate('Y-m-d H:i:s', $now)))
            )->execute();
        } catch (\RuntimeException $e) {
            // Duplicate key: another delivery of this comment got here first.
            return false;
        }

        return true;
    }

    /**
     * @param  array  $target   The article or K2 item: title and url.
     * @param  array  $payload  The webhook body.
     */
    private function sendNotification(User $author, array $target, array $payload)
    {
        $commenter = isset($payload['commenterName']) && \is_string($payload['commenterName']) && $payload['commenterName'] !== ''
            ? $payload['commenterName']
            : Text::_('PLG_CONTENT_FASTCOMMENTS_EMAIL_SOMEONE');
        $comment   = isset($payload['comment']) && \is_string($payload['comment'])
            ? $payload['comment']
            : strip_tags(isset($payload['commentHTML']) ? (string) $payload['commentHTML'] : '');

        $body = Text::sprintf('PLG_CONTENT_FASTCOMMENTS_EMAIL_BODY', $commenter, $target['title'])
            . "\n\n" . $comment
            . "\n\n" . Text::sprintf('PLG_CONTENT_FASTCOMMENTS_EMAIL_VIEW', $target['url']);

        try {
            $mailer = Factory::getMailer();
            $mailer->addRecipient((string) $author->email, (string) $author->name);
            $mailer->setSubject(Text::sprintf('PLG_CONTENT_FASTCOMMENTS_EMAIL_SUBJECT', $target['title']));
            $mailer->isHtml(false);
            $mailer->setBody($body);
            $sent = $mailer->Send();
            if ($sent !== true) {
                throw new \RuntimeException(\is_object($sent) && method_exists($sent, 'getMessage') ? $sent->getMessage() : 'the mailer refused the message');
            }
        } catch (\Exception $e) {
            Log::add('FastComments: could not email the author of ' . $target['title'] . ': ' . $e->getMessage(), Log::WARNING, 'fastcomments');
        }
    }

    /**
     * Whether the FastComments library is installed.
     *
     * @return bool
     */
    private function ready()
    {
        return class_exists('FastComments\\Library\\Settings');
    }

    /**
     * @return Settings
     */
    private function settings()
    {
        return new Settings($this->params->toArray());
    }

    /**
     * @return PagesApi|null
     */
    private function pagesApi()
    {
        $settings = $this->settings();
        if (!$settings->syncPages()) {
            return null;
        }

        $api = new PagesApi($settings, HttpFactory::getHttp());

        return $api->isConfigured() ? $api : null;
    }

    /**
     * @return bool
     */
    private function canView(Settings $settings)
    {
        return \in_array($settings->accessLevel(), Factory::getUser()->getAuthorisedViewLevels(), false);
    }

    /**
     * @return bool
     */
    private function isSingleArticleView($itemId)
    {
        $input = $this->app->input;

        return $input->getCmd('option') === 'com_content'
            && $input->getCmd('view') === 'article'
            && $input->getInt('id') === (int) $itemId;
    }

    /**
     * The article's canonical, absolute URL, so tracking parameters never become the page URL.
     *
     * @return string
     */
    private function articleUrl($item)
    {
        \JLoader::register('ContentHelperRoute', JPATH_SITE . '/components/com_content/helpers/route.php');
        $slug  = (int) $item->id . (empty($item->alias) ? '' : ':' . $item->alias);
        $route = \ContentHelperRoute::getArticleRoute($slug, isset($item->catid) ? (int) $item->catid : 0, isset($item->language) ? (string) $item->language : '*');

        return SiteUrl::route($route);
    }

    /**
     * @return array<string, mixed>
     */
    private function attribs($item)
    {
        $attribs = isset($item->attribs) ? $item->attribs : '';
        if ($attribs instanceof Registry) {
            return $attribs->toArray();
        }
        if (\is_array($attribs)) {
            return $attribs;
        }

        return \is_string($attribs) && $attribs !== '' ? (new Registry($attribs))->toArray() : array();
    }
}
