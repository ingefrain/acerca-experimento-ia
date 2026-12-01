<?php

namespace App\Support;

final class LegalTextFormatter
{
    public const PREFIX = "[ACERCA:formato-ligero-v1]\n";

    public static function render(string $text): string
    {
        // Accept the old editor marker without requiring it for saved documents.
        if (str_starts_with($text, self::PREFIX)) $text = substr($text, strlen(self::PREFIX));
        $lines = explode("\n", str_replace("\r\n", "\n", $text));
        $html = '';
        $list = null;
        foreach ($lines as $line) {
            $kind = preg_match('/^- (.*)$/u', $line, $match) ? 'ul'
                : (preg_match('/^([0-9]+)\. (.*)$/u', $line, $match) ? 'ol' : null);
            if ($kind !== $list) {
                if ($list) $html .= "</$list>";
                if ($kind) $html .= "<$kind>";
                $list = $kind;
            }
            if ($kind) {
                $html .= '<li>'.self::inline($match[$kind === 'ul' ? 1 : 2]).'</li>';
            } elseif (preg_match('/^(#{1,3}) (.*)$/u', $line, $match)) {
                $level = strlen($match[1]) + 2;
                $html .= "<h$level>".self::inline($match[2])."</h$level>";
            } else {
                $html .= '<div>'.($line === '' ? '<br>' : self::inline($line)).'</div>';
            }
        }
        if ($list) $html .= "</$list>";
        return '<div class="legal-formatted">'.$html.'</div>';
    }

    private static function inline(string $text): string
    {
        // Escape before interpreting the deliberately small, non-nested syntax.
        return preg_replace_callback('/\*\*([^*\n]+)\*\*|__([^_\n]+)__|~~([^~\n]+)~~|\*([^*\n]+)\*/u', function ($match) {
            foreach ([1 => 'strong', 2 => 'u', 3 => 's', 4 => 'em'] as $index => $tag) {
                if (isset($match[$index]) && $match[$index] !== '') return "<$tag>".$match[$index]."</$tag>";
            }
            return $match[0];
        }, e($text));
    }
}
