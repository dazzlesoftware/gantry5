<?php
declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped,Internal.LineEndings.Mixed

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Twig;

use Genesis\Component\Content\Document\HtmlDocument;
use Genesis\Component\Genesis\GenesisTrait;
use Genesis\Component\Remote\Response;
use Genesis\Component\Translator\TranslatorInterface;
use Genesis\Component\Twig\TokenParser\TokenParserPageblock;
use Genesis\Component\Twig\TokenParser\TokenParserAssets;
use Genesis\Component\Twig\TokenParser\TokenParserScripts;
use Genesis\Component\Twig\TokenParser\TokenParserStyles;
use Genesis\Component\Twig\TokenParser\TokenParserTryCatch;
use Genesis\Component\Twig\TokenParser\TokenParserMarkdown;
use Genesis\Component\Twig\TokenParser\TokenParserSwitch;
use Genesis\Component\Twig\TokenParser\TokenParserThrow;
use Genesis\Framework\Document;
use Genesis\Framework\Genesis;
use Genesis\Framework\Markdown\Parsedown;
use Genesis\Framework\Markdown\ParsedownExtra;
use Genesis\Framework\ParticleStyles;
use Genesis\Framework\Platform;
use Genesis\Framework\Request;
use DazzleSoftware\Toolbox\ArrayTraits\NestedArrayAccess;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Class TwigExtension
 * @package Genesis\Component\Twig
 */
class TwigExtension extends AbstractExtension implements GlobalsInterface
{
    use GenesisTrait;

    /**
     * Register some standard globals
     *
     * @return array
     */
    public function getGlobals(): array
    {
        return [
            'genesis' => static::genesis(),
            'Genesis' => static::genesis(),
        ];
    }

    /**
     * Return a list of all filters.
     *
     * @return array
     */
    public function getFilters(): array
    {
        $filters = [
            new TwigFilter('html', [$this, 'htmlFilter']),
            new TwigFilter('url', [$this, 'urlFunc']),
            new TwigFilter('trans_key', [$this, 'transKeyFilter']),
            new TwigFilter('substr', 'substr'),
            new TwigFilter('trans', [$this, 'transFilter']),
            new TwigFilter('repeat', [$this, 'repeatFilter']),
            new TwigFilter('values', [$this, 'valuesFilter']),
            new TwigFilter('base64', 'base64_encode'),
            new TwigFilter('imagesize', [$this, 'imageSize'], ['is_safe' => ['html']]),
            new TwigFilter('truncate_text', [$this, 'truncateText']),
            new TwigFilter('attribute_array', [$this, 'attributeArrayFilter'], ['is_safe' => ['html']]),
        ];

        //if (1 || GENESIS_PLATFORM !== 'grav') {
        $filters = array_merge($filters, [
            new TwigFilter('fieldName', [$this, 'fieldNameFilter']),
            new TwigFilter('json_decode', [$this, 'jsonDecodeFilter']),
            new TwigFilter('truncate_html', [$this, 'truncateHtml']),
            new TwigFilter('markdown', [$this, 'markdownFunction'], ['is_safe' => ['html']]),
            new TwigFilter('nicetime', [$this, 'nicetimeFilter']),

            // Casting values
            new TwigFilter('string', [$this, 'stringFilter']),
            new TwigFilter('int', [$this, 'intFilter'], ['is_safe' => ['all']]),
            new TwigFilter('bool', [$this, 'boolFilter']),
            new TwigFilter('float', [$this, 'floatFilter'], ['is_safe' => ['all']]),
            new TwigFilter('array', [$this, 'arrayFilter']),

            // Values printed into <script>, <style>, style="..." and on*="..." (see the methods).
            new TwigFilter('css_value', [$this, 'cssValueFilter']),
            new TwigFilter('css_url', [$this, 'cssUrlFilter']),
            new TwigFilter('js_value', [$this, 'jsValueFilter'], ['is_safe' => ['html', 'js']]),
        ]);
        //}

        return $filters;
    }

