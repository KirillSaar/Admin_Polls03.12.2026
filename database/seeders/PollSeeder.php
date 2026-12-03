<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Poll;
use App\Services\ShortLinkService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PollSeeder extends Seeder
{
    public function run(ShortLinkService $links): void
    {
        $items = json_decode(file_get_contents(base_path('media/polls.json')), true, flags: JSON_THROW_ON_ERROR);
        $categories = Category::pluck('id', 'title');

        foreach ($items as $item) {
            DB::transaction(function () use ($item, $categories, $links) {
                $poll = new Poll([
                    'title' => $item['title'],
                    'description' => $item['description'],
                    'category_id' => $categories[$item['category']],
                    'starts_at' => $item['starts_at'] ? Carbon::parse($item['starts_at'])->utc() : null,
                    'ends_at' => $item['ends_at'] ? Carbon::parse($item['ends_at'])->utc() : null,
                ]);
                $poll->status = $item['status'];
                $poll->save();

                foreach ($item['questions'] as $i => $q) {
                    $question = $poll->questions()->create([
                        'type' => $q['type'],
                        'text' => $q['text'],
                        'is_required' => $q['required'] ?? true,
                        'position' => $i + 1,
                        'min_choices' => $q['min_choices'] ?? null,
                        'max_choices' => $q['max_choices'] ?? null,
                        'scale_max' => $q['scale_max'] ?? null,
                    ]);
                    foreach ($q['options'] ?? [] as $j => $text) {
                        $question->options()->create(['text' => $text, 'position' => $j + 1]);
                    }
                }

                if ($poll->status !== Poll::DRAFT) {
                    $link = $links->create($poll, ['name' => 'Основная ссылка']);
                    $this->command?->info("«{$poll->title}»: {$link->url()}");
                }
            });
        }
    }
}
