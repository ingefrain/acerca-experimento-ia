<?php

namespace App\Http\Controllers;

use App\Services\PublicSeo;
use Illuminate\Http\Response;

final class SeoController extends Controller
{
    public function robots(PublicSeo $seo): Response
    {
        $body = "User-agent: *\n";
        $body .= $seo->production()
            ? "Allow: /\nSitemap: ".$seo->url('/sitemap.xml')."\n"
            : ($seo->publicDemo() ? "Allow: /\n" : "Disallow: /\n");

        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function index(PublicSeo $seo): Response
    {
        $entry = $seo->production() ? '<sitemap><loc>'.e($seo->url('/sitemap-commercial.xml')).'</loc></sitemap>' : '';

        return $this->xml('<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$entry.'</sitemapindex>');
    }

    public function commercial(PublicSeo $seo): Response
    {
        $entries = '';
        if ($seo->production()) {
            foreach (config('seo.pages') as $page) {
                if ($page['sitemap'] ?? false) {
                    $entries .= '<url><loc>'.e($seo->url($page['path'])).'</loc></url>';
                }
            }
        }

        return $this->xml('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$entries.'</urlset>');
    }

    private function xml(string $body): Response
    {
        return response('<?xml version="1.0" encoding="UTF-8"?>'.$body)->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
