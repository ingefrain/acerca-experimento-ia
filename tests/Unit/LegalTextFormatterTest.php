<?php

namespace Tests\Unit;

use App\Support\LegalTextFormatter;
use Tests\TestCase;

class LegalTextFormatterTest extends TestCase
{
    public function test_saved_markdown_is_formatted_without_marker_and_html_is_escaped(): void
    {
        $text = "# Encabezado\n**Texto** <script>alert(1)</script>\n- elemento";
        $html = LegalTextFormatter::render($text);
        $this->assertStringContainsString('<h3>Encabezado</h3>', $html);
        $this->assertStringContainsString('<strong>Texto</strong>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertSame($html, LegalTextFormatter::render(LegalTextFormatter::PREFIX.$text));
    }

    public function test_only_supported_format_is_rendered_without_html_links_or_images(): void
    {
        $text = "# Aviso\n**Nombre** *consulta* ~~antes~~ __derechos__\n- Uno\n- Dos\n1. Primero\n2. Segundo\n<img src=x onerror=alert(1)> [enlace](javascript:alert(1))";
        $html = LegalTextFormatter::render(LegalTextFormatter::PREFIX.$text);
        foreach (['<h3>Aviso</h3>', '<strong>Nombre</strong>', '<em>consulta</em>', '<s>antes</s>', '<u>derechos</u>', '<ul><li>Uno</li><li>Dos</li></ul>', '<ol><li>Primero</li><li>Segundo</li></ol>', '&lt;img'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString(LegalTextFormatter::PREFIX, $html);
    }
}
