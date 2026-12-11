<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    /** Top-level categories with their sub-categories. */
    public function index(): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            Category::whereNull('parent_id')->with('children')->orderBy('id')->get()
        );
    }
}
