<?php

namespace Tests\Feature;

use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

class PollManagementTest extends TestCase
{
    public function test_admin_creates_poll_always_as_draft_with_ordered_questions(): void
    {
        $this->actingAs($this->admin());

        // Попытка mass assignment: status=published должен быть проигнорирован
        $this->post(route('admin.polls.store'), $this->pollPayload(['status' => 'published']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $poll = Poll::with('questions.options')->sole();
        $this->assertSame(Poll::DRAFT, $poll->status);
        $this->assertSame(['single', 'multiple', 'scale', 'text'], $poll->questions->pluck('type')->all());
        $this->assertSame([1, 2, 3, 4], $poll->questions->pluck('position')->all());
        $this->assertSame(['Да', 'Нет', 'Не знаю'], $poll->questions[0]->options->pluck('text')->all());
        $this->assertSame(2, $poll->questions[1]->max_choices);
        $this->assertSame(10, $poll->questions[2]->scale_max);
        $this->assertFalse($poll->questions[3]->is_required);
    }

    public function test_period_is_converted_from_variant_timezone_to_utc(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.polls.store'), $this->pollPayload([
            'starts_at' => '2027-03-01T10:00',
            'ends_at' => '2027-03-01T09:00',
        ]))->assertSessionHasErrors('ends_at');

        $this->post(route('admin.polls.store'), $this->pollPayload([
            'starts_at' => '2027-03-01T10:00',
            'ends_at' => '2027-03-02T10:00',
        ]))->assertSessionHasNoErrors();

