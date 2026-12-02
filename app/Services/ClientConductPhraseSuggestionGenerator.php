<?php

namespace App\Services;

use App\Models\ClientConductPhrase;
use App\Models\ClientConductPhraseSuggestion;
use App\Models\TicketMisuseReport;

class ClientConductPhraseSuggestionGenerator
{
    private const MINIMUM_REPORTING_TICKETS = 2;

    private const MINIMUM_WORDS = 2;

    private const MAXIMUM_WORDS = 4;

    private const STOP_WORDS = [
        'a', 'about', 'an', 'and', 'are', 'as', 'at', 'be', 'been', 'but',
        'by', 'can', 'could', 'did', 'do', 'does', 'for', 'from', 'had',
        'has', 'have', 'he', 'her', 'here', 'how', 'i', 'if', 'in', 'is',
        'it', 'its', 'me', 'my', 'of', 'on', 'or', 'our', 'please', 'she',
        'so', 'that', 'the', 'their', 'them', 'then', 'there', 'they',
        'this', 'to', 'us', 'was', 'we', 'were', 'what', 'when', 'where',
        'which', 'who', 'will', 'with', 'would', 'you', 'your',
    ];

    public function __construct(private ClientConductScreening $conductScreening) {}

    public function refreshFromReviewedReports(): void
    {
        $reports = TicketMisuseReport::query()
            ->whereHas('ticket')
            ->where('status', 'reviewed')
            ->whereIn('action', ['warn', 'block'])
            ->whereIn('reason', ['threatening', 'abusive', 'spam'])
            ->with([
                'ticket.comments' => fn ($query) => $query
                    ->whereNull('author_id')
                    ->where('is_internal', false),
            ])
            ->get();

        $candidateReports = [];

        foreach ($reports as $report) {
            $ticket = $report->ticket;

            if ($ticket === null) {
                continue;
            }

            foreach ($this->phrasesFromText($this->reportedClientText($report)) as $phrase) {
                $candidateReports[$report->reason][$phrase]['ticket_ids'][$ticket->id] = true;
                $candidateReports[$report->reason][$phrase]['report_ids'][$report->id] = true;
            }
        }

        $existingPhrases = ClientConductPhrase::query()
            ->pluck('phrase')
            ->mapWithKeys(fn (string $phrase): array => [$phrase => true])
            ->all();

        foreach ($candidateReports as $reason => $phrases) {
            foreach ($phrases as $phrase => $reportSources) {
                $reportCount = count($reportSources['ticket_ids']);

                if (
                    $reportCount < self::MINIMUM_REPORTING_TICKETS
                    || isset($existingPhrases[$phrase])
                ) {
                    continue;
                }

                $suggestion = ClientConductPhraseSuggestion::query()->firstOrNew([
                    'phrase' => $phrase,
                    'reason' => $reason,
                ]);

                if ($suggestion->exists && $suggestion->status !== 'pending') {
                    continue;
                }

                $sourceReportIds = array_map('intval', array_keys($reportSources['report_ids']));
                sort($sourceReportIds);

                $suggestion->fill([
                    'report_count' => $reportCount,
                    'source_report_ids' => $sourceReportIds,
                    'status' => 'pending',
                ]);
                $suggestion->save();
            }
        }
    }

    private function reportedClientText(TicketMisuseReport $report): string
    {
        $ticket = $report->ticket;
        $clientReplies = $ticket->comments
            ->filter(fn ($comment): bool => $comment->created_at <= $report->created_at)
            ->sortByDesc('id');
        $details = mb_strtolower($report->details ?? '');

        if ($report->reporter_id === null && str_contains($details, 'requester reply')) {
            return $clientReplies->first()?->body ?? '';
        }

        if ($report->reporter_id === null) {
            return $ticket->subject.' '.$ticket->description;
        }

        return collect([
            $ticket->subject,
            $ticket->description,
            ...$clientReplies->pluck('body')->all(),
        ])->implode(' ');
    }

    /**
     * @return list<string>
     */
    private function phrasesFromText(string $text): array
    {
        $words = preg_split(
            '/\s+/u',
            $this->conductScreening->normalizeText($text),
            -1,
            PREG_SPLIT_NO_EMPTY,
        ) ?: [];
        $phrases = [];

        for ($start = 0; $start < count($words); $start++) {
            for ($length = self::MINIMUM_WORDS; $length <= self::MAXIMUM_WORDS; $length++) {
                $phraseWords = array_slice($words, $start, $length);

                if (count($phraseWords) !== $length) {
                    continue;
                }

                if (array_filter(
                    $phraseWords,
                    fn (string $word): bool => preg_match('/\d/u', $word) === 1,
                ) !== []) {
                    continue;
                }

                if (array_diff($phraseWords, self::STOP_WORDS) === []) {
                    continue;
                }

                $phrase = implode(' ', $phraseWords);

                if (mb_strlen($phrase) <= 150) {
                    $phrases[$phrase] = true;
                }
            }
        }

        return array_keys($phrases);
    }
}
