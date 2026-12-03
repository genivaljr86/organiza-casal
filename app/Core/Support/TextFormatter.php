<?php

namespace App\Core\Support;

/**
 * Utilitário centralizado para formatação segura de textos livres exibidos na interface.
 */
class TextFormatter
{
    /**
     * Converte URLs (http:// e https://) em links clicáveis mantendo proteção contra XSS,
     * encurtando textos de URLs muito longas com reticências (...) e preservando quebras de linha.
     *
     * @param  string|null  $text
     * @param  int          $maxUrlLength  Tamanho máximo exibido do link antes de truncar com (...)
     * @return string HTML seguro pronto para exibição
     */
    public static function linkify(?string $text, int $maxUrlLength = 45): string
    {
        if ($text === null || trim($text) === '') {
            return '';
        }

        // 1. Escapa qualquer HTML digitado pelo usuário antes de injetar tags <a>
        $escaped = e($text);

        // 2. Identifica URLs http/https evitando capturar pontuação final (.,;:!?)
        $pattern = '~(https?://[^\s<>"\']+?)([.,;:!?)]*)(?=\s|$|<)~i';

        $linked = preg_replace_callback($pattern, function (array $matches) use ($maxUrlLength): string {
            $url = $matches[1];
            $trailingPunctuation = $matches[2] ?? '';

            // Decodifica entidades apenas para medir/cortar o texto visível com precisão
            $rawUrl = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
            $displayUrl = mb_strlen($rawUrl) > $maxUrlLength
                ? e(mb_substr($rawUrl, 0, $maxUrlLength)) . '...'
                : $url;

            return sprintf(
                '<a href="%s" title="%s" target="_blank" rel="noopener noreferrer" class="text-info text-decoration-underline" onclick="event.stopPropagation()">%s</a>%s',
                $url,
                $url,
                $displayUrl,
                $trailingPunctuation
            );
        }, $escaped);

        // 3. Preserva as quebras de linha originais do textarea
        return nl2br($linked ?? $escaped, false);
    }
}