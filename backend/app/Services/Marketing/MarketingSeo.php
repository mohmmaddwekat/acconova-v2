<?php

namespace App\Services\Marketing;

/**
 * Titles, canonical links and schema.org markup for the public marketing pages.
 */
class MarketingSeo
{
    /**
     * The data a marketing page view needs.
     *
     * @param  array<int, array<string, mixed>>  $schema
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function page(string $path, string $title, string $description, array $schema = [], array $extra = []): array
    {
        return array_merge([
            'seo' => ['title' => $title, 'description' => $description, 'canonical' => $this->absolute($path), 'path' => $path],
            'schema' => $schema,
        ], $extra);
    }

    public function absolute(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * @return array<string, mixed>
     */
    public function organization(): array
    {
        $sameAs = collect(config('marketing.social', []))
            ->filter(fn ($url): bool => is_string($url) && $url !== '')
            ->values()->all();

        return [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => (string) config('marketing.company_name', 'AccoNova'),
            'brand' => 'AccoNova',
            'url' => $this->absolute('/'),
            'description' => 'AccoNova is business management software connecting CRM, finance, inventory, operations, reporting and AI-assisted workflows.',
            'sameAs' => $sameAs,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => 'AccoNova',
            'url' => $this->absolute('/'),
            'description' => 'Business management software for customers, finance, inventory, operations, reporting and AI-assisted work.',
            'inLanguage' => 'en',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function software(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => 'AccoNova',
            'applicationCategory' => 'BusinessApplication',
            'applicationSubCategory' => 'ERP and CRM software',
            'operatingSystem' => 'Web',
            'url' => $this->absolute('/'),
            'description' => 'Cloud business management software for CRM, invoicing, payments, purchasing, inventory, teams, reporting, controls and AI-assisted operations.',
            'featureList' => [
                'Customer and supplier management',
                'Sales and purchase invoicing',
                'Payments and collections',
                'Inventory and warehouse management',
                'Task and team management',
                'Business reporting and dashboards',
                'Role-based permissions and approvals',
                'AI-assisted business workflows',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function breadcrumb(string $name, string $path): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $this->absolute('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $name, 'item' => $this->absolute($path)],
            ],
        ];
    }
}
