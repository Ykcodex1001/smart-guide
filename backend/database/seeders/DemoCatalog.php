<?php

namespace Database\Seeders;

/**
 * Demo stores and products (prices in DZD are demo values, dimensions in cm).
 * Every product has a real 3D model in database/seeders/demo/models/<key>.glb
 * (front +Z, origin bottom-center) at the dimensions below, and photos in
 * database/seeders/demo/products: <key>.jpg (catalog photo, GM3 products) and
 * <key>.png (studio render of the model). See demo/CREDITS.md.
 */
final class DemoCatalog
{
    public const WALNUT = [0.42, 0.27, 0.16];
    public const OAK = [0.70, 0.52, 0.33];
    public const WHITE = [0.93, 0.92, 0.89];
    public const GRAPHITE = [0.22, 0.22, 0.23];

    public const STORES = [
        'demo' => ['name' => 'Meubles Demo', 'phone' => '0500000002', 'wilaya' => 'Alger', 'logo' => 'MD', 'color' => '#2f3a45',
            'description' => 'Chambres et bureaux en bois massif, fabriqués à Alger.'],
        'oran' => ['name' => 'Meubles Oran Prestige', 'phone' => '0500000003', 'wilaya' => 'Oran', 'logo' => 'OP', 'color' => '#8a5a3c',
            'description' => 'Salons modernes et meubles TV, livraison dans l’Ouest.'],
        'cirta' => ['name' => 'Constantine Bois', 'phone' => '0500000004', 'wilaya' => 'Constantine', 'logo' => 'CB', 'color' => '#4f6b4f',
            'description' => 'Ébénisterie traditionnelle de Constantine depuis 1987.'],
        // GM3 Meubles & Fourniture (gm3dz.com): photos and names from its catalog.
        'gm3' => ['name' => 'GM3 Meubles & Fourniture', 'phone' => '0500000005', 'store_phone' => '0550377958', 'wilaya' => 'Alger', 'logo' => 'GM3', 'color' => '#2a2925',
            'description' => 'Fabricant algérien de mobilier : salons, fauteuils, chambres, tables et mobilier sur mesure.'],
    ];

    /** Fallback colors for the procedural model when a model file is missing. */
    public const GENERIC = ['main' => self::OAK, 'fabric' => [0.86, 0.84, 0.80], 'accent' => self::WHITE];

