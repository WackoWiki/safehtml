<?php
/**
 * SafeHTML Parser
 *
 * PHP version 8.4
 *
 * @category	HTML
 * @package		SafeHTML
 * @author		Roman Ivanov <thingol@mail.ru>
 * @author		Miguel Vazquez Gocobachi <demrit@mx.gnu.org>
 * @copyright	2004-2026 Roman Ivanov, Miguel Vazquez Gocobachi, WackoWiki Team
 * @license		http://www.debian.org/misc/bsd.license  BSD License (3 Clause)
 * @version		1.4.1
 * @link		https://wackowiki.org/doc/Dev/Projects/SafeHTML
 */

declare(strict_types=1);

namespace SafeHTML;

use HTMLSax3\HTMLSax3;

/**
 * HTML_Safe Parser
 *
 * This parser strips down all potentially dangerous content within HTML:
 * <ul>
 * <li>opening tag without its closing tag</li>
 * <li>closing tag without its opening tag</li>
 * <li>any of these tags: "base", "basefont", "head", "html", "body", "applet",
 * "object", "iframe", "frame", "frameset", "script", "layer", "ilayer", "embed",
 * "bgsound", "link", "meta", "style", "title", "blink", "xml" etc.</li>
 * <li>any of these attributes: on*, data*, dynsrc</li>
 * <li>javascript:/vbscript:/about: etc. protocols</li>
 * <li>expression/behavior etc. in styles</li>
 * <li>any other active content</li>
 * </ul>
 * It also tries to convert code to XHTML valid, but htmltidy is far better
 * solution for this task.
 *
 * <b>Example:</b>
 * <pre>
 * $parser = new SafeHTML();
 * $result = $parser->parse($doc);
 * </pre>
 */
class SafeHTML
{
	/**
	 * Storage for resulting HTML output
	 */
	protected string $xhtml = '';

	/**
	 * Array of counters for each tag
	 *
	 * @var array<string, int>
	 */
	protected array $counter = [];

	/**
	 * Stack of unclosed tags
	 *
	 * @var list<string>
	 */
	protected array $stack = [];

	/**
	 * Array of counters for tags that must be deleted with all content
	 *
	 * @var array<string, int>
	 */
	protected array $dc_counter = [];

	/**
	 * Stack of unclosed tags that must be deleted with all content
	 *
	 * @var list<string>
	 */
	protected array $dc_stack = [];

	/**
	 * Stores level of list (ol/ul) nesting
	 */
	protected int $list_scope = 0;

	/**
	 * Stack of unclosed list tags
	 *
	 * @var list<int>
	 */
	protected array $li_stack = [];

	/**
	 * Array of prepared regular expressions for protocols (schemas) matching
	 *
	 * @var list<string>
	 */
	protected array $proto_regexps = [];

	/**
	 * Array of prepared regular expressions for CSS matching
	 *
	 * @var list<string>
	 */
	protected array $css_regexps = [];

	/**
	 * Allowed tags
	 *
	 * @var list<string>
	 */
	protected array $allow_tags = [];

	/**
	 * List of single tags ("<tag>")
	 *
	 * @var list<string>
	 */
	public array $singleTags = ['area', 'br', 'img', 'input', 'hr', 'wbr'];

	/**
	 * List of dangerous tags (such tags will be deleted)
	 *
	 * @var list<string>
	 */
	public array $deleteTags = [
		'applet', 'base',   'basefont', 'bgsound', 'blink',  'body',
		'embed',  'frame',  'frameset', 'head',    'html',   'ilayer',
		'iframe', 'layer',  'link',     'meta',    'object', 'style',
		'title',  'script',
	];

	/**
	 * List of dangerous tags (such tags will be deleted, and all content
	 * inside this tags will be also removed)
	 *
	 * @var list<string>
	 */
	public array $deleteTagsContent = ['script', 'style', 'title', 'xml'];

	/**
	 * Type of protocols filtering
	 */
	public ProtocolFilterMode $protocolFiltering = ProtocolFilterMode::WHITELIST;

