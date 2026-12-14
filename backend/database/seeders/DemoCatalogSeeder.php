<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Store;
use App\Models\User;
use App\Support\GlbFurniture;
use App\Support\Media;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Local demo data: three stores with published products, each with a real
 * 3D model (Poly Haven, CC0) and a cut-out photo of the same piece.
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $categories = Category::pluck('id', 'slug');
        $disk = Storage::disk(Media::DISK);
        $stores = [];

        foreach (DemoCatalog::STORES as $key => $s) {
            $owner = User::firstOrCreate(['phone' => $s['phone']], [
                'full_name' => $s['name'].' (owner)',
                'password' => 'password',
                'role' => 'merchant',
            ]);
            $store = Store::firstOrNew(['user_id' => $owner->id]);
            $store->fill(['store_name' => $s['name'], 'wilaya' => $s['wilaya'], 'phone' => $s['store_phone'] ?? $s['phone'], 'description' => $s['description'], 'is_active' => true]);
            foreach (['logo' => "stores/$key-logo.png", 'cover_image' => "stores/$key-cover.jpg"] as $field => $file) {
                if (is_file(DemoCatalog::dir($file))) {
                    $disk->put("stores/demo/$key-".basename($file), file_get_contents(DemoCatalog::dir($file)));
                    $store->{$field} = "stores/demo/$key-".basename($file);
                }
            }
            $store->save();
            $stores[$key] = $store;
        }

        foreach (DemoCatalog::PRODUCTS as $key => [$storeKey, $name, $slug, $price, $l, $w, $h, $palette]) {
            $store = $stores[$storeKey];
            $product = $store->products()->updateOrCreate(['name' => $name], [
                'category_id' => $categories[$slug],
                'price' => $price,
                'length' => $l,
                'width' => $w,
                'height' => $h,
                'scan_status' => 'approved',
                'description' => DemoCatalog::DESCRIPTIONS[$key] ?? null,
            ]);

            $model = "products/{$product->id}/models/demo.glb";
            $real = DemoCatalog::dir("models/$key.glb");
            $disk->put($model, is_file($real) ? file_get_contents($real) : GlbFurniture::make($slug, $l / 100, $w / 100, $h / 100, $palette));

            $product->images()->delete();
            foreach (["$key.jpg", "$key.png"] as $i => $file) {
                $photo = DemoCatalog::dir("products/$file");
                if (is_file($photo)) {
                    $path = "products/{$product->id}/images/$file";
                    $disk->put($path, file_get_contents($photo));
                    $product->images()->create(['url' => $path, 'sort_order' => $i]);
                }
            }
            if (! $product->images()->exists()) {
                $path = "products/{$product->id}/images/placeholder.png";
                $disk->put($path, $this->placeholder($name, $palette['main']));
                $product->images()->create(['url' => $path]);
            }

            $product->update(['model_3d_url' => $model, 'thumbnail_url' => $product->images()->value('url'), 'is_published' => true]);
        }
    }

    /** Plain PNG when the rendered photos are not available. */
    private function placeholder(string $label, array $rgb): string
    {
        $img = imagecreatetruecolor(600, 450);
        imagefill($img, 0, 0, imagecolorallocate($img, 241, 239, 235));
        [$r, $g, $b] = array_map(fn ($c) => (int) round($c * 255), $rgb);
        imagefilledrectangle($img, 180, 150, 420, 300, imagecolorallocate($img, $r, $g, $b));
        imagestring($img, 5, 300 - strlen($label) * 4.5, 360, $label, imagecolorallocate($img, 60, 60, 60));
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return ob_get_clean();
    }
}
