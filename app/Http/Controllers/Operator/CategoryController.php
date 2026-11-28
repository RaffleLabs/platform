<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Operator $operator): Response
    {
        return Inertia::render('operator/categories', [
            'categories' => Category::withCount('competitions')->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'sort_order']),
        ]);
    }

    public function store(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        Category::create(['name' => $data['name'], 'slug' => $this->slug($data['name']), 'sort_order' => (int) Category::max('sort_order') + 1]);

        return back()->with('success', 'Category added.');
    }

    public function update(Request $request, Operator $operator, Category $category): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40'], 'sort_order' => ['required', 'integer', 'min:0', 'max:1000']]);
        $category->update(['name' => $data['name'], 'sort_order' => $data['sort_order'], 'slug' => $this->slug($data['name'], $category->id)]);

        return back()->with('success', 'Category saved.');
    }

    public function destroy(Operator $operator, Category $category): RedirectResponse
    {
        $category->delete(); // competitions keep running, uncategorised (nullOnDelete)

        return back()->with('success', 'Category removed.');
    }

    private function slug(string $name, ?int $ignore = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        for ($i = 2; Category::where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
