<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * SEO audit items F5 and F9 (11 Oct 2026): the structured data must carry its
 * @context (Blade read '@context' as a directive), and the sitemap lists only the
 * website's pages, each with a last-modified date.
 */
class SeoStructuredDataTest extends TestCase
{
    public function test_home_page_structured_data_keeps_its_context(): void
    {
        $html = $this->get(route('marketing.home'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<script type="application/ld\+json">(.*?)</script>#s', $html);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
        $data = json_decode($match[1], true);

        $this->assertIsArray($data);
        $this->assertSame('https://schema.org', $data['@context'] ?? null);
        $this->assertSame('SoftwareApplication', $data['@type'] ?? null);
    }

    public function test_sitemap_lists_only_the_website_pages_with_lastmod(): void
    {
        $xml = $this->get(route('marketing.sitemap'))->assertOk()->getContent();

        $this->assertStringNotContainsString(config('portals.customer_domain'), $xml);
        $this->assertStringContainsString('<lastmod>2026-10-13</lastmod>', $xml);
        $this->assertSame(11, substr_count($xml, '<url>'));
    }
}