	/**
	 * List of "dangerous" protocols (used for blacklist-filtering)
	 *
	 * @var list<string>
	 */
	public array $blackProtocols = [
		'about',   'chrome',     'data',       'disk',     'hcp',
		'help',    'javascript', 'livescript', 'lynxcgi',  'lynxexec',
		'ms-help', 'ms-its',     'mhtml',      'mocha',    'opera',
		'res',     'resource',   'shell',      'vbscript', 'view-source',
		'vnd.ms.radio',          'wysiwyg',
	];

	/**
	 * List of "safe" protocols (used for whitelist-filtering)
	 *
	 * @var list<string>
	 */
	public array $whiteProtocols = [
		'ed2k',   'file', 'ftp',  'gopher', 'http',   'https',
		'irc',    'mailto', 'news', 'nntp', 'telnet', 'webcal',
		'xmpp',   'callto',
	];

	/**
	 * List of attributes that can contain protocols
	 *
	 * @var list<string>
	 */
	public array $protocolAttributes = [
		'action', 'background', 'codebase', 'dynsrc', 'href', 'lowsrc', 'src',
	];

	/**
	 * List of dangerous CSS keywords
	 *
	 * Whole style="" attribute will be removed, if parser will find one of
	 * these keywords
	 *
	 * @var list<string>
	 */
	public array $cssKeywords = [
		'absolute', 'behavior',       'behaviour',   'content', 'expression',
		'fixed',    'include-source', 'moz-binding',
	];

	/**
	 * List of tags that can have no "closing tag"
	 *
	 * @deprecated XHTML does not allow such tags.
	 *
	 * Note: in PHP, the #[Deprecated] attribute cannot be applied to
	 * properties (only classes, functions, methods, and constants), so the
	 * deprecation marker is kept in the PHPDoc block only.
	 *
	 * @see https://wiki.php.net/rfc/deprecated_attribute
	 *
	 * @var list<string>
	 */
	public array $noClose = [];

	/**
	 * List of block-level tags that terminates paragraph
	 *
	 * Paragraph will be closed when this tags opened
	 *
	 * @var list<string>
	 */
	public array $closeParagraph = [
		'address',	'article',	'aside',		'blockquote',	'details',	'div',
		'dl',		'fieldset',	'figcaption',	'figure',		'footer',	'form',
		'h1',		'h2',		'h3',			'h4',			'h5',		'h6',
		'header',	'hgroup',	'hr',			'main',			'menu',		'nav',
		'ol',		'p',		'pre',			'section',		'table',	'ul',
	];

	/**
	 * List of table tags, all table tags outside a table will be removed
	 *
	 * @var list<string>
	 */
	public array $tableTags = [
		'caption', 'col', 'colgroup', 'tbody', 'td', 'tfoot', 'th',
		'thead',   'tr',
	];

	/**
	 * List of list tags
	 *
	 * @var list<string>
	 */
	public array $listTags = ['menu', 'ol', 'ul', 'dl'];

	/**
	 * List of dangerous attributes
	 *
	 * @var list<string>
	 */
	public array $attributes = ['dynsrc', 'id', 'name'];

	/**
	 * List of allowed "namespaced" attributes
	 *
	 * @var list<string>
	 */
	public array $attributesNS = ['xml:lang'];

	/**
	 * Constructs class
	 */
	public function __construct()
	{
		$this->refresh_patterns();
	}

	/**
	 * Rebuilds the protocol and CSS patterns from the current configuration
	 *
	 * The configuration arrays are public and may be changed at any time,
	 * so the patterns are rebuilt before every parsing run.
	 */
	protected function refresh_patterns(): void
	{
		$this->proto_regexps = [];
		$this->css_regexps   = [];

		// For each blacklisted protocol we build a regex that allows arbitrary
		// whitespace / control characters between letters — this defeats
		// obfuscation tricks like "j a v a s c r i p t:".
		foreach ($this->blackProtocols as $proto)
		{
			$preg = '/[\s\x01-\x1F]*';

			for ($i = 0, $length = strlen($proto); $i < $length; $i++)
			{
				$preg .= preg_quote($proto[$i], '/').'[\s\x01-\x1F]*';
			}

			$preg .= ':/i';
			$this->proto_regexps[] = $preg;
		}

		foreach ($this->cssKeywords as $css)
		{
			$this->css_regexps[] = '/'.preg_quote($css, '/').'/i';
		}
	}

