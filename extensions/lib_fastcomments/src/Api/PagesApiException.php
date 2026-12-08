<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Api;

\defined('_JEXEC') or die;

final class PagesApiException extends \RuntimeException
{
    /**
     * @return self
     */
    public static function fromStatus($method, $path, $status)
    {
        return new self(sprintf('FastComments API %s %s answered with status %d.', $method, $path, $status));
    }
}
