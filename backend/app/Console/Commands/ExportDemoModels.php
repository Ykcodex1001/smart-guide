<?php

namespace App\Console\Commands;

use App\Support\GlbFurniture;
use Database\Seeders\DemoCatalog;
use Illuminate\Console\Command;

/** Writes the demo furniture models and a manifest, for rendering catalog photos. */
class ExportDemoModels extends Command
{
    protected $signature = 'demo:export-models {dir}';

    protected $description = 'Export demo product GLB models and manifest.json (used by tools/render-demo-images.mjs)';

    public function handle(): int
    {
        $dir = rtrim($this->argument('dir'), '/');
        @mkdir($dir, 0775, true);
        $manifest = ['products' => [], 'stores' => []];
        foreach (DemoCatalog::PRODUCTS as $key => [$store, $name, $slug, , $l, $w, $h, $palette]) {
            file_put_contents("$dir/$key.glb", GlbFurniture::make($slug, $l / 100, $w / 100, $h / 100, $palette));
            $manifest['products'][] = ['key' => $key, 'store' => $store, 'file' => "$key.glb"];
        }
        foreach (DemoCatalog::STORES as $key => $s) {
            $manifest['stores'][] = ['key' => $key, 'logo' => $s['logo'], 'color' => $s['color'],
                'products' => array_keys(array_filter(DemoCatalog::PRODUCTS, fn ($p) => $p[0] === $key))];
        }
        file_put_contents("$dir/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT));
        $this->info(count($manifest['products']).' models written to '.$dir);

        return self::SUCCESS;
    }
}
