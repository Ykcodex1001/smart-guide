<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * The description of a piece of furniture used by the 3D builder
 * (render/furniture/spec_schema.json): written by Claude from photos and/or
 * by the merchant in the questionnaire. One schema, shared with Python.
 */
final class FurnitureSpec
{
    /** Catalog category -> builder type (same table as scanpipe/describe.py). */
    public const CATEGORY_TYPES = [
        'sofas' => 'sofa', 'armchairs' => 'armchair', 'beds' => 'bed', 'wardrobes' => 'wardrobe',
        'nightstands' => 'nightstand', 'dressers' => 'dresser', 'buffets' => 'sideboard', 'tv-units' => 'tv_unit',
        'desks' => 'desk', 'dining-tables' => 'dining_table', 'coffee-tables' => 'coffee_table', 'shelves' => 'shelf',
    ];

    public const FIELDS = ['shape', 'count', 'rows', 'main_material', 'main_color', 'secondary_material', 'secondary_color', 'legs', 'handles'];

    public static function schema(): array
    {
        static $schema;

        return $schema ??= json_decode(file_get_contents(base_path('../render/furniture/spec_schema.json')), true);
    }

    public static function enum(string $field): array
    {
        return self::schema()['properties'][$field]['enum'] ?? [];
    }

    public static function typeFor(?string $categorySlug): ?string
    {
        return self::CATEGORY_TYPES[$categorySlug] ?? null;
    }

    /** Validation rules for the questionnaire, under $prefix (e.g. "spec."). */
    public static function rules(string $prefix = ''): array
    {
        $hex = 'regex:/^#[0-9a-fA-F]{6}$/';

        return [
            rtrim($prefix, '.') => ['required', 'array'],
            $prefix.'shape' => ['required', Rule::in(self::enum('shape'))],
            $prefix.'count' => ['required', 'integer', 'between:1,12'],
            $prefix.'rows' => ['required', 'integer', 'between:1,8'],
            $prefix.'main_material' => ['required', Rule::in(self::enum('main_material'))],
            $prefix.'main_color' => ['required', $hex],
            $prefix.'secondary_material' => ['required', Rule::in(self::enum('secondary_material'))],
            $prefix.'secondary_color' => ['required', $hex],
            $prefix.'legs' => ['required', Rule::in(self::enum('legs'))],
            $prefix.'handles' => ['required', Rule::in(self::enum('handles'))],
        ];
    }

    /** A complete spec for the builder from the merchant's answers (type from the category). */
    public static function fromAnswers(array $answers, string $type, ?array $previous = null): array
    {
        $spec = array_merge($previous ?? [], array_intersect_key($answers, array_flip(self::FIELDS)));
        $spec['type'] = $type;
        $spec['count'] = (int) $spec['count'];
        $spec['rows'] = (int) $spec['rows'];
        $spec['main_color'] = strtolower($spec['main_color']);
        $spec['secondary_color'] = strtolower($spec['secondary_color']);
        $spec['matches_category'] = true;
        $spec['summary'] ??= '';
        $spec['confidence'] = 1.0; // the merchant checked it
        $spec['edited_by_merchant'] = true;

        return $spec;
    }
}
