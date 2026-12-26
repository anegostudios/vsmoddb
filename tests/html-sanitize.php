<?php

include_once "prelude.php";

use PHPUnit\Framework\TestCase;

final class SanitizeHtmlTest extends TestCase {
	
	/** @test */
	public function noscriptSanitization() : void
	{
		$this->assertSame('<div><p></p></div>"&gt;A', sanitizeHtml('<div><noscript><p title="</noscript></div><form>">A</p></noscript></div>'));
	}

	const YT_IFRAME_ATTRIBS = 'allowfullscreen="" allow="encrypted-media; picture-in-picture; web-share; clipboard-write" loading="lazy"';

	/** @test */
	public function youtubeEmbed1() : void
	{
		$this->assertSame('<iframe src="//www.youtube-nocookie.com/embed/mfCdJjF8GrE" '.self::YT_IFRAME_ATTRIBS.'></iframe>', sanitizeHtml('<iframe src="https://www.youtube.com/watch?v=mfCdJjF8GrE"></iframe>'));
	}

	/** @test */
	public function youtubeEmbed12() : void
	{
		$this->assertSame('<iframe src="//www.youtube-nocookie.com/embed/XNV8SaaDi0o" '.self::YT_IFRAME_ATTRIBS.'></iframe>', sanitizeHtml('<iframe src="https://youtu.be/XNV8SaaDi0o?si=ecgbd8PE_vfFKSDi"></iframe>'));
	}

	/** @test */
	public function youtubeEmbed13() : void
	{
		$this->assertSame('<iframe src="//www.youtube-nocookie.com/embed/vkSP1pNpfEQ" '.self::YT_IFRAME_ATTRIBS.'></iframe>', sanitizeHtml('<iframe src="https://www.youtube.com/watch?v=vkSP1pNpfEQ&list=PLMWVmegrv0fqF7kQGkQU-d_SBffJUjWIhyou"></iframe>'));
	}

	/** @test */
	public function youtubeEmbed14() : void
	{
		$this->assertSame('<iframe src="//www.youtube-nocookie.com/embed/fo1-OcWmJDM" '.self::YT_IFRAME_ATTRIBS.'></iframe>', sanitizeHtml('<iframe src="https://youtu.be/fo1-OcWmJDM"></iframe>'));
	}

	// /** @test */
	public function youtubeEmbed2() : void
	{
		$this->assertSame('<iframe src="//www.youtube-nocookie.com/embed/mfCdJjF8GrE" '.self::YT_IFRAME_ATTRIBS.'></iframe>', sanitizeHtml('<a href="https://www.youtube.com/watch?v=mfCdJjF8GrE"></a>'));
	}

	// /** @test */
	public function youtubeEmbed3() : void
	{
		$this->assertSame('<iframe src="//www.youtube-nocookie.com/embed/mfCdJjF8GrE" '.self::YT_IFRAME_ATTRIBS.'></iframe>', sanitizeHtml('<p>https://www.youtube.com/watch?v=mfCdJjF8GrE</p>'));
	}

	/** @test */
	public function textNodeInflate1() : void 
	{
		$this->assertSame('<p>&lt;u&gt;text&lt;/u&gt; <a target="_blank" rel="nofollow external" href="http://example.com">http://example.com</a></p>', inflateLinks('<p>&lt;u&gt;text&lt;/u&gt; http://example.com</p>'));
	}

	/** @test */
	public function textNodeInflate2() : void 
	{
		// technically wrong, but safe. &gt;p&lt; should be part of the a=
		$this->assertSame('<p><a target="_blank" rel="nofollow external" href="http://example.com?a=">http://example.com?a=</a>&lt;/p&gt;</p>', inflateLinks('<p>http://example.com?a=&lt;/p&gt;</p>'));
	}

	/** @test */
	public function anchorNodeInflate11() : void 
	{
		// should probably still add the attributes, but his needs to be reworked either way.
		$this->assertSame('<a href="http://example.com">B</a>', inflateLinks('<a href="http://example.com">B</a>'));
	}

	/** @test */
	public function anchorNodeInflate12() : void 
	{
		// should probably still add the attributes, but his needs to be reworked either way.
		$this->assertSame('<a>http://example.com</a>', inflateLinks('<a>http://example.com</a>'));
	}

	/** @test */
	public function anchorNodeInflate21() : void 
	{
		// should probably still add the attributes, but his needs to be reworked either way.
		$this->assertSame('<a href="http://example.com?a=</a>">B</a>', inflateLinks('<a href="http://example.com?a=&lt;/a&gt;">B</a>'));
	}

	/** @test */
	public function anchorNodeInflate22() : void 
	{
		// should probably still add the attributes, but his needs to be reworked either way.
		$this->assertSame('<a>http://example.com?a=&lt;/a&gt;</a>', inflateLinks('<a>http://example.com?a=&lt;/a&gt;</a>'));
	}
}