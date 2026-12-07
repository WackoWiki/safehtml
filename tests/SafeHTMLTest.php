<?php
/**
 * Unit tests for the SafeHTML class.
 *
 * @category	HTML
 * @package		SafeHTML
 * @author		WackoWiki Team
 * @copyright	2004-2024 WackoWiki Team
 * @license		BSD-3-Clause
 */

declare(strict_types=1);

namespace SafeHTML\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SafeHTML\ProtocolFilterMode;
use SafeHTML\SafeHTML;

#[CoversClass(SafeHTML::class)]
final class SafeHTMLTest extends TestCase
{
	private SafeHTML $parser;

	protected function setUp(): void
	{
		$this->parser = new SafeHTML();
	}

	// ---------------------------------------------------------------------
	// Basic parsing
	// ---------------------------------------------------------------------

	public function test_empty_string_returns_empty(): void
	{
		self::assertSame('', $this->parser->parse(''));
	}

	public function test_simple_text_is_preserved(): void
	{
		self::assertSame('Hello, world!', $this->parser->parse('Hello, world!'));
	}

	public function test_newlines_and_whitespace_are_preserved(): void
	{
		self::assertSame("Line1\nLine2", $this->parser->parse("Line1\nLine2"));
	}

	// ---------------------------------------------------------------------
	// Allowed / balanced tags
	// ---------------------------------------------------------------------

	public function test_simple_paragraph(): void
	{
		self::assertSame('<p>Hello</p>', $this->parser->parse('<p>Hello</p>'));
	}

	public function test_bold_and_italic(): void
	{
		self::assertSame(
			'<b>bold<i>italic</i></b>',
			$this->parser->parse('<b>bold<i>italic</i></b>'),
		);
	}

	public function test_nested_lists(): void
	{
		$input  = '<ul><li>One<ul><li>Sub</li></ul></li><li>Two</li></ul>';
		$result = $this->parser->parse($input);
		self::assertStringContainsString('<ul>', $result);
		self::assertStringContainsString('<li>One', $result);
		self::assertStringContainsString('<li>Sub</li>', $result);
		self::assertStringContainsString('<li>Two</li>', $result);
	}

	public function test_table_structure(): void
	{
		$result = $this->parser->parse('<table><tr><td>Cell</td></tr></table>');
		self::assertStringContainsString('<table>', $result);
		self::assertStringContainsString('<tr>', $result);
		self::assertStringContainsString('<td>Cell</td>', $result);
	}

	public function test_single_tags_are_self_closed(): void
	{
		self::assertSame(
			'<br /><img src="/a.png" />',
			$this->parser->parse('<br><img src="/a.png">'),
		);
	}

	// ---------------------------------------------------------------------
	// Dangerous tags removed
	// ---------------------------------------------------------------------

	public function test_script_tag_and_content_removed(): void
	{
		$input  = '<p>safe<script>alert(1)</script></p>';
		$result = $this->parser->parse($input);
		self::assertStringNotContainsString('script', $result);
		self::assertStringNotContainsString('alert', $result);
		self::assertStringContainsString('<p>safe</p>', $result);
	}

	public function test_iframe_removed(): void
	{
		$result = $this->parser->parse('<iframe src="evil.html"></iframe>');
		self::assertStringNotContainsString('iframe', $result);
		self::assertStringNotContainsString('evil.html', $result);
	}

	public function test_style_tag_and_content_removed(): void
	{
		$result = $this->parser->parse('<style>body { color: red }</style>');
		self::assertStringNotContainsString('style', $result);
		self::assertStringNotContainsString('color: red', $result);
	}

	public function test_object_and_embed_removed(): void
	{
		$result = $this->parser->parse('<object data="x"></object><embed src="y">');
		self::assertStringNotContainsString('object', $result);
		self::assertStringNotContainsString('embed', $result);
	}

	// ---------------------------------------------------------------------
	// Dangerous attributes
	// ---------------------------------------------------------------------

	public function test_onclick_attribute_removed(): void
	{
		$result = $this->parser->parse('<a href="/x" onclick="bad()">link</a>');
		self::assertStringNotContainsString('onclick', $result);
		self::assertStringContainsString('href="/x"', $result);
		self::assertStringContainsString('link</a>', $result);
	}

