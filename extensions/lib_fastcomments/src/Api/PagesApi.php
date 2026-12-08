<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Api;

\defined('_JEXEC') or die;

use FastComments\Library\Settings;

/**
 * Client for the FastComments Pages API, used to keep page titles and URLs in sync.
 *
 * Every method throws PagesApiException when the API cannot be reached or
 * answers with an unexpected status.
 */
final class PagesApi
{
    const TIMEOUT = 10;

    /**
     * @var Settings
     */
    private $settings;

    /**
     * @var \Joomla\CMS\Http\Http  Anything with Joomla's get, patch and delete methods.
     */
    private $http;

    public function __construct(Settings $settings, $http)
    {
        $this->settings = $settings;
        $this->http     = $http;
    }

    /**
     * @return bool
     */
    public function isConfigured()
    {
        return $this->settings->tenantId() !== '' && $this->settings->apiSecret() !== '';
    }

    /**
     * @return array<string, mixed>|null  The page, or null when FastComments has none for this identifier.
     */
    public function getPageByUrlId($urlId)
    {
        $path     = '/api/v1/pages/by-url-id';
        $response = $this->send('GET', $path, array('urlId' => (string) $urlId));
        $status   = (int) $response->code;

        if ($status === 404) {
            return null;
        }
        if ($status !== 200) {
            throw PagesApiException::fromStatus('GET', $path, $status);
        }

        $data = json_decode((string) $response->body, true);
        if (!\is_array($data)) {
            throw new PagesApiException(sprintf('FastComments API GET %s returned a non-JSON body.', $path));
        }

        if (isset($data['page']) && \is_array($data['page']) && !empty($data['page']['id'])) {
            return $data['page'];
        }

        return null;
    }

    /**
     * @param  array<string, string>  $data  title and url.
     */
    public function updatePage($pageId, array $data)
    {
        $path     = '/api/v1/pages/' . rawurlencode($pageId);
        $response = $this->send('PATCH', $path, array(), json_encode($data, JSON_UNESCAPED_SLASHES));
        if ((int) $response->code !== 200) {
            throw PagesApiException::fromStatus('PATCH', $path, (int) $response->code);
        }
    }

    public function deletePage($pageId)
    {
        $path     = '/api/v1/pages/' . rawurlencode($pageId);
        $response = $this->send('DELETE', $path);
        if ((int) $response->code !== 200) {
            throw PagesApiException::fromStatus('DELETE', $path, (int) $response->code);
        }
    }

    /**
     * The API secret travels in a header, so it never appears in a URL or a logged error.
     *
     * @param  array<string, string>  $query
     *
     * @return object  A response with code and body.
     */
    private function send($method, $path, array $query = array(), $json = null)
    {
        if (!$this->isConfigured()) {
            throw new PagesApiException('The FastComments Tenant ID and API Secret must be set before calling the API.');
        }

        $url     = $this->settings->siteUrl() . $path . '?' . http_build_query(array('tenantId' => $this->settings->tenantId()) + $query, '', '&', PHP_QUERY_RFC3986);
        $headers = array('x-api-key' => $this->settings->apiSecret(), 'Accept' => 'application/json');

        try {
            switch ($method) {
                case 'GET':
                    return $this->http->get($url, $headers, self::TIMEOUT);
                case 'PATCH':
                    return $this->http->patch($url, (string) $json, $headers + array('Content-Type' => 'application/json'), self::TIMEOUT);
                case 'DELETE':
                    return $this->http->delete($url, $headers, self::TIMEOUT);
            }
        } catch (\Exception $e) {
            throw new PagesApiException(sprintf('FastComments API %s %s failed: %s', $method, $path, $e->getMessage()), 0, $e);
        }

        throw new \InvalidArgumentException('Unsupported method ' . $method);
    }
}