    /**
     * Return a list of all functions.
     *
     * @return array
     */
    public function getFunctions(): array
    {
        $functions = [
            new TwigFunction('nested', [$this, 'nestedFunc']),
            new TwigFunction('parse_assets', [$this, 'parseAssetsFunc']),
            new TwigFunction('colorContrast', [$this, 'colorContrastFunc']),
            new TwigFunction('particle_styles', [$this, 'particleStylesFunc']),
            new TwigFunction('get_cookie', [$this, 'getCookie']),
            new TwigFunction('preg_match', [$this, 'pregMatch']),
            new TwigFunction('imagesize', [$this, 'imageSize'], ['is_safe' => ['html']]),
            new TwigFunction('is_selected', [$this, 'is_selectedFunc']),
            new TwigFunction('url', [$this, 'urlFunc']),
            new TwigFunction('instagram_feed', [$this, 'instagramFeed']),
        ];

        if (GENESIS_PLATFORM === 'grav') {
            $functions[] = new TwigFunction('taxonomy_categories', [$this, 'taxonomyCategories']);
        }

//        if (1 || GENESIS_PLATFORM !== 'grav') {
        $functions = array_merge($functions, [
            new TwigFunction('array', [$this, 'arrayFilter']),
            new TwigFunction('json_decode', [$this, 'jsonDecodeFilter']),
            new TwigFunction('preg_split', [$this, 'pregSplit']),

        ]);
//        }

        return $functions;
    }