	public function test_data_attribute_removed(): void
	{
		$result = $this->parser->parse('<div data-foo="bar">x</div>');
		self::assertStringNotContainsString('data-foo', $result);
		self::assertStringContainsString('x', $result);
	}

	public function test_name_and_id_attributes_removed(): void
	{
		$result = $this->parser->parse('<div id="x" name="y">z</div>');
		self::assertStringNotContainsString('id="x"', $result);
		self::assertStringNotContainsString('name="y"', $result);
		self::assertStringContainsString('z', $result);
	}

	// ---------------------------------------------------------------------
	// Protocol (URL) filtering
	// ---------------------------------------------------------------------

	public function test_whitelist_allows_http(): void
	{
		$this->parser->protocolFiltering = ProtocolFilterMode::WHITELIST;
		$result                          = $this->parser->parse('<a href="http://example.com">ok</a>');
		self::assertStringContainsString('href="http://example.com"', $result);
	}

	public function test_whitelist_blocks_javascript(): void
	{
		$this->parser->protocolFiltering = ProtocolFilterMode::WHITELIST;
		$result                          = $this->parser->parse('<a href="javascript:alert(1)">x</a>');
		self::assertStringNotContainsString('href=', $result);
		self::assertStringNotContainsString('javascript', $result);
	}

	public function test_blacklist_blocks_javascript(): void
	{
		$this->parser->protocolFiltering = ProtocolFilterMode::BLACKLIST;
		$result                          = $this->parser->parse('<a href="javascript:alert(1)">x</a>');
		self::assertStringNotContainsString('javascript', $result);
	}

	public function test_blacklist_allows_http(): void
	{
		$this->parser->protocolFiltering = ProtocolFilterMode::BLACKLIST;
		$result                          = $this->parser->parse('<a href="http://example.com">ok</a>');
		self::assertStringContainsString('http://example.com', $result);
	}

	public function test_obfuscated_javascript_blocked(): void
	{
		$this->parser->protocolFiltering = ProtocolFilterMode::BLACKLIST;
		$result                          = $this->parser->parse("<a href=\"j\tav\ta\nscript:alert(1)\">x</a>");
		self::assertStringNotContainsString('alert', $result);
	}

	public function test_vbscript_blocked(): void
	{
		$this->parser->protocolFiltering = ProtocolFilterMode::BLACKLIST;
		$result                          = $this->parser->parse('<a href="vbscript:msgbox(1)">x</a>');
		self::assertStringNotContainsString('vbscript', $result);
	}

	public function test_data_uri_blocked(): void
	{
		$this->parser->protocolFiltering = ProtocolFilterMode::BLACKLIST;
		$result                          = $this->parser->parse('<a href="data:text/html,<script>1</script>">x</a>');
		self::assertStringNotContainsString('data:', $result);
	}

	// ---------------------------------------------------------------------
	// CSS sanitisation
	// ---------------------------------------------------------------------

	public function test_expression_in_style_blocked(): void
	{
		$result = $this->parser->parse('<div style="width: expression(alert(1))">x</div>');
		self::assertStringNotContainsString('expression', $result);
	}

	public function test_behavior_in_style_blocked(): void
	{
		$result = $this->parser->parse('<div style="behavior:url(x.htc)">x</div>');
		self::assertStringNotContainsString('behavior', $result);
	}

	public function test_safe_style_is_preserved(): void
	{
		$result = $this->parser->parse('<div style="color: red">x</div>');
		self::assertStringContainsString('color: red', $result);
	}

	// ---------------------------------------------------------------------
	// Tag balancing
	// ---------------------------------------------------------------------

	public function test_unclosed_tags_are_closed(): void
	{
		$result = $this->parser->parse('<p>Hello');
		self::assertStringContainsString('</p>', $result);
	}

	public function test_stray_closing_tag_is_ignored(): void
	{
		$result = $this->parser->parse('Hello</p>');
		self::assertSame('Hello', $result);
	}

	// ---------------------------------------------------------------------
	// XSS / injection vectors
	// ---------------------------------------------------------------------

