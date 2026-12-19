<?php

namespace Kanboard\Plugin\MarkdownPlus\Helper;

require __DIR__.'/../vendor/autoload.php';

require __DIR__.'/../vendor/joypixels/emoji-toolkit/lib/php/autoload.php';

use Kanboard\Plugin\MarkdownPlus\Helper\CoreMarkdown;
use Kanboard\Helper\TextHelper;
use JoyPixels\Client;
use JoyPixels\RuleSet;
use ParsedownCheckbox;
use ParsedownExtra;


/**
 * Text Helpers
 *
 * @package helper
 * @author  Frederic Guillot
 * @additions Craig Crosby
 */
class MarkdownPlusHelper extends TextHelper
{
    /**
     * HTML escaping
     *
     * @param  string   $value    Value to escape
     * @return string
     */
    public function e($value)
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8', false);
    }

    /**
     * Join with HTML escaping
     *
     * @param  $glue
     * @param  array $list
     * @return string
     */
    public function implode($glue, array $list)
    {
        array_walk($list, function (&$value) { $value = htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8', false); });
        return implode($glue, $list);
    }

    /**
     * Markdown transformation
     *
     * @param  string    $text
     * @param  boolean   $isPublicLink
     * @param  integer   $projectId     project of the text: public task links only to open tasks of this project (Kanboard >= 1.2.59)
     * @return string
     */
    public function markdown($text, $isPublicLink = false, $projectId = 0)
    {
        $emoji = new Client(new Ruleset());
        $parsecheckbox = new CoreMarkdown($this->container, $isPublicLink, $projectId);
        //$parsecheckbox->setMarkupEscaped(MARKDOWN_ESCAPE_HTML);

        $method = $this->configModel->get('unicode_shortcode', '2') == 1
            ? 'shortnameToUnicode'
            : 'toImage';

        $html = $parsecheckbox->text($text);

        // Parsedown wraps both inline and fenced code in <code>, sometimes with a language class.
        $parts = preg_split('~(<code\b[^>]*>.*?</code>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }

        $wordBoundary = $this->configModel->get('emoji_word_boundary', '2') == 1;
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0 && $part !== '') {
                $parts[$index] = $wordBoundary
                    ? $this->emojiOnWordBoundary($part, $emoji, $method)
                    : $emoji->$method($part);
            }
        }

        return implode('', $parts);
    }

    /**
     * Replace :shortnames: only where they stand on a word boundary.
     *
     * JoyPixels matches any :word: pattern, so hex MAC addresses
     * (a0:ab:1b:7e:5a:f3) and file:line:column references get mangled.
     * In oldschool mode an unknown shortname is even replaced by an empty
     * string, silently dropping characters. GitHub applies the same
     * boundary rule.
     *
     * @param  string $html   HTML produced by Parsedown
     * @param  object $emoji  JoyPixels client
     * @param  string $method 'shortnameToUnicode' or 'toImage'
     * @return string
     */
    private function emojiOnWordBoundary($html, $emoji, $method)
    {
        return preg_replace_callback(
            '/(?<![0-9A-Za-z:])(:[0-9a-z_+-]+:)(?![0-9A-Za-z:])/',
            function ($m) use ($emoji, $method) {
                return $emoji->$method($m[1]);
            },
            $html
        );
    }

    /**
     * Escape Markdown text that need to be stored in HTML attribute
     *
     * @access public
     * @param  string $text
     * @return mixed
     */
    public function markdownAttribute($text)
    {
        return htmlentities($this->markdown($text) ?? '', ENT_QUOTES, 'UTF-8');
    }

    /**
     * Format a file size
     *
     * @param  integer  $size        Size in bytes
     * @param  integer  $precision   Precision
     * @return string
     */
    public function bytes($size, $precision = 2)
    {
        if ($size == 0) {
            return 0;
        }

        $base = log($size) / log(1024);
        $suffixes = array('', 'k', 'M', 'G', 'T');

        return round(pow(1024, $base - floor($base)), $precision).$suffixes[(int)floor($base)];
    }

    /**
     * Get the number of bytes from PHP size
     *
     * @param  integer  $val        PHP size (example: 2M)
     * @return integer
     */
    public function phpToBytes($val)
    {
        $size = (int) substr($val, 0, -1);
        $last = strtolower(substr($val, -1));

        switch ($last) {
            case 'g':
                $size *= 1024;
            case 'm':
                $size *= 1024;
            case 'k':
                $size *= 1024;
        }

        return $size;
    }

    /**
     * Return true if needle is contained in the haystack
     *
     * @param  string   $haystack   Haystack
     * @param  string   $needle     Needle
     * @return boolean
     */
    public function contains($haystack, $needle)
    {
        return strpos($haystack, $needle) !== false;
    }

    /**
     * Return a value from a dictionary
     *
     * @param  mixed   $id              Key
     * @param  array   $listing         Dictionary
     * @param  string  $default_value   Value displayed when the key doesn't exists
     * @return string
     */
    public function in($id, array $listing, $default_value = '?')
    {
        if (isset($listing[$id])) {
            return $this->helper->text->e($listing[$id]);
        }

        return $default_value;
    }
}