	/**
	 * Handles the writing of attributes - called from $this->openHandler()
	 *
	 * @param array<array-key, string|bool|null> $attrs array of attributes $name => $value
	 */
	protected function write_attrs(array $attrs): bool
	{
		foreach ($attrs as $name => $value)
		{
			$name = strtolower((string) $name);

			if (str_starts_with($name, 'on'))
			{
				continue;
			}

			if (str_starts_with($name, 'data'))
			{
				continue;
			}

			if (in_array($name, $this->attributes, true))
			{
				continue;
			}

			if (! preg_match('/^[a-z\d]+$/i', $name)
				&& ! in_array($name, $this->attributesNS, true)
			) {
				continue;
			}

			if ($value === true || $value === null)
			{
				$value = $name;
			}

			$value = (string) $value;

			if ($name === 'style')
			{
				// removes insignificant backslashes
				$value = str_replace('\\', '', $value);

				// removes CSS comments
				$value = $this->remove_css_comments($value);
			}

			// Decode character references so we can compare the resulting
			// bytes against the protocol black/whitelists and against the
			// list of dangerous CSS keywords.
			$tempval = $this->decode_entities($value);

			if ($name === 'style')
			{
				// replace all & to &amp;
				$value = str_replace('&amp;', '&', $value);
				$value = str_replace('&', '&amp;', $value);

				if ($this->matches_dangerous_css($tempval))
				{
					continue;
				}
			}

			if (in_array($name, $this->protocolAttributes, true)
				&& str_contains($tempval, ':')
			) {
				$proto_allowed = match ($this->protocolFiltering)
				{
					ProtocolFilterMode::BLACKLIST => ! $this->matches_blacklisted_protocol($tempval),
					ProtocolFilterMode::WHITELIST => in_array(
						$this->extract_protocol($tempval),
						$this->whiteProtocols,
						true,
					),
				};

				if (! $proto_allowed)
				{
					continue;
				}
			}

			$value = str_replace('"', '&quot;', $value);
			$this->xhtml .= ' '.$name.'="'.$value.'"';
		}

		return true;
	}

	/**
	 * Opening tag handler - called from HTMLSax
	 *
	 * @param array<array-key, string|bool|null> $attrs array of attributes $name => $value
	 */
	public function openHandler(object $parser, string $name, array $attrs): bool
	{
		$name = strtolower($name);

		if (in_array($name, $this->deleteTagsContent, true))
		{
			$this->dc_stack[]        = $name;
			$this->dc_counter[$name] = ($this->dc_counter[$name] ?? 0) + 1;
		}

		if ($this->dc_stack !== [])
		{
			return true;
		}

		if (in_array($name, $this->deleteTags, true)
			&& ! in_array($name, $this->allow_tags, true)
		) {
			return true;
		}

		if (! preg_match('/^[a-z\d]+$/i', $name))
		{
			if (preg_match('!(?:\@|://)!i', $name) === 1)
			{
				$this->xhtml .= '&lt;'.$name.'&gt;';
			}

			return true;
		}

		if (in_array($name, $this->singleTags, true))
		{
			$this->xhtml .= '<'.$name;
			$this->write_attrs($attrs);
			$this->xhtml .= ' />';

			return true;
		}

		// TABLES: cannot open table elements when we are not inside table
		if (    isset($this->counter['table'])
			&& $this->counter['table'] <= 0
			&& in_array($name, $this->tableTags, true)
		) {
			return true;
		}

		// PARAGRAPHS: close paragraph when closeParagraph tags opening
		if (    in_array($name, $this->closeParagraph, true)
			&& in_array('p', $this->stack, true)
		) {
			$this->closeHandler($parser, 'p');
		}

		// LISTS: we should close <li> if <li> of the same level opening
		if ($name === 'li'
			&& $this->li_stack !== []
			&& $this->list_scope === $this->li_stack[array_key_last($this->li_stack)]
		) {
			$this->closeHandler($parser, 'li');
		}

		// LISTS: we want to know on what nesting level of lists we are
		if (in_array($name, $this->listTags, true))
		{
			++$this->list_scope;
		}

		if ($name === 'li')
		{
			$this->li_stack[] = $this->list_scope;
		}

		$this->xhtml .= '<'.$name;
		$this->write_attrs($attrs);
		$this->xhtml .= '>';
		$this->stack[]        = $name;
		$this->counter[$name] = ($this->counter[$name] ?? 0) + 1;

		return true;
	}