    /**
     * key => [store, name, category, price, L, W, H, palette]. L/W/H are the
     * real sizes of models/<key>.glb. Prices are demo values.
     */
    public const PRODUCTS = [
        'lit-andalous' => ['demo', 'Lit Andalous', 'beds', 85000, 170, 216, 105, self::GENERIC],
        'armoire-3p' => ['demo', 'Armoire 3 portes', 'wardrobes', 98000, 150, 62, 210, self::GENERIC],
        'chevet' => ['demo', 'Table de chevet', 'nightstands', 12000, 45, 42, 50, self::GENERIC],
        'bureau-atlas' => ['demo', 'Bureau Atlas', 'desks', 32000, 120, 60, 75, self::GENERIC],
        'canape-corniche' => ['oran', 'Canapé Corniche', 'sofas', 110000, 220, 92, 80, self::GENERIC],
        'canape-sage' => ['oran', 'Canapé Sauge', 'sofas', 98000, 190, 90, 78, self::GENERIC],
        'canape-velours' => ['oran', 'Canapé Velours Glam', 'sofas', 135000, 219, 102, 79, self::GENERIC],
        'fauteuil-santa-cruz' => ['oran', 'Fauteuil Santa Cruz', 'armchairs', 38000, 82, 99, 102, self::GENERIC],
        'fauteuil-sheen' => ['oran', 'Fauteuil Sheen', 'armchairs', 36000, 83, 57, 69, self::GENERIC],
        'table-basse-marbre' => ['oran', 'Table basse Marbre', 'coffee-tables', 26000, 130, 130, 49, self::GENERIC],
        'meuble-tv-hammam' => ['oran', 'Meuble TV Hammam', 'tv-units', 29000, 244, 52, 68, self::GENERIC],
        'lit-cirta' => ['cirta', 'Lit simple Cirta', 'beds', 42000, 100, 206, 90, self::GENERIC],
        'commode-6t' => ['cirta', 'Commode 6 tiroirs', 'dressers', 36000, 120, 47, 85, self::GENERIC],
        'etagere' => ['cirta', 'Étagère cubes', 'shelves', 15000, 108, 37, 156, self::GENERIC],
        'chaise-bureau' => ['cirta', 'Fauteuil pivotant', 'office-chairs', 24000, 101, 119, 117, self::GENERIC],
        'table-manger' => ['cirta', 'Table à manger Kasbah', 'dining-tables', 45000, 160, 90, 76, self::GENERIC],
        'chaise-kasbah' => ['cirta', 'Chaise Kasbah', 'chairs', 7000, 43, 58, 97, self::GENERIC],
        'buffet-kasbah' => ['cirta', 'Buffet Kasbah', 'buffets', 40000, 160, 46, 80, self::GENERIC],
        'gm3-beige-channel-bed' => ['gm3', 'Lit Canal beige', 'beds', 95000, 180, 218, 130, self::GENERIC],
        'gm3-grey-channel-bed' => ['gm3', 'Lit Canal gris', 'beds', 98000, 180, 218, 140, self::GENERIC],
        'gm3-emerald-velvet-bed' => ['gm3', 'Lit velours émeraude', 'beds', 105000, 180, 218, 120, self::GENERIC],
        'gm3-cream-cloud-bed' => ['gm3', 'Lit Nuage crème', 'beds', 120000, 190, 225, 103, self::GENERIC],
        'gm3-mustard-cloud-bed' => ['gm3', 'Lit Nuage moutarde', 'beds', 120000, 190, 225, 103, self::GENERIC],
        'gm3-black-cloud-bed' => ['gm3', 'Lit Nuage noir', 'beds', 120000, 190, 225, 103, self::GENERIC],
        'gm3-cream-wardrobe' => ['gm3', 'Armoire crème', 'wardrobes', 78000, 100, 63, 220, self::GENERIC],
        'gm3-six-door-wardrobe' => ['gm3', 'Armoire 6 portes', 'wardrobes', 165000, 270, 63, 240, self::GENERIC],
        'gm3-gold-leg-nightstands' => ['gm3', 'Chevets pieds dorés', 'nightstands', 18000, 50, 42, 55, self::GENERIC],
        'gm3-led-nightstand' => ['gm3', 'Chevet LED', 'nightstands', 22000, 55, 42, 58, self::GENERIC],
        'gm3-boucle-armchair' => ['gm3', 'Fauteuil Bouclette', 'armchairs', 42000, 90, 90, 78, self::GENERIC],
        'gm3-scallop-armchair' => ['gm3', 'Fauteuil Coquillage terracotta', 'armchairs', 39000, 90, 90, 78, self::GENERIC],
        'gm3-pebble-sofa' => ['gm3', 'Fauteuil Galet', 'sofas', 115000, 190, 90, 78, self::GENERIC],
        'gm3-marble-nesting-tables' => ['gm3', 'Tables basses rondes gigognes effet marbre', 'coffee-tables', 32000, 100, 98, 42, self::GENERIC],
        'gm3-oval-dining-table' => ['gm3', 'Table à manger ovale', 'dining-tables', 85000, 180, 95, 76, self::GENERIC],
        'gm3-walnut-tv-wall' => ['gm3', 'Meuble TV mural noyer', 'tv-units', 68000, 220, 42, 50, self::GENERIC],
        'gm3-two-tone-desk' => ['gm3', 'Bureau bicolore', 'desks', 38000, 120, 63, 76, self::GENERIC],
        'gm3-white-led-vanity' => ['gm3', 'Coiffeuse blanche LED', 'dressers', 55000, 120, 46, 165, self::GENERIC],
    ];

