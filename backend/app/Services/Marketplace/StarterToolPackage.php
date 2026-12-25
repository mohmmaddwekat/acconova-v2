<?php

namespace App\Services\Marketplace;

/**
 * A minimal tool that already passes every check, to start a new tool from.
 */
class StarterToolPackage
{
    /**
     * @return string path of a temporary ZIP file the caller should delete after sending
     */
    public function build(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tool');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', (string) json_encode([
            'slug' => 'my-first-tool',
            'name' => ['en' => 'My first tool', 'ar' => 'أداتي الأولى'],
            'description' => ['en' => 'Shows open invoices.', 'ar' => 'تعرض الفواتير المفتوحة.'],
            'version' => '1.0.0',
            'entrypoint' => 'dist/index.js',
            'app_min_version' => '3.8.0',
            'systems' => ['ais'],
            'permissions' => ['read_invoices'],
            'features' => [['key' => 'basic', 'name' => ['en' => 'Basic view', 'ar' => 'العرض الأساسي']]],
            'feature_gates' => ['invoices.list' => 'basic'],
            'plans' => [['key' => 'free', 'name' => ['en' => 'Free', 'ar' => 'مجاني'], 'billing_type' => 'free', 'features' => ['basic']]],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('dist/index.js', (string) file_get_contents(resource_path('marketplace/starter-index.js')));
        $zip->close();

        return $path;
    }
}