    /**
     * Load a professional Instagram account feed through Meta Business Discovery.
     *
     * The access token is used only by PHP and is never returned to Twig.
     *
     * @param array $settings
     * @return array
     */
    public function instagramFeed(array $settings = []): array
    {
        $username = ltrim(trim((string) ($settings['username'] ?? '')), '@');
        $accountId = trim((string) ($settings['account_id'] ?? ''));
        $accessToken = trim((string) ($settings['access_token'] ?? ''));
        $apiVersion = trim((string) ($settings['api_version'] ?? 'v23.0'));
        $limit = max(1, min(100, (int) ($settings['limit'] ?? 12)));
        $cacheLifetime = max(60, min(86400, (int) ($settings['cache_lifetime'] ?? 3600)));

        $empty = [
            'success' => false,
            'username' => $username,
            'profile_picture_url' => '',
            'media' => [],
            'error' => '',
        ];

        if (!preg_match('/^[A-Za-z0-9._]+$/', $username)) {
            $empty['error'] = 'Enter a valid Instagram username.';
            return $empty;
        }

        if (!preg_match('/^\d+$/', $accountId) || $accessToken === '') {
            $empty['error'] = 'Instagram feed credentials have not been configured.';
            return $empty;
        }

        if (!preg_match('/^v\d+\.\d+$/', $apiVersion)) {
            $apiVersion = 'v23.0';
        }

        $cacheKey = hash('sha256', implode('|', [$username, $accountId, $accessToken, $apiVersion, $limit]));
        $cacheDirectory = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'genesis-instagram';
        $cacheFile = $cacheDirectory . DIRECTORY_SEPARATOR . $cacheKey . '.json';

        if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < $cacheLifetime) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $mediaFields = 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count';
        $discoveryFields = sprintf(
            'business_discovery.username(%s){username,profile_picture_url,media.limit(%d){%s}}',
            $username,
            $limit,
            $mediaFields
        );
        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s?%s',
            rawurlencode($apiVersion),
            rawurlencode($accountId),
            http_build_query(['fields' => $discoveryFields, 'access_token' => $accessToken], '', '&', PHP_QUERY_RFC3986)
        );

        try {
            $payload = json_decode(Response::get($endpoint), true);
        } catch (\Throwable $exception) {
            $empty['error'] = 'Instagram could not be reached. The cached feed will be used when available.';
            return $empty;
        }

        if (!is_array($payload) || isset($payload['error'])) {
            $message = is_array($payload) ? (string) ($payload['error']['message'] ?? '') : '';
            $empty['error'] = $message !== ''
                ? 'Instagram rejected the feed request: ' . strip_tags($message)
                : 'Instagram returned an invalid feed response.';
            return $empty;
        }

        $discovery = $payload['business_discovery'] ?? [];
        $result = $empty;
        $result['success'] = true;
        $result['username'] = (string) ($discovery['username'] ?? $username);
        $result['profile_picture_url'] = (string) ($discovery['profile_picture_url'] ?? '');

        foreach (($discovery['media']['data'] ?? []) as $media) {
            $type = strtoupper((string) ($media['media_type'] ?? 'IMAGE'));
            $image = $type === 'VIDEO'
                ? (string) ($media['thumbnail_url'] ?? '')
                : (string) ($media['media_url'] ?? '');

            if ($image === '') {
                continue;
            }

            $result['media'][] = [
                'id' => (string) ($media['id'] ?? ''),
                'caption' => (string) ($media['caption'] ?? ''),
                'media_type' => $type,
                'image_url' => $image,
                'media_url' => (string) ($media['media_url'] ?? $image),
                'permalink' => (string) ($media['permalink'] ?? ''),
                'timestamp' => (string) ($media['timestamp'] ?? ''),
                'likes' => max(0, (int) ($media['like_count'] ?? 0)),
                'comments' => max(0, (int) ($media['comments_count'] ?? 0)),
            ];
        }

        if (!is_dir($cacheDirectory)) {
            @mkdir($cacheDirectory, 0700, true);
        }
        if (is_dir($cacheDirectory) && is_writable($cacheDirectory)) {
            @file_put_contents($cacheFile, json_encode($result), LOCK_EX);
        }

        return $result;
    }

    /**
     * @return array
     */
    public function getTokenParsers(): array
    {
        return [
            new TokenParserPageblock(),
            new TokenParserAssets(),
            new TokenParserScripts(),
            new TokenParserStyles(),
            new TokenParserThrow(),
            new TokenParserTryCatch(),
            new TokenParserMarkdown(),
            new TokenParserSwitch()
        ];
    }

    /**
     * Filters field name by changing dot notation into array notation.
     *
     * @param  string  $str
     * @return string
     */
    public function fieldNameFilter(?string $str): string
    {
        // Empty optional values arrive as null from templates.
        $path = explode('.', (string) $str);

        return array_shift($path) . ($path ? '[' . implode('][', $path) . ']' : '');
    }

    /**
     * Translate by using key, default on original string.
     *
     * @param string $str
     * @return string
     */
    public function transKeyFilter(?string $str): string
    {
        $str = (string) $str;
        $params = \func_get_args();
        array_shift($params);

        $key = preg_replace('|[^A-Z0-9]+|', '_', strtoupper(implode('_', $params)));

        $translation = $this->transFilter($key);

        return $translation === $key ? $str : $translation;
    }

    /**
     * Translate string.
     *
     * @param  string  $str
     * @return string
     */
    public function transFilter(?string $str, mixed ...$arguments): string
    {
        if ($str === null || $str === '') {
            return '';
        }

        // Not cached in a static variable: it would keep the translator (and its language)
        // of the container from before Genesis::restart().
        /** @var TranslatorInterface $translator */
        $translator = self::genesis()['translator'];

        return $translator->translate($str, ...$arguments);
    }

    /**
     * Repeat string x times.
     *
     * @param  string  $str
     * @param  int  $count
     * @return string
     */
    public function repeatFilter(string $str, int $count): string
    {
        return str_repeat($str, max(0, (int) $count));
    }


    /**
     * Decodes string from JSON.
     *
     * @param  string  $str
     * @param  bool  $assoc
     * @param int $depth
     * @param int $options
     * @return array
     */
    public function jsonDecodeFilter(?string $str, bool $assoc = false, int $depth = 512, int $options = 0): mixed
    {
        return json_decode(html_entity_decode($str ?? ''), $assoc, $depth, $options);
    }

    /**
     * @param mixed $src
     * @param bool $attrib
     * @param bool $remote
     * @return array|string
     */
    public function imageSize(mixed $src, bool $attrib = true, bool $remote = false): array|string
    {
        // TODO: need to better handle absolute and relative paths
        //$url = Genesis::instance()['document']->url(trim((string) $src), false, false);
        $width = $height = null;
        $sizes = ['width' => $width, 'height' => $height];
        $attr = '';

        // Optional images (empty fields) arrive as null: no size.
        if (!\is_string($src) || $src === '') {
            return $attrib ? $attr : $sizes;
        }

        if ($remote || @is_file($src)) {
            try {
                list($width, $height,, $attr) = @getimagesize($src);
            } catch (\Exception $e) {}

            $sizes['width'] = $width;
            $sizes['height'] = $height;
        }

        return $attrib ? $attr : $sizes;
    }

    /**
     * Reindexes values in array.
     *
     * @param array $array
     * @return array
     */
    public function valuesFilter(array $array): array
    {
        return array_values($array);
    }

    /**
     * Casts input to string.
     *
     * @param mixed $input
     * @return string
     */
    public function stringFilter(mixed $input): string
    {
        return (string) $input;
    }


    /**
     * Casts input to int.
     *
     * @param mixed $input
     * @return int
     */
    public function intFilter(mixed $input): int
    {
        return (int) $input;
    }

    /**
     * Casts input to bool.
     *
     * @param mixed $input
     * @return bool
     */
    public function boolFilter(mixed $input): bool
    {
        return (bool) $input;
    }

    /**
     * Casts input to float.
     *
     * @param mixed $input
     * @return float
     */
    public function floatFilter(mixed $input): float
    {
        return (float) $input;
    }

    /**
     * A CSS value (a colour, a length, a number, a keyword, a gradient, calc(), var() or a
     * font list with quoted names) for <style> or a style attribute: returned as it is when it
     * only has the characters such values need, an empty string otherwise.
     *
     * HTML escaping does not stop a value from ending the declaration or the rule
     * ("red;background:url(...)", "}body{...}"), and |e('css') breaks normal values (#fff).
     * Rejected: ; { } < > \ : @ & = and other punctuation, comments, url(), expression().
     * Quotes only around a name ("Open Sans", 'Segoe UI'): the quoted text has letters, digits,
     * spaces and - _ . , ! + # % only, so it cannot end the string, escape a character or hold
     * a function. The value is still escaped for its HTML context (a quote in an attribute).
     * Use css_url for URLs.
     *
     * @param mixed $input
     * @return string
     */
    public function cssValueFilter(mixed $input): string
    {
        if (!is_scalar($input) && !$input instanceof \Stringable) {
            return '';
        }

        $value = (string) $input;
        // Quoted names are checked as one character each: an unpaired quote is rejected below.
        $unquoted = preg_replace('/"[\p{L}\p{N} \-_.,!+#%]*"|\'[\p{L}\p{N} \-_.,!+#%]*\'/u', '_', $value);
        if ($unquoted === null
            || !preg_match('/^[\p{L}\p{N} \t#%.,+\-\/*()!_]*$/u', $unquoted)
            || preg_match('#/\*|\*/|\b(?:url|expression|image|image-set|element|src|attr)\s*\(#i', $value)
        ) {
            return '';
        }

        return $value;
    }

    /**
     * A URL for CSS url(), quoted or not: characters that end the URL, the string or the
     * element (quotes, parentheses, backslash, whitespace, control characters, < > { }) are
     * percent-encoded. Normal URLs are returned unchanged.
     *
     * @param mixed $input
     * @return string
     */
    public function cssUrlFilter(mixed $input): string
    {
        if (!is_scalar($input) && !$input instanceof \Stringable) {
            return '';
        }

        return (string) preg_replace_callback(
            '/[\x00-\x20"\'()\\\\<>{}\x7f]/',
            static fn (array $match): string => sprintf('%%%02X', ord($match[0])),
            (string) $input
        );
    }

    /**
     * A value printed into JavaScript as a literal (not inside quotes): booleans, numbers and
     * numeric strings as they are, "true", "false" and "null" as they are, anything else as a
     * quoted JSON string (arrays as JSON). The output has no < > & ' characters and no " other
     * than the delimiters of strings: it is not escaped again inside <script>; inside an
     * on*="..." attribute, escape it for the attribute (|js_value|e('html_attr')).
     *
     * @param mixed $input
     * @return string
     */
    public function jsValueFilter(mixed $input): string
    {
        if ($input === null) {
            return 'null';
        }
        if (is_bool($input)) {
            return $input ? 'true' : 'false';
        }
        if (is_int($input) || (is_float($input) && is_finite($input))) {
            return (string) $input;
        }
        if (is_string($input) || $input instanceof \Stringable) {
            $input = (string) $input;
            $trimmed = trim($input);
            if (is_numeric($trimmed) || in_array($trimmed, ['true', 'false', 'null'], true)) {
                return $trimmed;
            }
        }
        if (!is_string($input) && !is_array($input) && !$input instanceof \JsonSerializable) {
            return 'null';
        }

        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;

        return (string) json_encode($input, $flags);
    }

    /**
     * Casts input to array.
     *
     * @param mixed $input
     * @return array
     */
    public function arrayFilter(mixed $input): array
    {
        return (array) $input;
    }

    /**
     * Takes array of attribute keys and values and converts it to properly escaped HTML attributes.
     *
     * @example ['data-id' => 'id', 'data-key' => 'key'] => ' data-id="id" data-key="key"'
     * @example [['data-id' => 'id'], ['data-key' => 'key']] => ' data-id="id" data-key="key"'
     *
     * @param string|array|null $input
     * @return string
     */
    public function attributeArrayFilter(string|array|null $input): string
    {
        if (\is_string($input)) {
            return $input;
        }

        $array = [];
        /**
         * @var string $key
         * @var string|string[] $value
         */
        foreach ((array) $input as $key => $value) {
            if (\is_array($value)) {
                /**
                 * @var string $key2
                 * @var string $value2
                 */
                foreach ($value as $key2 => $value2) {
                    $array[] = HtmlDocument::escape($key2) . '="' . HtmlDocument::escape($value2, 'html_attr') . '"';
                }
            } elseif ($key) {
                $array[] = HtmlDocument::escape($key) . '="' . HtmlDocument::escape($value, 'html_attr') . '"';
            }
        }
        return $array ? ' ' . implode(' ', $array) : '';
    }

    /**
     * @param string $a
     * @param string|array|null $b
     * @return bool
     */
    public function is_selectedFunc(string|int|float|bool|null $a, string|array|null $b): bool
    {
        // Booleans compare as 1 and 0, on both sides.
        $a = \is_bool($a) ? (int) $a : $a;
        $b = (array) $b;
        array_walk(
            $b,
            static function (mixed &$item): void {
                if (\is_bool($item)) {
                    $item = (int) $item;
                }
                $item = (string) $item;
            }
        );

        return \in_array((string) $a, $b, true);
    }

    /**
     * Truncate text by number of characters but can cut off words. Removes html tags.
     *
     * @param  string|null $string
     * @param  mixed       $limit  Max number of characters; empty (an unset particle setting) or 0: no limit.
     *
     * @return string
     */
    public function truncateText(?string $string, mixed $limit = 150): string
    {
        /** @var Platform $platform */
        $platform = Genesis::instance()['platform'];

        return $platform->truncate((string) $string, is_numeric($limit) ? (int) $limit : 0, false);
    }

    /**
     * Truncate text by number of characters but can cut off words.
     *
     * @param  string|null $string
     * @param  mixed       $limit  Max number of characters; empty (an unset particle setting) or 0: no limit.
     *
     * @return string
     */
    public function truncateHtml(?string $string, mixed $limit = 150): string
    {
        /** @var Platform $platform */
        $platform = Genesis::instance()['platform'];

        return $platform->truncate((string) $string, is_numeric($limit) ? (int) $limit : 0, true);
    }

    /**
     * @param string $string
     * @param bool $block  Block or Line processing
     * @param array|null $settings
     * @return string
     */
    public function markdownFunction(string $string, bool $block = true, ?array $settings = null): string
    {
        // Initialize the preferred variant of Parsedown
        if (!empty($settings['extra'])) {
            $parsedown = new ParsedownExtra($settings);
        } else {
            $parsedown = new Parsedown($settings);
        }

        if ($block) {
            $string = $parsedown->text($string);
        } else {
            $string = $parsedown->line($string);
        }

        return $string;
    }

    /**
     * Get value by using dot notation for nested arrays/objects.
     *
     * @example {{ nested(array, 'this.is.my.nested.variable')|json_encode }}
     *
     * @param array|object|null $items Array of items, or null when the source is unavailable.
     * @param string  $name       Dot separated path to the requested value.
     * @param mixed   $default    Default value (or null).
     * @param string  $separator  Separator, defaults to '.'
     * @return mixed  Value.
     */
    public function nestedFunc(array|object|null $items, string $name, mixed $default = null, string $separator = '.'): mixed
    {
        if ($items === null) {
            return $default;
        }

        if (is_callable([$items, 'getNestedProperty'])) {
            return $items->getNestedProperty($name, $default, $separator);
        }
        $path = explode($separator, $name) ?: [];
        $current = $items;
        foreach ($path as $field) {
            if (\is_object($current) && isset($current->{$field})) {
                $current = $current->{$field};
            } elseif (\is_array($current) && isset($current[$field])) {
                $current = $current[$field];
            } else {
                return $default;
            }
        }

        return $current;
    }

    /**
     * Return URL to the resource.
     *
     * @example {{ url('theme://images/logo.png')|default('http://www.placehold.it/150x100/f4f4f4') }}
     *
     * @param  string|null $input  Resource to be located.
     * @param  bool|null $domain   True to include domain name.
     * @param  int $timestamp_age  Append timestamp to files that are less than x seconds old. Defaults to a week.
     *                             Use value <= 0 to disable the feature.
     * @return string|null         Returns url to the resource or null if resource was not found.
     */
    public function urlFunc(?string $input, ?bool $domain = null, ?int $timestamp_age = null): ?string
    {
        $genesis = Genesis::instance();

        /** @var Document $document */
        $document = $genesis['document'];

        return $document::url(trim($input ?? ''), $domain, $timestamp_age);
    }

    /**
     * Filter stream URLs from HTML input.
     *
     * @param  string $str          HTML input to be filtered.
     * @param  bool $domain         True to include domain name.
     * @param  int $timestamp_age   Append timestamp to files that are less than x seconds old. Defaults to a week.
     *                              Use value <= 0 to disable the feature.
     * @return string               Returns modified HTML.
     */
    public function htmlFilter(?string $str, bool $domain = false, ?int $timestamp_age = null): string
    {
        // Empty optional fields (e.g. the HTML of a Custom HTML particle) arrive as null.
        if ($str === null || $str === '') {
            return '';
        }

        $genesis = Genesis::instance();

        /** @var Document $document */
        $document = $genesis['document'];

        return $document::urlFilter($str, $domain, $timestamp_age);
    }

    /**
     * @param \LibXMLError $error
     * @param string $input
     * @throws \RuntimeException
     */
    protected function dealXmlError(\LibXMLError $error, string $input): void
    {
        switch ($error->level) {
            case LIBXML_ERR_WARNING:
                $level = 1;
                $message = "DOM Warning {$error->code}: ";
                break;
            case LIBXML_ERR_ERROR:
                $level = 2;
                $message = "DOM Error {$error->code}: ";
                break;
            case LIBXML_ERR_FATAL:
                $level = 3;
                $message = "Fatal DOM Error {$error->code}: ";
                break;
            default:
                $level = 3;
                $message = "Unknown DOM Error {$error->code}: ";
        }
        $message .= "{$error->message} while parsing:\n{$input}\n";

        if ($level <= 2 && !Genesis::instance()->debug()) {
            return;
        }

        throw new \RuntimeException($message, 500);
    }

    /**
     * Move supported document head elements into platform document object, return all
     * unsupported tags in a string.
     *
     * @param string $input
     * @param string $location
     * @param int $priority
     * @return string
     */
    public function parseAssetsFunc(string $input, string $location = 'head', int $priority = 0): string
    {
        if ($location === 'head') {
            $scope = 'head';
            $html = "<!doctype html>\n<html><head>{$input}</head><body></body></html>";
        } else {
            $scope = 'body';
            $html = "<!doctype html>\n<html><head></head><body>{$input}</body></html>";
        }

        libxml_clear_errors();

        $internal = libxml_use_internal_errors(true);

        $doc = new \DOMDocument();
        // Without a declared encoding libxml reads the HTML as ISO-8859-1 and every non-ASCII
        // character of an inline script or style becomes mojibake. The declaration adds no element.
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        foreach (libxml_get_errors() as $error) {
            $this->dealXmlError($error, $html);
        }

        libxml_clear_errors();

        libxml_use_internal_errors($internal);

        $raw = [];
        /** @var \DomElement $element */
        foreach ($doc->getElementsByTagName($scope)->item(0)->childNodes as $element) {
            if (empty($element->tagName)) {
                continue;
            }
            $result = ['tag' => $element->tagName, 'content' => $element->textContent];
            foreach ($element->attributes as $attribute) {
                $result[$attribute->name] = $attribute->value;
            }

                /** @var Document $document */
            $document = Genesis::instance()['document'];
            $success = $document::addHeaderTag($result, $location, (int) $priority);
            if (!$success) {
                $raw[] = $doc->saveHTML($element);
            }
        }

        return implode("\n", $raw);
    }

    /**
     * The settings of a particle with the Particle Styles of the outline
     * (Genesis\Framework\ParticleStyles::apply()).
     *
     * @param string $particle the particle type
     * @param mixed $values the settings of the particle (defaults joined with its attributes)
     * @param mixed $attributes the attributes stored on the particle
     * @return array
     */
    public function particleStylesFunc(string $particle, mixed $values, mixed $attributes = []): array
    {
        $values = is_array($values) || is_object($values) ? $values : [];
        $attributes = is_array($attributes) || is_object($attributes) ? $attributes : [];

        return ParticleStyles::forConfig(Genesis::instance()['config'])->apply($particle, $values, $attributes);
    }

    /**
     * Whether dark text is more readable than white text on the given colour, for the admin colour picker.
     * Values that are not a hex or rgb()/rgba() colour (empty, a CSS variable, invalid input
     * saved in the configuration) count as dark: the picker shows light text.
     *
     * @param string|null $value
     * @return bool
     */
    public function colorContrastFunc(?string $value): bool
    {
        $value = str_replace(' ', '', (string) $value);
        $opacity = 1;

        if (0 !== strpos($value, 'rgb')) {
            $value = str_replace('#', '', $value);
            if (\strlen($value) === 3) {
                $value = $value[0] . $value[0] . $value[1] . $value[1] . $value[2] . $value[2];
            }
            if (\strlen($value) < 6 || !ctype_xdigit(substr($value, 0, 6))) {
                return false;
            }

            $r = hexdec(substr($value, 0, 2));
            $g = hexdec(substr($value, 2, 2));
            $b = hexdec(substr($value, 4, 2));
        } else {
            if (!preg_match("/(\d+),\s*(\d+),\s*(\d+)(?:,\s*(1\.|0?\.?[0-9]?+))?/uim", $value, $matches)) {
                return false;
            }
            [$r, $g, $b] = [(int) $matches[1], (int) $matches[2], (int) $matches[3]];
            $opacity = isset($matches[4]) ? $matches[4] : 1;
            $opacity = substr((string) $opacity, 0, 1) === '.' ? '0' . $opacity : $opacity;
        }

        // WCAG relative luminance: dark (black) text when it contrasts more than white text, so the
        // better of the two always reaches 4.5:1. Same rule as particles/colorpicker/index.js.
        $channel = static function (float $value): float {
            $value /= 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };
        $luminance = 0.2126 * $channel((float) $r) + 0.7152 * $channel((float) $g) + 0.0722 * $channel((float) $b);
        $dark = ($luminance + 0.05) / 0.05 >= 1.05 / ($luminance + 0.05);

        return $dark || (!$opacity || (float) $opacity < 0.35);
    }

    /**
     * Displays a facebook style 'time ago' formatted date/time.
     *
     * @param string|int $date
     * @param bool $long_strings
     *
     * @return string
     */
    public function nicetimeFilter(string|int $date, bool $long_strings = true): string
    {
        static $lengths = [60, 60, 24, 7, 4.35, 12, 10];
        static $periods_long = [
            'GENESIS_ENGINE_NICETIME_SECOND',
            'GENESIS_ENGINE_NICETIME_MINUTE',
            'GENESIS_ENGINE_NICETIME_HOUR',
            'GENESIS_ENGINE_NICETIME_DAY',
            'GENESIS_ENGINE_NICETIME_WEEK',
            'GENESIS_ENGINE_NICETIME_MONTH',
            'GENESIS_ENGINE_NICETIME_YEAR',
            'GENESIS_ENGINE_NICETIME_DECADE'
        ];
        static $periods_short = [
            'GENESIS_ENGINE_NICETIME_SEC',
            'GENESIS_ENGINE_NICETIME_MIN',
            'GENESIS_ENGINE_NICETIME_HR',
            'GENESIS_ENGINE_NICETIME_DAY',
            'GENESIS_ENGINE_NICETIME_WK',
            'GENESIS_ENGINE_NICETIME_MO',
            'GENESIS_ENGINE_NICETIME_YR',
            'GENESIS_ENGINE_NICETIME_DEC'
        ];

        if (empty($date)) {
            return $this->transFilter('GENESIS_ENGINE_NICETIME_NO_DATE_PROVIDED');
        }

        $periods = $long_strings ? $periods_long : $periods_short;

        $now = time();

        // check if unix timestamp
        if (is_int($date) || (string)(int)$date === (string)$date) {
            $unix_date = (int)$date;
        } else {
            $unix_date = strtotime($date);
        }

        // check validity of date
        if (!$unix_date) {
            return $this->transFilter('GENESIS_ENGINE_NICETIME_BAD_DATE');
        }

        // is it future date or past date
        if ($now > $unix_date) {
            $difference = $now - $unix_date;
            $tense      = $this->transFilter('GENESIS_ENGINE_NICETIME_AGO');

        } else if ($now === $unix_date) {
            $difference = $now - $unix_date;
            $tense      = $this->transFilter('GENESIS_ENGINE_NICETIME_JUST_NOW');

        } else {
            $difference = $unix_date - $now;
            $tense      = $this->transFilter('GENESIS_ENGINE_NICETIME_FROM_NOW');
        }


        for ($j = 0; $difference >= $lengths[$j] && $j < \count($lengths) - 1; $j++) {
            $difference /= $lengths[$j];
        }
        $period = $periods[$j];

        // An integer: round() returns a float, which is never identical to 1 (always plural).
        $difference = (int) round($difference);

        if ($difference !== 1) {
            $period .= '_PLURAL';
        }

        $period = $this->transFilter($period);

        if ($now === $unix_date) {
            return $tense;
        }

        return "{$difference} {$period} {$tense}";
    }

    /**
     * @param string $name
     * @return mixed
     */
    public function getCookie(string $name): mixed
    {
        $genesis = Genesis::instance();

        /** @var Request $request */
        $request = $genesis['request'];

        return $request->cookie[$name];
    }

    /**
     * @param string $pattern
     * @param string $subject
     * @param array $matches
     * @return array|false
     */
    public function pregMatch(string $pattern, string $subject, array &$matches = []): array|false
    {
        preg_match($pattern, $subject, $matches);

        return $matches ?: false;
    }

    /**
     * @param string|array $str
     * @return array
     */
    public function taxonomyCategories(string|array $str): array
    {
        if (!is_array($str)) {
            $taxonomies = explode(' ', $str);
        } else {
            $taxonomies = $str;
        }

        $list = [];
        foreach ($taxonomies as $taxonomy) {
            $list[] = ['@taxonomy.category' => $taxonomy];
        }

        return $list;
    }

    public function pregSplit(string $pattern, string $subject, int $limit = -1): array|false
    {
        return preg_split($pattern, $subject, $limit);
    }
}