	/**
	 * Closing tag handler - called from HTMLSax
	 */
	public function closeHandler(object $parser, string $name): bool
	{
		$name = strtolower($name);

		if (    isset($this->dc_counter[$name])
			&& $this->dc_counter[$name] > 0
			&& in_array($name, $this->deleteTagsContent, true)
		) {
			while ($this->dc_stack !== [] && ($tag = array_pop($this->dc_stack)) !== $name)
			{
				if (isset($this->dc_counter[$tag]))
				{
					--$this->dc_counter[$tag];
				}
			}

			if (isset($this->dc_counter[$name]))
			{
				--$this->dc_counter[$name];
			}
		}

		if ($this->dc_stack !== [])
		{
			return true;
		}

		if (isset($this->counter[$name]) && $this->counter[$name] > 0)
		{
			while ($this->stack !== [] && ($tag = array_pop($this->stack)) !== $name)
			{
				$this->close_tag($tag);
			}

			$this->close_tag($name);
		}

		return true;
	}

	/**
	 * Closes tag
	 */
	protected function close_tag(string $tag): bool
	{
		if (! in_array($tag, $this->noClose, true))
		{
			$this->xhtml .= '</'.$tag.'>';
		}

		if (isset($this->counter[$tag]))
		{
			--$this->counter[$tag];
		}

		if (in_array($tag, $this->listTags, true))
		{
			--$this->list_scope;
		}

		if ($tag === 'li')
		{
			array_pop($this->li_stack);
		}

		return true;
	}

	/**
	 * Character data handler - called from HTMLSax
	 */
	public function dataHandler(object $parser, string $data): bool
	{
		if ($this->dc_stack === [])
		{
			$this->xhtml .= $data;
		}

		return true;
	}

	/**
	 * Escape handler - called from HTMLSax
	 */
	public function escapeHandler(object $parser, string $data): bool
	{
		return true;
	}

	/**
	 * Allow tags
	 *
	 * Example:
	 * <pre>
	 * $safe = new SafeHTML();
	 * $safe->setAllowTags(['body']);
	 * </pre>
	 *
	 * @param list<string> $tags
	 */
	public function setAllowTags(array $tags = []): void
	{
		$this->allow_tags = $tags;
	}

	/**
	 * Returns the allowed tags
	 *
	 * @return list<string>
	 */
	public function getAllowTags(): array
	{
		return $this->allow_tags;
	}

	/**
	 * Reset the allowed tags
	 */
	public function resetAllowTags(): void
	{
		$this->allow_tags = [];
	}

	/**
	 * Returns the (X)HTML document
	 */
	public function getXHTML(): string
	{
		while ($this->stack !== [])
		{
			$tag = array_pop($this->stack);

			if ($tag !== null)
			{
				$this->close_tag($tag);
			}
		}

		return $this->xhtml;
	}

	/**
	 * Clears current document data
	 */
	public function clear(): bool
	{
		$this->xhtml      = '';
		$this->counter    = [];
		$this->stack      = [];
		$this->dc_counter = [];
		$this->dc_stack   = [];
		$this->list_scope = 0;
		$this->li_stack   = [];

		return true;
	}

