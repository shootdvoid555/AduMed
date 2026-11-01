<?php

namespace App\Notifications\Concerns;

use Illuminate\Support\HtmlString;

trait EscapesMarkdown
{
    /**
     * Characters CommonMark can read as syntax anywhere in a line.
     */
    private const MARKDOWN_ANYWHERE = ['\\', '`', '*', '_', '[', ']', '!', '~'];

    /**
     * A mail line or greeting built from trusted Markdown with user values
     * dropped into its %s / %d placeholders, e.g.
     * markdownLine('**Note from the clinic:** %s', $remark).
     *
     * Returned as HtmlString so Blade does not escape the already-escaped
     * values a second time.
     */
    protected function markdownLine(string $format, string|int|float|null ...$values): HtmlString
    {
        return new HtmlString(sprintf(e($format), ...array_map($this->escapeMarkdown(...), $values)));
    }

    /**
     * Make a user-entered value render as literal text in both parts of a
     * Markdown mail. Returns HTML, so only use it through markdownLine().
     *
     * CommonMark reads Markdown even after HTML is escaped, so a name or
     * remark could add links, images or formatting to an official clinic
     * email. Syntax characters are written as numeric character references:
     * CommonMark shows those as the plain character and never as syntax, and
     * the plain-text part (which Laravel only entity-decodes) gets the
     * original character back. Backslash escapes would leak into that part.
     * Line breaks are collapsed so the value cannot start a new block.
     */
    protected function escapeMarkdown(string|int|float|null $value): string
    {
        $value = e(trim(preg_replace('/\s+/u', ' ', (string) $value)));

        $value = strtr($value, array_combine(
            self::MARKDOWN_ANYWHERE,
            array_map(fn ($c) => '&#'.ord($c).';', self::MARKDOWN_ANYWHERE),
        ));

        // Characters that only start a block at the beginning of a line. The
        // value can land there (e.g. right after an outbreak area's "- ").
        $value = preg_replace_callback('/^[#+=-]/', fn ($m) => '&#'.ord($m[0]).';', $value);

        return preg_replace_callback('/^(\d+)([.)])/', fn ($m) => $m[1].'&#'.ord($m[2]).';', $value);
    }
}