        // Asia/Bishkek = UTC+6
        $this->assertSame('2027-03-01 04:00:00', Poll::sole()->getRawOriginal('starts_at'));
    }

    public function test_poll_creation_is_rolled_back_entirely_when_any_step_fails(): void
    {
        $this->actingAs($this->admin());
        QuestionOption::creating(function (QuestionOption $option) {
            if ($option->text === 'C') {
                throw new RuntimeException('Сбой при сохранении варианта');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->post(route('admin.polls.store'), $this->pollPayload());
            $this->fail('Ожидалось исключение');
        } catch (RuntimeException $e) {
            $this->assertSame('Сбой при сохранении варианта', $e->getMessage());
        }

        // Первый вопрос и его варианты уже были вставлены, но транзакция откатила всё
        $this->assertDatabaseCount('polls', 0);
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('question_options', 0);
    }

    public function test_question_type_rules_are_validated_with_errors_per_field(): void
    {
        $this->actingAs($this->admin());

        $payload = $this->pollPayload(['questions' => [
            ['type' => 'single', 'text' => 'Мало вариантов', 'options' => [['text' => 'Один']]],
            ['type' => 'multiple', 'text' => 'Плохие min/max', 'min_choices' => 3, 'max_choices' => 2,
                'options' => [['text' => 'A'], ['text' => 'B'], ['text' => 'C']]],
            ['type' => 'scale', 'text' => 'Шкала 1-7', 'scale_max' => 7],
            ['type' => 'single', 'text' => 'Дубликаты', 'options' => [['text' => 'Да'], ['text' => ' да ']]],
            ['type' => 'text', 'text' => 'С вариантами', 'options' => [['text' => 'Лишний']]],
        ]]);

        $this->post(route('admin.polls.store'), $payload)->assertSessionHasErrors([
            'questions.0.options',
            'questions.1.max_choices',
            'questions.2.scale_max',
            'questions.3.options.1.text',
            'questions.4.options',
        ]);

        // Введённые данные сохраняются в форме
        $this->assertSame('Дубликаты', session()->getOldInput('questions.3.text'));
        $this->assertDatabaseCount('polls', 0);
    }

    public function test_poll_needs_at_least_one_question(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.polls.store'), $this->pollPayload(['questions' => []]))
            ->assertSessionHasErrors('questions');
    }

    public function test_draft_allows_full_editing(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll(['status' => Poll::DRAFT]);
        $payload = $this->payloadFromPoll($poll);

        $payload['questions'][0]['type'] = 'multiple';
        $payload['questions'][0]['min_choices'] = 1;
        $payload['questions'][0]['max_choices'] = 3;
        $payload['questions'][0]['options'][] = ['text' => 'Жёлтый'];
        unset($payload['questions'][1]); // удаляем текстовый вопрос
        $payload['questions'][] = ['type' => 'scale', 'text' => 'Новая шкала', 'is_required' => '1', 'scale_max' => 10];

        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasNoErrors();

        $poll->refresh()->load('questions.options');
        $this->assertSame(['multiple', 'scale'], $poll->questions->pluck('type')->all());
        $this->assertCount(4, $poll->questions[0]->options);
    }

    public function test_cannot_add_question_to_published_poll_by_direct_request(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll(['status' => Poll::PUBLISHED]);
        $payload = $this->payloadFromPoll($poll);
        $payload['questions'][] = ['type' => 'text', 'text' => 'Добавленный вопрос', 'is_required' => '0'];

        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasErrors('questions.2');

        $this->assertSame(2, $poll->questions()->count());
        $this->assertDatabaseMissing('questions', ['text' => 'Добавленный вопрос']);
    }

    public function test_published_poll_rejects_structure_changes_but_allows_texts_and_order(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll(['status' => Poll::PUBLISHED]);

        // Смена типа и удаление варианта запрещены
        $payload = $this->payloadFromPoll($poll);
        $payload['questions'][0]['type'] = 'multiple';
        $payload['questions'][0]['min_choices'] = 1;
        $payload['questions'][0]['max_choices'] = 2;
        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasErrors('questions.0.type');

        $payload = $this->payloadFromPoll($poll);
        array_pop($payload['questions'][0]['options']);
        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasErrors('questions.0.options');

        $payload = $this->payloadFromPoll($poll);
        $payload['questions'][1]['is_required'] = '1';
        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasErrors('questions.1.is_required');

        // Тексты и порядок — можно
        $payload = $this->payloadFromPoll($poll);
        $payload['questions'][0]['text'] = 'Какой цвет вам нравится?';
        $payload['questions'][0]['options'][0]['text'] = 'Алый';
        $payload['questions'] = array_reverse($payload['questions']);
        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasNoErrors();

        $poll->refresh()->load('questions.options');
        $this->assertSame(['text', 'single'], $poll->questions->pluck('type')->all());
        $this->assertSame('Какой цвет вам нравится?', $poll->questions[1]->text);
        $this->assertSame('Алый', $poll->questions[1]->options[0]->text);
    }

    public function test_poll_with_answers_allows_only_texts(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll();
        $link = $this->makeLink($poll);
        $this->addResponse($poll, $link, [$poll->questions[0]->id => [$poll->questions[0]->options[0]->id]]);
        $otherCategory = $this->category('Спорт и здоровье');

        $payload = $this->payloadFromPoll($poll);
        $payload['category_id'] = $otherCategory->id;
        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasErrors('category_id');

        $payload = $this->payloadFromPoll($poll);
        $payload['questions'] = array_reverse($payload['questions']);
        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasErrors('questions');

        $payload = $this->payloadFromPoll($poll);
        $payload['title'] = 'Новый заголовок';
        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasNoErrors();
        $this->assertSame('Новый заголовок', $poll->fresh()->title);
    }

    public function test_copy_creates_draft_with_numbered_titles_without_links(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll(['title' => 'Опрос']);
        $this->makeLink($poll);

        $this->post(route('admin.polls.copy', $poll))->assertSessionHas('success');
        $this->post(route('admin.polls.copy', $poll))->assertSessionHas('success');

        $titles = Poll::orderBy('id')->pluck('title')->all();
        $this->assertSame(['Опрос', 'Опрос (копия)', 'Опрос (копия 2)'], $titles);

        $copy = Poll::where('title', 'Опрос (копия)')->with('questions.options')->sole();
        $this->assertSame(Poll::DRAFT, $copy->status);
        $this->assertCount(2, $copy->questions);
        $this->assertSame(['Красный', 'Зелёный', 'Синий'], $copy->questions[0]->options->pluck('text')->all());
        $this->assertSame(0, $copy->shortLinks()->count());
    }

    public function test_status_transitions(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll(['status' => Poll::DRAFT]);

        $this->post(route('admin.polls.status', $poll), ['status' => 'published'])->assertSessionHasNoErrors();
        $this->assertSame(Poll::PUBLISHED, $poll->fresh()->status);

        $this->post(route('admin.polls.status', $poll), ['status' => 'draft'])->assertSessionHasErrors('status');

        $this->post(route('admin.polls.status', $poll), ['status' => 'closed'])->assertSessionHasNoErrors();
        $this->assertSame(Poll::CLOSED, $poll->fresh()->status);

        // Закрытый с прошедшей датой окончания снова опубликовать нельзя
        $poll->forceFill(['ends_at' => Carbon::now()->subDay()])->saveQuietly();
        $this->post(route('admin.polls.status', $poll), ['status' => 'published'])->assertSessionHasErrors('status');
        $this->assertSame(Poll::CLOSED, $poll->fresh()->status);

        $poll->forceFill(['ends_at' => null])->saveQuietly();
        $this->post(route('admin.polls.status', $poll), ['status' => 'published'])->assertSessionHasNoErrors();
        $this->assertSame(Poll::PUBLISHED, $poll->fresh()->status);
    }

    public function test_poll_with_invalid_question_cannot_be_published(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll(['status' => Poll::DRAFT], [
            ['type' => 'single', 'text' => 'Только один вариант', 'options' => ['Да']],
        ]);

        $this->post(route('admin.polls.status', $poll), ['status' => 'published'])->assertSessionHasErrors('status');
        $this->assertSame(Poll::DRAFT, $poll->fresh()->status);
    }

    public function test_list_filters_are_kept_in_url_and_pagination(): void
    {
        $this->actingAs($this->admin());
        $category = $this->category('IT и технологии');
        for ($i = 1; $i <= 12; $i++) {
            $this->makePoll(['title' => "Опрос $i", 'category_id' => $category->id]);
        }
        $this->makePoll(['title' => 'Черновик', 'status' => Poll::DRAFT]);

        $response = $this->get(route('admin.polls.index', ['status' => 'published', 'category_id' => $category->id, 'search' => 'Опрос']));

        $response->assertOk()
            ->assertViewHas('polls', fn ($polls) => $polls->total() === 12 && $polls->count() === 10)
            ->assertDontSee('Черновик</a>', false);
        // Ссылка на 2-ю страницу содержит фильтры
        $response->assertSee('status=published', false)->assertSee('category_id='.$category->id, false);
    }

    public function test_deleted_poll_is_in_trash_and_its_short_links_stop_working(): void
    {
        $this->actingAs($this->admin());
        $poll = $this->makePoll();
        $link = $this->makeLink($poll);

        $this->delete(route('admin.polls.destroy', $poll))->assertSessionHas('success');

        $this->assertSoftDeleted($poll);
        $this->get(route('admin.polls.trash'))->assertOk()->assertSee('Тестовый опрос');
        $this->get(route('admin.responses.index', $poll))->assertOk();
        $this->get(route('admin.stats.show', $poll))->assertOk();
        $this->get('/'.$link->code)->assertStatus(410);
    }
}
