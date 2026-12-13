<?php

declare(strict_types=1);

namespace DivingOS\Core\Support;

use League\CommonMark\CommonMarkConverter;

/**
 * Journal entries (brief §13 "Rich text") are stored as Markdown source, no
 * WYSIWYG editor — this renders to HTML on display. Configured to strip
 * any raw HTML typed into the body and disallow unsafe link schemes, so
 * entry content can never inject a stored XSS payload.
 */
final class Markdown
{
    private static ?CommonMarkConverter $converter = null;

    public static function toHtml(?string $markdown): string
    {
        if ($markdown === null || trim($markdown) === '') {
            return '';
        }

        if (self::$converter === null) {
            self::$converter = new CommonMarkConverter([
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
            ]);
        }

        return (string) self::$converter->convert($markdown);
    }
}
