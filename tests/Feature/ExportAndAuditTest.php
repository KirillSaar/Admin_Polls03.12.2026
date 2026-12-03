<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\PollResponse;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class ExportAndAuditTest extends TestCase
{
    public function test_csv_export_has_bom_semicolons_and_respects_filters(): void
    {
        $poll = $this->makePoll([], [
            ['type' => 'multiple', 'text' => 'Что едите?', 'options' => ['Суп', 'Салат', 'Пицца'], 'min' => 1, 'max' => 3],
        ]);
        $first = $this->makeLink($poll, ['name' => 'Первая']);
        $second = $this->makeLink($poll, ['name' => 'Вторая']);
        $q = $poll->questions[0];
        $this->addResponse($poll, $first, [$q->id => [$q->options[0]->id, $q->options[2]->id]]);
        $this->addResponse($poll, $second, [$q->id => [$q->options[1]->id]]);

        $this->actingAs($this->analyst());
        $response = $this->get(route('admin.responses.export', ['poll' => $poll->id, 'link_id' => $first->id]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(2, $lines); // заголовок + одно прохождение
        $this->assertStringContainsString('Что едите?', $lines[0]);
        $this->assertStringContainsString('Суп | Пицца', $lines[1]);
        $this->assertStringContainsString(';Первая;', $lines[1]);
        $this->assertStringNotContainsString('Салат', $lines[1]);
    }

    public function test_fake_responses_command_generates_valid_data(): void
    {
        $poll = $this->makePoll([], [
            ['type' => 'single', 'text' => 'Один', 'options' => ['A', 'B']],
            ['type' => 'multiple', 'text' => 'Несколько', 'options' => ['A', 'B', 'C'], 'min' => 2, 'max' => 3],
            ['type' => 'scale', 'text' => 'Шкала', 'scale' => 10],
        ]);

        $this->artisan('polls:fake-responses', ['poll' => $poll->id, 'count' => 120])->assertSuccessful();

        $this->assertSame(120, PollResponse::count());
        [$single, $multiple, $scale] = $poll->questions;
        $this->assertSame(120, DB::table('answer_options')->join('answers', 'answers.id', '=', 'answer_options.answer_id')
            ->where('answers.question_id', $single->id)->count());
        $perAnswer = DB::table('answer_options')->join('answers', 'answers.id', '=', 'answer_options.answer_id')
            ->where('answers.question_id', $multiple->id)->groupBy('answer_options.answer_id')
            ->selectRaw('COUNT(*) as c')->pluck('c');
        $this->assertTrue($perAnswer->every(fn ($c) => $c >= 2 && $c <= 3));
        $this->assertSame(0, DB::table('answers')->where('question_id', $scale->id)
            ->where(fn ($q) => $q->where('value_int', '<', 1)->orWhere('value_int', '>', 10))->count());
    }

    public function test_changes_are_logged_with_only_changed_fields(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.categories.store'), ['title' => 'Старое название']);
        $category = Category::sole();
        $this->put(route('admin.categories.update', $category), ['title' => 'Новое название']);

        $log = AuditLog::where('action', 'updated')->sole();
        $this->assertSame('Category', $log->entity_type);
        $this->assertSame($category->id, $log->entity_id);
        $this->assertSame('admin', $log->user_login);
        $this->assertSame('127.0.0.1', $log->ip);
        $this->assertSame(['title' => 'Старое название', 'title_key' => 'старое название'], $log->old_values);
        $this->assertSame(['title' => 'Новое название', 'title_key' => 'новое название'], $log->new_values);

        $this->assertSame(1, AuditLog::where('action', 'created')->where('entity_type', 'Category')->count());

        $this->get(route('admin.audit.index', ['entity_type' => 'Category']))->assertOk()->assertSee('Новое название');
    }

    public function test_audit_records_cannot_be_changed_or_deleted(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.categories.store'), ['title' => 'Категория']);
        $log = AuditLog::sole();

        try {
            $log->update(['action' => 'deleted']);
            $this->fail('Запись журнала изменилась');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }
}
