<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    public function test_admin_creates_category_with_trimmed_title(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.categories.store'), ['title' => '  Музыка  '])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('categories', ['title' => 'Музыка', 'title_key' => 'музыка']);
    }

    public function test_title_is_unique_ignoring_case_and_surrounding_spaces(): void
    {
        $this->actingAs($this->admin());
        Category::create(['title' => 'Спорт']);

        $this->post(route('admin.categories.store'), ['title' => ' спорт '])->assertSessionHasErrors('title');
        $this->post(route('admin.categories.store'), ['title' => 'СПОРТ'])->assertSessionHasErrors('title');
        $this->post(route('admin.categories.store'), ['title' => 'Сп'])->assertSessionHasErrors('title'); // min 3

        $this->assertSame(1, Category::count());
    }

    public function test_cannot_delete_category_with_polls_including_soft_deleted(): void
    {
        $this->actingAs($this->admin());
        $category = $this->category('Питание');
        $poll = $this->makePoll(['category_id' => $category->id]);
        $poll->delete(); // мягкое удаление

        $this->delete(route('admin.categories.destroy', $category))
            ->assertSessionHas('error', fn ($m) => str_contains($m, '1 опрос'));

        $this->assertDatabaseHas('categories', ['id' => $category->id]);

        // Ограничение продублировано в БД: ON DELETE RESTRICT
        $this->expectException(QueryException::class);
        DB::table('categories')->where('id', $category->id)->delete();
    }

    public function test_empty_category_can_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $category = $this->category('Пустая');

        $this->delete(route('admin.categories.destroy', $category))->assertSessionHas('success');

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_list_shows_poll_count_without_deleted_polls(): void
    {
        $this->actingAs($this->admin());
        $this->makePoll();
        $this->makePoll(['title' => 'Второй'])->delete();

        $this->get(route('admin.categories.index'))
            ->assertOk()
            ->assertViewHas('categories', fn ($categories) => $categories->first()->polls_count === 1);
    }
}