	public function test_less_than_before_non_tag_character(): void
	{
		$result = $this->parser->parse('1 < 2 and 3 > 2');
		self::assertStringContainsString('&lt;', $result);
	}

	public function test_script_inside_attribute_value(): void
	{
		$result = $this->parser->parse('<img src="x" alt="\" onerror=\"alert(1)">');
		self::assertStringNotContainsString('onerror', $result);
	}

	public function test_utf7_encoded_payload_normalised(): void
	{
		// +ADw-script+AD4- decodes to <script>
		$result = $this->parser->parse('+ADw-script+AD4-alert(1)+ADw-/script+AD4-');
		self::assertStringNotContainsString('alert', $result);
	}

	// ---------------------------------------------------------------------
	// allow-tags API
	// ---------------------------------------------------------------------

	public function test_set_allow_tags_permits_body(): void
	{
		$this->parser->setAllowTags(['body']);
		$result = $this->parser->parse('<body><p>x</p></body>');
		self::assertStringContainsString('<body>', $result);
		self::assertStringContainsString('<p>x</p>', $result);
	}

	public function test_reset_allow_tags_restores_defaults(): void
	{
		$this->parser->setAllowTags(['body']);
		$this->parser->resetAllowTags();
		self::assertSame([], $this->parser->getAllowTags());
	}

	public function test_get_allow_tags_returns_current_value(): void
	{
		$this->parser->setAllowTags(['div', 'p']);
		self::assertSame(['div', 'p'], $this->parser->getAllowTags());
	}

	// ---------------------------------------------------------------------
	// Misc
	// ---------------------------------------------------------------------

	public function test_clear_resets_internal_state(): void
	{
		$this->parser->parse('<p>first</p>');
		$this->parser->clear();
		self::assertSame('second', $this->parser->parse('second'));
	}

	public function test_quote_escaping_in_attribute(): void
	{
		$result = $this->parser->parse('<a href="a\"b">x</a>');
		self::assertStringNotContainsString('"b"', $result);
	}

	public function test_paragraph_closed_when_block_opens(): void
	{
		$result = $this->parser->parse('<p>one<div>two</div></p>');
		// The parser should close the <p> before opening the <div>
		self::assertMatchesRegularExpression('/<p>one<\/p><div>two<\/div>/', $result);
	}

	// ---------------------------------------------------------------------
	// Regression tests
	// ---------------------------------------------------------------------

	public function test_numeric_attribute_name_does_not_crash(): void
	{
		$result = $this->parser->parse('<p 123="x">y</p>');
		self::assertStringContainsString('y', $result);
	}

	public function test_empty_protocol_does_not_crash(): void
	{
		$result = $this->parser->parse('<a href=":">x</a>');
		self::assertStringNotContainsString('href', $result);
	}

	public function test_parser_recovers_after_unclosed_script(): void
	{
		self::assertSame('', $this->parser->parse('<script>alert(1)'));
		self::assertSame('hello', $this->parser->parse('hello'));
	}

	public function test_entity_encoded_javascript_protocol_is_blocked(): void
	{
		$result = $this->parser->parse('<a href="&#106;avascript:alert(1)">x</a>');
		self::assertStringNotContainsString('href', $result);
	}

	public function test_hex_entity_encoded_javascript_protocol_is_blocked(): void
	{
		$result = $this->parser->parse('<a href="&#x6a;avascript:alert(1)">x</a>');
		self::assertStringNotContainsString('href', $result);
	}

	public function test_named_entity_encoded_protocol_is_blocked(): void
	{
		$result = $this->parser->parse('<a href="javascript&colon;alert(1)">x</a>');
		self::assertStringNotContainsString('href', $result);
	}

	public function test_style_with_encoded_javascript_is_blocked(): void
	{
		$result = $this->parser->parse('<div style="background:url(&#106;avascript:alert(1))">y</div>');
		self::assertStringNotContainsString('style', $result);
	}

	public function test_table_state_is_not_shared_between_documents(): void
	{
		self::assertStringContainsString('<td>a</td>', $this->parser->parse('<table><tr><td>a</td></tr></table>'));
		self::assertStringContainsString('<td>b</td>', $this->parser->parse('<td>b</td>'));
	}
}
