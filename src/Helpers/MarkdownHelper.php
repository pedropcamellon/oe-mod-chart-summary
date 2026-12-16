<?php

/**
 * Simple Markdown to HTML converter
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Helpers;

use League\CommonMark\CommonMarkConverter;

class MarkdownHelper
{
    private static ?CommonMarkConverter $converter = null;

    /**
     * Convert untrusted Markdown to HTML without allowing raw HTML or unsafe links.
     *
     * @param string $markdown Markdown text
     * @return string HTML output
     */
    public static function toHtml(string $markdown): string
    {
        if (self::$converter === null) {
            self::$converter = new CommonMarkConverter([
                'html_input' => 'strip',
                'allow_unsafe_links' => false
            ]);
        }

        // Legacy summaries may contain stored HTML; keep their text while dropping the tags.
        $markdown = strip_tags($markdown);

        return self::$converter->convert($markdown)->getContent();
    }
}
