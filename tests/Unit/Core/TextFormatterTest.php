<?php

namespace Tests\Unit\Core;

use App\Core\Support\TextFormatter;
use PHPUnit\Framework\TestCase;

/**
 * Testes unitários para o utilitário compartilhado TextFormatter.
 *
 * Garante a conversão segura de URLs (http/https) em links clicáveis,
 * o encurtamento visual de endereços extensos com reticências (...),
 * a sanitização contra ataques XSS e a preservação de quebras de linha.
 */
class TextFormatterTest extends TestCase
{
    /**
     * Verifica se URLs curtas são convertidas em tags <a> seguras (target="_blank" e rel="noopener noreferrer")
     * sem sofrerem truncamento e sem absorverem a pontuação final da frase.
     */
    public function test_converts_short_urls_into_clickable_links_without_truncating(): void
    {
        $input = "Acesse https://loja.test/item.";

        $result = TextFormatter::linkify($input);

        $this->assertStringContainsString(
            '<a href="https://loja.test/item" title="https://loja.test/item" target="_blank" rel="noopener noreferrer"',
            $result
        );
        $this->assertStringContainsString('>https://loja.test/item</a>.', $result);
    }

    /**
     * Verifica se URLs acima do limite de caracteres configurado têm o texto visível
     * truncado com reticências (...), mantendo o destino completo no href e no title.
     */
    public function test_truncates_long_urls_with_ellipsis_while_preserving_full_href(): void
    {
        $longUrl = 'https://www.mercadolivre.com.br/cadeira-ergonomica-escritorio-presidente-preta-mesh-ajustavel/p/MLB12345678';
        $input = "Orçamento: {$longUrl}, conferir frete.";

        $result = TextFormatter::linkify($input, 40);

        $this->assertStringContainsString("href=\"{$longUrl}\"", $result);
        $this->assertStringContainsString("title=\"{$longUrl}\"", $result);
        $this->assertStringContainsString('>https://www.mercadolivre.com.br/cadeira-...</a>,', $result);
    }

    /**
     * Garante que tags HTML maliciosas inseridas pelo usuário sejam escapadas antes
     * da geração dos links, prevenindo injeção de scripts (XSS).
     */
    public function test_escapes_malicious_html_to_prevent_xss(): void
    {
        $input = '<script>alert("xss")</script> Confira https://site.com';

        $result = TextFormatter::linkify($input);

        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $result);
        $this->assertStringContainsString('href="https://site.com"', $result);
    }

    /**
     * Valida o tratamento de entradas nulas ou vazias e a conversão de quebras de linha (\n)
     * em tags <br> para exibição fiel do conteúdo de textareas.
     */
    public function test_preserves_line_breaks_and_handles_null_values(): void
    {
        $this->assertSame('', TextFormatter::linkify(null));
        $this->assertSame("Linha 1<br>\nLinha 2", TextFormatter::linkify("Linha 1\nLinha 2"));
    }
}