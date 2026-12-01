<?php

namespace Tests\Fixtures;

class VisualPageExporter
{
    public static function key(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        ksort($query);

        return $path.($query ? '?'.http_build_query($query) : '');
    }

    public static function render(string $html, array $routes): string
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        foreach (iterator_to_array($xpath->query('//script|//input[@type="hidden"]')) as $node) {
            $node->parentNode->removeChild($node);
        }
        foreach ($xpath->query('//*[@*]') as $node) {
            foreach (iterator_to_array($node->attributes) as $attr) {
                if (str_starts_with(strtolower($attr->name), 'on') || in_array($attr->name, ['data-copy', 'data-clipboard-text'])) {
                    $node->removeAttribute($attr->name);
                }
            }
        }
        foreach ($xpath->query('//a') as $node) {
            $url = $node->getAttribute('href');
            $key = self::key($url);
            if ($url && (! parse_url($url, PHP_URL_HOST) || parse_url($url, PHP_URL_HOST) === 'localhost') && isset($routes[$key])) {
                $node->setAttribute('href', '/preview/'.$routes[$key].'.html'.(($fragment = parse_url($url, PHP_URL_FRAGMENT)) ? '#'.$fragment : ''));
            } elseif (! str_starts_with($url, '#')) {
                $node->removeAttribute('href');
                $node->setAttribute('aria-disabled', 'true');
            }
        }
        foreach ($xpath->query('//form') as $node) {
            $node->removeAttribute('action');
        }
        foreach ($xpath->query('//button') as $node) {
            $node->setAttribute('disabled', 'disabled');
        }
        $banner = $dom->createElement('div');
        $banner->setAttribute('style', 'padding:12px 16px;background:#fff2d9;color:#643b00;margin-bottom:18px;border-radius:8px;font-size:13px');
        $banner->appendChild($dom->createTextNode('FIXTURE VISUAL AISLADO · 28/09/2026 · Datos ficticios · Acciones de escritura deshabilitadas. '));
        $index = $dom->createElement('a', 'Índice de pantallas y variantes');
        $index->setAttribute('href', '/');
        $banner->appendChild($index);
        $main = $dom->getElementById('main-content') ?? $dom->getElementsByTagName('body')->item(0);
        $main->insertBefore($banner, $main->firstChild);

        return str_replace('http://localhost/assets/', '/assets/', $dom->saveHTML());
    }
}
