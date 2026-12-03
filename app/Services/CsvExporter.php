<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\PollResponse;
use App\Support\Tz;
use Symfony\Component\HttpFoundation\StreamedResponse;


class CsvExporter
{
    public function export(Poll $poll, array $filters): StreamedResponse
    {
        $questions = $poll->questions()->get(['id', 'text', 'position']);
        $filename = 'poll-'.$poll->id.'-responses-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($poll, $filters, $questions) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            $header = ['ID', 'Дата ('.Tz::zone().')', 'Ссылка', 'Код', 'IP', 'User-Agent', 'Длительность', 'Подозрительное', 'Исключено'];
            foreach ($questions as $question) {
                $header[] = $question->text;
            }
            $this->put($out, $header);

            $query = PollResponse::query()->where('poll_id', $poll->id);
            ResponseFilter::apply($query, $filters);

            $query->with(['shortLink', 'answers.options'])
                ->chunkById(500, function ($responses) use ($out, $questions) {
                    foreach ($responses as $response) {
                        $byQuestion = $response->answers->keyBy('question_id');
                        $row = [
                            $response->id,
                            Tz::display($response->submitted_at, 'd.m.Y H:i:s'),
                            $response->shortLink->name.($response->shortLink->trashed() ? ' (удалена)' : ''),
                            $response->shortLink->code,
                            $response->ip,
                            $response->user_agent,
                            $response->durationFormatted(),
                            $response->is_suspicious ? 'да' : 'нет',
                            $response->is_excluded ? 'да' : 'нет',
                        ];
                        foreach ($questions as $question) {
                            $row[] = $byQuestion->get($question->id)?->displayValue() ?? '';
                        }
                        $this->put($out, $row);
                    }
                    flush();
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function put($out, array $row): void
    {
        fputcsv($out, $row, ';', '"', '');
    }
}
