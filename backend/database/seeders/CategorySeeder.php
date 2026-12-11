<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /** slug => [en, fr, ar, children] */
    private const TREE = [
        'bedroom' => ['Bedroom', 'Chambre à coucher', 'غرفة النوم', [
            'beds' => ['Beds', 'Lits', 'أسرّة'],
            'wardrobes' => ['Wardrobes', 'Armoires', 'خزائن'],
            'nightstands' => ['Nightstands', 'Tables de chevet', 'طاولات جانبية'],
            'dressers' => ['Dressers', 'Commodes', 'تسريحات'],
        ]],
        'living-room' => ['Living Room', 'Salon', 'غرفة الجلوس', [
            'sofas' => ['Sofas', 'Canapés', 'أرائك'],
            'armchairs' => ['Armchairs', 'Fauteuils', 'كراسي بذراعين'],
            'coffee-tables' => ['Coffee Tables', 'Tables basses', 'طاولات قهوة'],
            'tv-units' => ['TV Units', 'Meubles TV', 'طاولات تلفاز'],
        ]],
        'dining-room' => ['Dining Room', 'Salle à manger', 'غرفة الطعام', [
            'dining-tables' => ['Tables', 'Tables', 'طاولات'],
            'chairs' => ['Chairs', 'Chaises', 'كراسي'],
            'buffets' => ['Buffets', 'Buffets', 'بوفيهات'],
        ]],
        'office' => ['Office', 'Bureau', 'مكتب', [
            'desks' => ['Desks', 'Bureaux', 'مكاتب'],
            'office-chairs' => ['Office Chairs', 'Chaises de bureau', 'كراسي مكتب'],
            'shelves' => ['Shelves', 'Étagères', 'رفوف'],
        ]],
        'kitchen' => ['Kitchen', 'Cuisine', 'مطبخ', []],
    ];

    public function run(): void
    {
        foreach (self::TREE as $slug => [$en, $fr, $ar, $children]) {
            $parent = $this->upsert($slug, $en, $fr, $ar);
            foreach ($children as $childSlug => [$cen, $cfr, $car]) {
                $this->upsert($childSlug, $cen, $cfr, $car, $parent->id);
            }
        }
    }

    private function upsert(string $slug, string $en, string $fr, string $ar, ?int $parentId = null): Category
    {
        return Category::updateOrCreate(['slug' => $slug], [
            'name' => $en,
            'name_translations' => ['en' => $en, 'fr' => $fr, 'ar' => $ar],
            'parent_id' => $parentId,
        ]);
    }
}