    public const DESCRIPTIONS = [
        'lit-andalous' => 'Lit plateforme en chêne, tête de lit en lin sable.',
        'armoire-3p' => 'Armoire en chêne clair, trois portes et longues poignées noires.',
        'chevet' => 'Chevet en chêne, deux tiroirs, pieds fuselés.',
        'bureau-atlas' => 'Plateau chêne, piètement métal noir et tiroir.',
        'canape-corniche' => 'Canapé 3 places en lin sable, coussins généreux, pieds chêne.',
        'canape-sage' => 'Canapé 3 places compact en lin vert sauge.',
        'canape-velours' => 'Canapé incurvé en velours bleu nuit, pieds métal fins.',
        'fauteuil-santa-cruz' => 'Cuir noir et cadre en chêne massif.',
        'fauteuil-sheen' => 'Assise large capitonnée en tissu corail, pieds bois.',
        'table-basse-marbre' => 'Plateau rond effet marbre sur piètement métal ruban.',
        'meuble-tv-hammam' => 'Meuble TV bas, façades cannelées et pieds métal.',
        'lit-cirta' => 'Lit 1 place en noyer, tête de lit en lin gris.',
        'commode-6t' => 'Commode en noyer, six tiroirs, poignées noires.',
        'etagere' => 'Bibliothèque à cases en pin, trois bacs en tissu.',
        'chaise-bureau' => 'Fauteuil pivotant cuir et coque bois, base aluminium.',
        'table-manger' => 'Table 6 personnes en chêne, pieds fuselés.',
        'chaise-kasbah' => 'Chaise de salle à manger capitonnée en cuir.',
        'buffet-kasbah' => 'Buffet en noyer, portes cannelées, pieds métal.',
        'gm3-beige-channel-bed' => 'Haute tête de lit à surpiqûres verticales en tissu beige.',
        'gm3-grey-channel-bed' => 'Tête et pied de lit à surpiqûres verticales en velours gris.',
        'gm3-emerald-velvet-bed' => 'Tête de lit festonnée à surpiqûres en velours émeraude.',
        'gm3-cream-cloud-bed' => 'Base matelassée bombée et haute tête de lit à surpiqûres, en crème.',
        'gm3-mustard-cloud-bed' => 'Lit Nuage matelassé bombé en tissu moutarde.',
        'gm3-black-cloud-bed' => 'Tête de lit et cadre matelassés bombés en noir.',
        'gm3-cream-wardrobe' => 'Grande armoire crème avec poignées noires verticales.',
        'gm3-six-door-wardrobe' => 'Armoire blanche 6 portes, longues poignées bois et rangements hauts.',
        'gm3-gold-leg-nightstands' => 'Chevets laqués blancs, boutons ronds et pieds dorés.',
        'gm3-led-nightstand' => 'Chevet blanc deux tiroirs avec éclairage LED en dessous.',
        'gm3-boucle-armchair' => 'Fauteuil arrondi et enveloppant en bouclette blanche.',
        'gm3-scallop-armchair' => 'Fauteuil à dossier coquillage en tissu terracotta, pieds fuselés en bois.',
        'gm3-pebble-sofa' => 'Long canapé arrondi crème avec coussins boules.',
        'gm3-marble-nesting-tables' => 'Deux plateaux ronds effet marbre, dont un avec tiroir pivotant, sur bases en métal noir.',
        'gm3-oval-dining-table' => 'Table ovale effet pierre sur pied cannelé en bois, avec six chaises en bouclette.',
        'gm3-walnut-tv-wall' => 'Meuble TV suspendu, panneaux muraux cannelés noyer et rangements hauts.',
        'gm3-two-tone-desk' => 'Bureau crème plateau bois, tiroirs et étagères ouvertes.',
        'gm3-white-led-vanity' => 'Coiffeuse blanche, miroir rond rétroéclairé et pouf.',
    ];

    public static function dir(string $path = ''): string
    {
        return database_path('seeders/demo'.($path !== '' ? '/'.$path : ''));
    }
}
