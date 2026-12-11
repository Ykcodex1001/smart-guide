<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Store;
use App\Models\User;
use App\Support\GlbBox;
use App\Support\Media;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Local demo data: three stores with published products. Each product gets a
 * placeholder GLB box with its exact dimensions, so room fitting and the 3D
 * editor can be exercised before real scanned models exist.
 */
class DemoCatalogSeeder extends Seeder
{
    /** store => [phone, wilaya, products: [name, category slug, price DZD, L, W, H cm, rgb]] */
    private const STORES = [
        'Meubles Demo' => ['0500000002', 'Alger', [
            ['Lit double Andalous', 'beds', 85000, 200, 160, 110, [0.55, 0.38, 0.24]],
            ['Armoire 3 portes', 'wardrobes', 98000, 150, 60, 210, [0.85, 0.82, 0.76]],
            ['Table de chevet', 'nightstands', 12000, 45, 40, 55, [0.55, 0.38, 0.24]],
            ['Bureau Atlas', 'desks', 32000, 120, 60, 75, [0.3, 0.3, 0.32]],
        ]],
        'Meubles Oran Prestige' => ['0500000003', 'Oran', [
            ['Canapé 3 places Corniche', 'sofas', 110000, 220, 90, 85, [0.4, 0.45, 0.5]],
            ['Fauteuil Santa Cruz', 'armchairs', 38000, 85, 80, 90, [0.7, 0.6, 0.45]],
            ['Table basse Marbre', 'coffee-tables', 26000, 110, 60, 42, [0.92, 0.92, 0.9]],
            ['Meuble TV Hammam', 'tv-units', 29000, 180, 45, 50, [0.2, 0.2, 0.2]],
        ]],
        'Constantine Bois' => ['0500000004', 'Constantine', [
            ['Lit simple Cirta', 'beds', 42000, 190, 90, 95, [0.65, 0.5, 0.35]],
            ['Commode 6 tiroirs', 'dressers', 36000, 120, 45, 85, [0.65, 0.5, 0.35]],
            ['Étagère murale', 'shelves', 15000, 80, 30, 180, [0.65, 0.5, 0.35]],
            ['Chaise de bureau', 'office-chairs', 14000, 60, 60, 100, [0.15, 0.15, 0.15]],
        ]],
    ];

    public function run(): void
    {
        $categories = Category::pluck('id', 'slug');

        foreach (self::STORES as $storeName => [$phone, $wilaya, $products]) {
            $owner = User::firstOrCreate(['phone' => $phone], [
                'full_name' => $storeName.' (owner)',
                'password' => 'password',
                'role' => 'merchant',
            ]);
            $store = Store::firstOrCreate(['user_id' => $owner->id], [
                'store_name' => $storeName,
                'wilaya' => $wilaya,
                'phone' => $phone,
                'is_active' => true,
            ]);

            foreach ($products as [$name, $slug, $price, $l, $w, $h, $rgb]) {
                if ($store->products()->where('name', $name)->exists()) {
                    continue;
                }

                $product = $store->products()->create([
                    'name' => $name,
                    'category_id' => $categories[$slug],
                    'price' => $price,
                    'length' => $l,
                    'width' => $w,
                    'height' => $h,
                    'scan_status' => 'approved',
                ]);

                $model = "products/{$product->id}/models/placeholder.glb";
                Storage::disk(Media::DISK)->put($model, GlbBox::make($l / 100, $w / 100, $h / 100, $rgb));

                $image = "products/{$product->id}/images/placeholder.svg";
                Storage::disk(Media::DISK)->put($image, $this->placeholderImage($name, $rgb));

                $product->images()->create(['url' => $image]);
                $product->update(['model_3d_url' => $model, 'thumbnail_url' => $image, 'is_published' => true]);
            }
        }
    }

    private function placeholderImage(string $label, array $rgb): string
    {
        [$r, $g, $b] = array_map(fn ($c) => (int) round($c * 255), $rgb);
        $text = htmlspecialchars($label, ENT_XML1);

        return <<<SVG
        <svg xmlns="http://www.w3.org/2000/svg" width="600" height="450" viewBox="0 0 600 450">
          <rect width="600" height="450" fill="#f4f1ec"/>
          <rect x="150" y="140" width="300" height="170" rx="12" fill="rgb({$r},{$g},{$b})"/>
          <text x="300" y="380" font-family="sans-serif" font-size="28" text-anchor="middle" fill="#333">{$text}</text>
        </svg>
        SVG;
    }
}
