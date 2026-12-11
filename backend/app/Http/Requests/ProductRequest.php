<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Create (POST) or update (PUT) a product. Dimensions in cm, price in DZD. */
class ProductRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:150'],
            'category_id' => [$required, 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => [$required, 'numeric', 'min:0', 'max:99999999'],
            'length' => [$required, 'numeric', 'gt:0', 'max:2000'],
            'width' => [$required, 'numeric', 'gt:0', 'max:2000'],
            'height' => [$required, 'numeric', 'gt:0', 'max:1000'],
            'show_stock' => ['sometimes', 'boolean'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'images' => ['sometimes', 'array', 'max:10'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
