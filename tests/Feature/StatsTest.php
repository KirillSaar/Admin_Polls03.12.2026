<?php

namespace Tests\Feature;

use App\Services\StatsService;
use App\Support\Plural;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StatsTest extends TestCase
{
    public function test_largest_remainder_three_single_answers_give_34_33_33(): void
    {
        $poll = $this->makePoll();
        $link = $this->makeLink($poll);
        $question = $poll->questions[0];
        foreach ($question->options as $option) {
            $this->addResponse($poll, $link, [$question->id => [$option->id]]);
        }

        $stats = app(StatsService::class)->build($poll);
        $this->assertSame([34, 33, 33], array_column($stats['questions'][0]['options'], 'percent'));
        $this->assertSame(3, $stats['questions'][0]['answered']);

        $this->actingAs($this->admin())
            ->get(route('admin.stats.show', $poll))
            ->assertOk()
            ->assertSee('Красный – 1 ответ (34 %)')
            ->assertSee('Зелёный – 1 ответ (33 %)');
    }

    public function test_largest_remainder_always_sums_to_100(): void
    {
        // Пример из задания: 38 ответов
        $this->assertSame([26, 53, 13, 8], StatsService::largestRemainder([10, 20, 5, 3]));
        $this->assertSame([0, 0], StatsService::largestRemainder([0, 0]));
        // При равных остатках — преимущество у меньшего порядкового номера
        $this->assertSame([17, 17, 17, 17, 16, 16], StatsService::largestRemainder([1, 1, 1, 1, 1, 1]));
        foreach ([[1, 2], [7, 7, 7], [2, 3, 5, 11]] as $counts) {
            $this->assertSame(100, array_sum(StatsService::largestRemainder($counts)));
        }
    }

    public function test_multiple_scale_text_stats_and_skips_excluding_excluded_responses(): void
    {
        $poll = $this->makePoll([], [
            ['type' => 'multiple', 'text' => 'Что едите?', 'options' => ['Суп', 'Салат', 'Пицца'], 'min' => 1, 'max' => 3],
            ['type' => 'scale', 'text' => 'Оценка', 'scale' => 5, 'required' => false],
            ['type' => 'text', 'text' => 'Комментарий', 'required' => false],
        ]);
        $link = $this->makeLink($poll);
        [$multiple, $scale, $text] = $poll->questions;
        [$soup, $salad] = [$multiple->options[0]->id, $multiple->options[1]->id];

        $this->addResponse($poll, $link, [$multiple->id => [$soup, $salad], $scale->id => 5, $text->id => 'Первый']);
        $this->addResponse($poll, $link, [$multiple->id => [$soup], $scale->id => 4]);
        $this->addResponse($poll, $link, [$multiple->id => [$soup], $scale->id => 2, $text->id => 'Последний']);
        $this->addResponse($poll, $link, [$multiple->id => [$salad], $scale->id => 1, $text->id => 'Исключён'], ['is_excluded' => true]);

        $stats = app(StatsService::class)->build($poll);
        [$m, $s, $t] = $stats['questions'];

        $this->assertSame(3, $stats['total']);
        $this->assertSame([100, 33, 0], array_column($m['options'], 'percent')); // сумма может быть > 100
        $this->assertSame(['1' => 0, '2' => 1, '3' => 0, '4' => 1, '5' => 1], $s['distribution']);
        $this->assertSame(3.67, $s['average']);
        $this->assertSame(4, $s['median']);
        $this->assertSame(0, $s['skipped']);
        $this->assertSame(2, $t['answered']);
        $this->assertSame(1, $t['skipped']);
        $this->assertContains('Последний', $t['latest']);
        $this->assertNotContains('Исключён', $t['latest']);
    }

    public function test_changing_option_text_does_not_change_saved_answers(): void
    {
        $poll = $this->makePoll();
        $link = $this->makeLink($poll);
        $question = $poll->questions[0];
        $this->addResponse($poll, $link, [$question->id => [$question->options[0]->id]]);

        $this->actingAs($this->admin());
        $payload = $this->payloadFromPoll($poll);
        $payload['questions'][0]['text'] = 'Какой цвет лучше?';
        $payload['questions'][0]['options'][0]['text'] = 'Алый';
        $this->put(route('admin.polls.update', $poll), $payload)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('answer_options', ['option_text' => 'Красный']);
        $this->assertDatabaseHas('answers', ['question_text' => 'Ваш любимый цвет?']);

        // Ответы и CSV — текст на момент прохождения
        $this->get(route('admin.responses.index', $poll))->assertSee('Красный')->assertSee('Ваш любимый цвет?');
        $csv = $this->get(route('admin.responses.export', $poll))->streamedContent();
        $this->assertStringContainsString('Красный', $csv);

        // Статистика — актуальные тексты
        $this->get(route('admin.stats.show', $poll))->assertSee('Алый')->assertSee('Какой цвет лучше?');
    }

    public function test_number_of_queries_does_not_depend_on_questions_and_answers(): void
    {
        $small = $this->makePoll([], [['type' => 'single', 'text' => 'Один?', 'options' => ['Да', 'Нет']]]);
        $questions = [];
        for ($i = 1; $i <= 20; $i++) {
            $questions[] = $i % 2
                ? ['type' => 'single', 'text' => "Вопрос $i", 'options' => ['Да', 'Нет', 'Возможно']]
                : ['type' => 'text', 'text' => "Вопрос $i", 'required' => false];
        }
        $big = $this->makePoll(['title' => 'Большой'], $questions);
        $this->artisan('polls:fake-responses', ['poll' => $big->id, 'count' => 30])->assertSuccessful();

        $count = function ($poll) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(StatsService::class)->build($poll->fresh());
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->assertSame($count($small), $count($big));
    }

    public function test_answer_word_is_declined(): void
    {
        $this->assertSame('1 ответ', Plural::answers(1));
        $this->assertSame('3 ответа', Plural::answers(3));
        $this->assertSame('5 ответов', Plural::answers(5));
        $this->assertSame('11 ответов', Plural::answers(11));
        $this->assertSame('21 ответ', Plural::answers(21));
        $this->assertSame('111 ответов', Plural::answers(111));
    }
}
