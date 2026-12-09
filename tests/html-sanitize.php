<?php

include_once "prelude.php";

use PHPUnit\Framework\TestCase;

final class SanitizeHtmlTest extends TestCase {
	
	/** @test */
	public function noscriptSanitization() : void
	{
		$this->assertSame('<p>"&gt;A</p>', sanitizeHtml('<div><noscript><p title="</noscript></div><form>">A</p></noscript>'));
	}
}