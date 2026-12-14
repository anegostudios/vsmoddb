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
}