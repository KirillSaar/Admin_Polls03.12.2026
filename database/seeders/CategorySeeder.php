<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $items = json_decode(file_get_contents(base_path('media/categories.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($items as $item) {
            Category::create(['title' => $item['title']]);
        }
    }
}