	/**
	 * Main parsing function
	 *
	 * @param string $doc HTML document for processing
	 *
	 * @return string Processed (X)HTML document
	 */
	public function parse(string $doc): string
	{
		$this->clear();
		$this->refresh_patterns();

		// Save all '<' symbols that are not followed by a letter, '/', '!',
		// '?' or '%' — those would otherwise be misinterpreted as tag starts.
		$doc = preg_replace('/<(?=[^a-zA-Z\/\!\?\%])/', '&lt;', $doc) ?? $doc;

		// Normalise UTF-7 obfuscation (used by some spammers to hide payloads
		// from naive filters).
		$doc = $this->repack_utf7($doc);

		// Instantiate the parser
		$parser = new HTMLSax3();

		// Set up the parser
		$parser->set_object($this);

		$parser->set_element_handler('openHandler', 'closeHandler');
		$parser->set_data_handler('dataHandler');
		$parser->set_escape_handler('escapeHandler');

		$parser->parse($doc);

		$result = $this->getXHTML();

		$this->clear();

		return $result;
	}

	/**
	 * Removes CSS comments from the given style attribute value
	 */
	protected function remove_css_comments(string $value): string
	{
		while (true)
		{
			$cleaned = preg_replace('!/\*.*?\*/!s', '', $value);

			if ($cleaned === null || $cleaned === $value)
			{
				return $value;
			}

			$value = $cleaned;
		}
	}

	/**
	 * Decodes character references of the given value
	 *
	 * Numeric references without a trailing semicolon are decoded as well,
	 * this mimics the behaviour of web browsers.
	 */
	protected function decode_entities(string $value): string
	{
		// html_entity_decode() ignores numeric references without a trailing
		// semicolon, so the missing semicolon is added beforehand.
		$value = preg_replace('/&#(\d+)(?![;\w=])/', '&#${1};', $value)         ?? $value;
		$value = preg_replace('/&#x([a-f\d]+)(?![;\w=])/i', '&#x${1};', $value) ?? $value;

		return html_entity_decode($value, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * Extracts the protocol (scheme) of the given URL
	 *
	 * @return string Lowercase protocol without the trailing colon
	 */
	protected function extract_protocol(string $url): string
	{
		return strtolower(explode(':', ltrim($url, ':'), 2)[0]);
	}

	/**
	 * Checks whether the given value contains a dangerous CSS keyword
	 */
	protected function matches_dangerous_css(string $value): bool
	{
		return array_any(
			$this->css_regexps,
			static fn (string $regexp, int|string $key): bool => preg_match($regexp, $value) === 1,
		)
			|| array_any(
				$this->proto_regexps,
				static fn (string $regexp, int|string $key): bool => preg_match($regexp, $value) === 1,
			);
	}

	/**
	 * Checks whether the given value contains a blacklisted protocol
	 */
	protected function matches_blacklisted_protocol(string $value): bool
	{
		return array_any(
			$this->proto_regexps,
			static fn (string $regexp, int|string $key): bool => preg_match($regexp, $value) === 1,
		);
	}

	/**
	 * UTF-7 decoding function
	 *
	 * @param string $str HTML document for recode ASCII part of UTF-7 back to ASCII
	 * @return string Decoded document
	 */
	private function repack_utf7(string $str): string
	{
		return preg_replace_callback(
			'!\+([a-zA-Z\d/]+)\-!',
			$this->repack_utf7_callback(...),
			$str,
		) ?? $str;
	}

	/**
	 * Additional UTF-7 decoding function
	 *
	 * @param array<array-key, string> $match preg_replace_callback match array
	 * @return string Recoded string
	 */
	private function repack_utf7_callback(array $match): string
	{
		$str = base64_decode($match[1], true);

		if ($str === false || $str === '')
		{
			return $match[0];
		}

		$str = preg_replace_callback(
			'/^((?:\x00.)*)((?:[^\x00].)+)/',
			$this->repack_utf7_back(...),
			$str,
		) ?? $str;

		return preg_replace('/\x00(.)/', '$1', $str) ?? $str;
	}

	/**
	 * Additional UTF-7 encoding function
	 *
	 * @param array<array-key, string> $match preg_replace_callback match array
	 * @return string Recoded string
	 */
	private function repack_utf7_back(array $match): string
	{
		return ($match[1] ?? '').'+'.rtrim(base64_encode($match[2] ?? ''), '=').'-';
	}
}
