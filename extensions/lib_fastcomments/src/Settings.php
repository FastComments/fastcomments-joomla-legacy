<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

/**
 * The FastComments plugin settings, with defaults applied.
 *
 * Built from the content plugin's params so the K2 plugin and the modules share
 * one Tenant ID, region and SSO setup with it.
 */
final class Settings
{
    const REGION_US = 'us';
    const REGION_EU = 'eu';
    const REGION_CUSTOM = 'custom';

    const SSO_SECURE = 'secure';
    const SSO_SIMPLE = 'simple';
    const SSO_NONE = 'none';

    /**
     * K2 threads named by the bare item id, as the Disqus and JComments K2 plugins name them.
     */
    const K2_IDENTIFIER_ID = 'id';

    /**
     * K2 threads named k2-item-<id>.
     */
    const K2_IDENTIFIER_PREFIXED = 'prefixed';

    private static $regionUrls = array(
        self::REGION_US => array('cdn' => 'https://cdn.fastcomments.com', 'site' => 'https://fastcomments.com'),
        self::REGION_EU => array('cdn' => 'https://cdn-eu.fastcomments.com', 'site' => 'https://eu.fastcomments.com'),
    );

    /**
     * @var array<string, mixed>
     */
    private $params;

    /**
     * @param  array<string, mixed>  $params  Raw plugin params.
     */
    public function __construct(array $params)
    {
        $this->params = $params;
    }

    /**
     * A copy that uses another Tenant ID, for a module with its own.
     *
     * @return self
     */
    public function withTenantId($tenantId)
    {
        $tenantId = trim((string) $tenantId);
        if ($tenantId === '') {
            return $this;
        }

        return new self(array('tenant_id' => $tenantId) + $this->params);
    }

    /**
     * @return string
     */
    public function tenantId()
    {
        return $this->string('tenant_id');
    }

    /**
     * @return string
     */
    public function apiSecret()
    {
        return $this->string('api_secret');
    }

    /**
     * @return string
     */
    public function region()
    {
        $region = $this->string('region');

        return \in_array($region, array(self::REGION_US, self::REGION_EU, self::REGION_CUSTOM), true) ? $region : self::REGION_US;
    }

    /**
     * @return string
     */
    public function cdnUrl()
    {
        return $this->regionUrl('cdn', 'cdn_url');
    }

    /**
     * @return string
     */
    public function siteUrl()
    {
        return $this->regionUrl('site', 'site_url');
    }

    /**
     * The SSO mode in effect. Secure SSO without an API Secret cannot sign anyone
     * in, and the widget would ask every visitor to log in instead of showing the
     * comment form, so it counts as none.
     *
     * @return string
     */
    public function ssoMode()
    {
        $mode = $this->string('sso_mode');
        if (!\in_array($mode, array(self::SSO_SECURE, self::SSO_SIMPLE, self::SSO_NONE), true)) {
            return self::SSO_NONE;
        }

        return $mode === self::SSO_SECURE && $this->apiSecret() === '' ? self::SSO_NONE : $mode;
    }

    /**
     * Which Joomla user field becomes the commenter's display name: name or username.
     *
     * @return string
     */
    public function ssoDisplayName()
    {
        return $this->string('sso_display_name') === 'username' ? 'username' : 'name';
    }

    /**
     * @return bool
     */
    public function gravatarEnabled()
    {
        return $this->bool('sso_gravatar', true);
    }

    /**
     * @return string
     */
    public function commentStyle()
    {
        $style = $this->string('comment_style');

        return \in_array($style, Widget\Styles::articleStyles(), true) ? $style : Widget\Styles::COMMENTS;
    }

    /**
     * @return bool
     */
    public function showCounts()
    {
        return $this->bool('show_counts', false);
    }

    /**
     * The view access level a visitor needs to see the widget.
     *
     * @return int
     */
    public function accessLevel()
    {
        $level = isset($this->params['access']) ? (int) $this->params['access'] : 1;

        return $level > 0 ? $level : 1;
    }

    /**
     * all, include or exclude.
     *
     * @return string
     */
    public function categoryMode()
    {
        $mode = $this->string('category_mode');

        return \in_array($mode, array('include', 'exclude'), true) ? $mode : 'all';
    }

    /**
     * @return int[]
     */
    public function categories()
    {
        $ids = isset($this->params['categories']) ? $this->params['categories'] : array();
        if (!\is_array($ids)) {
            $ids = $ids === '' || $ids === null ? array() : array($ids);
        }

        return array_values(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        }));
    }

    /**
     * How K2 item threads are named: id or prefixed.
     *
     * @return string
     */
    public function k2Identifier()
    {
        return $this->string('k2_identifier') === self::K2_IDENTIFIER_PREFIXED ? self::K2_IDENTIFIER_PREFIXED : self::K2_IDENTIFIER_ID;
    }

    /**
     * @return bool
     */
    public function syncPages()
    {
        return $this->bool('sync_pages', true);
    }

    /**
     * @return bool
     */
    public function emailNotifications()
    {
        return $this->bool('email_notifications', false);
    }

    private function regionUrl($kind, $customKey)
    {
        $region = $this->region();
        if ($region === self::REGION_CUSTOM) {
            $custom = rtrim($this->string($customKey), '/');
            if (preg_match('#^https?://#i', $custom)) {
                return $custom;
            }
            $region = self::REGION_US;
        }

        return self::$regionUrls[$region][$kind];
    }

    private function string($key)
    {
        $value = isset($this->params[$key]) ? $this->params[$key] : '';

        return \is_scalar($value) ? trim((string) $value) : '';
    }

    private function bool($key, $default)
    {
        if (!\array_key_exists($key, $this->params) || $this->params[$key] === '' || $this->params[$key] === null) {
            return $default;
        }

        return (bool) (int) $this->params[$key];
    }
}
