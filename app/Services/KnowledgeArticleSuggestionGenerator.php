<?php

namespace App\Services;

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeArticleSuggestion;
use App\Models\Ticket;
use Illuminate\Support\Collection;

class KnowledgeArticleSuggestionGenerator
{
    private const STOP_WORDS = [
        'and', 'are', 'but', 'for', 'from', 'have', 'help', 'issue', 'issues',
        'please', 'problem', 'request', 'service', 'staff', 'student', 'system',
        'that', 'the', 'this', 'with', 'your', 'cannot', 'missing', 'need',
    ];

    /**
     * @var Collection<int, KnowledgeArticle>|null
     */
    private ?Collection $articleCandidates = null;

    public function generateForTicket(Ticket $ticket): ?KnowledgeArticleSuggestion
    {
        if (! in_array($ticket->status, ['Resolved', 'Closed'], true)) {
            return null;
        }

        $ticket->loadMissing(['category:id,name', 'comments']);
        $terms = $this->terms($ticket->subject.' '.$ticket->description);

        if ($terms === []) {
            return null;
        }

        $articleMatch = $this->bestArticleMatch($ticket, $terms);

        if ($articleMatch !== null) {
            return $this->createUpdateSuggestion(
                $ticket,
                $articleMatch['article'],
                $articleMatch['shared_terms'],
                $articleMatch['score'],
            );
        }

        $relatedTickets = Ticket::query()
            ->whereKeyNot($ticket->id)
            ->whereIn('status', ['Resolved', 'Closed'])
            ->when(
                $ticket->department_id === null,
                fn ($query) => $query->whereNull('department_id'),
                fn ($query) => $query->where('department_id', $ticket->department_id),
            )
            ->when($ticket->category_id !== null, fn ($query) => $query->where('category_id', $ticket->category_id))
            ->latest('id')
            ->limit(50)
            ->get(['id', 'ticket_number', 'department_id', 'category_id', 'subject', 'description']);

        $relatedTicketMatches = $relatedTickets
            ->map(function (Ticket $related) use ($terms): array {
                $relatedTerms = $this->terms($related->subject.' '.$related->description);
                $sharedTerms = array_values(array_intersect($terms, $relatedTerms));

                return [
                    'ticket' => $related,
                    'terms' => $relatedTerms,
                    'shared_terms' => $sharedTerms,
                    'score' => $this->similarityScore($terms, $relatedTerms),
                ];
            })
            ->filter(fn (array $match): bool => count($match['shared_terms']) >= 3
                && $match['score'] >= 35)
            ->sort(fn (array $first, array $second): int => $second['score'] <=> $first['score'])
            ->take(4)
            ->values();

        if ($relatedTicketMatches->isEmpty()) {
            return null;
        }

        $sourceTickets = $relatedTicketMatches->pluck('ticket')->prepend($ticket)->values();
        $resolutionSteps = $this->resolutionSteps($sourceTickets);

        if ($resolutionSteps === []) {
            return null;
        }

        $category = $ticket->category?->name ?? 'General support';
        $title = $this->articleTitle($ticket->subject);
        $summary = $this->summary($ticket, $resolutionSteps);
        $body = $this->newArticleBody($ticket, $sourceTickets, $resolutionSteps);
        $fingerprint = hash('sha256', 'new|'.mb_strtolower($category).'|'.mb_strtolower($title));
        $sharedTerms = $terms;

        foreach ($relatedTicketMatches as $relatedTicketMatch) {
            $sharedTerms = array_values(array_intersect($sharedTerms, $relatedTicketMatch['terms']));
        }

        return KnowledgeArticleSuggestion::query()->firstOrCreate(
            ['fingerprint' => $fingerprint],
            [
                'target_article_id' => null,
                'title' => $title,
                'category' => $category,
                'summary' => $summary,
                'proposed_body' => $body,
                'source_ticket_ids' => $sourceTickets->pluck('id')->all(),
                'shared_terms' => $sharedTerms,
                'similarity_score' => (int) round($relatedTicketMatches->avg('score')),
                'status' => 'pending',
            ],
        );
    }

    private function createUpdateSuggestion(
        Ticket $ticket,
        KnowledgeArticle $article,
        array $sharedTerms,
        int $score,
    ): ?KnowledgeArticleSuggestion {
        $previousUpdateBodies = KnowledgeArticleSuggestion::query()
            ->where('target_article_id', $article->id)
            ->pluck('proposed_body');
        $existingArticleContent = implode(' ', array_filter([
            $article->body,
            $article->draft_body,
            ...$previousUpdateBodies->all(),
        ]));
        $existingArticleText = $this->normalizedText($existingArticleContent);
        $allResolutionSteps = $this->resolutionSteps(collect([$ticket]));

        if ($allResolutionSteps === []) {
            return null;
        }

        $resolutionSteps = array_values(array_filter(
            $allResolutionSteps,
            fn (string $step): bool => ! str_contains($existingArticleText, $this->normalizedText($step)),
        ));
        $subject = $this->plainText($ticket->subject);
        $description = mb_substr($this->plainText($ticket->description), 0, 1000);
        $newSubject = $subject !== ''
            && ! str_contains($existingArticleText, $this->normalizedText($subject));
        $newDescription = $description !== ''
            && ! str_contains($existingArticleText, $this->normalizedText($description));

        if ($resolutionSteps === [] && ! $newSubject && ! $newDescription) {
            return null;
        }

        $section = '<h2>New information from resolved ticket: '.e($subject).'</h2>';

        if ($newDescription) {
            $section .= '<p><strong>Reported concern:</strong> '.e($description).'</p>';
        }

        if ($resolutionSteps !== []) {
            $section .= '<p><strong>Newly confirmed resolution steps</strong></p>'
                .'<ol>'.implode('', array_map(
                    fn (string $step): string => '<li>'.e($step).'</li>',
                    $resolutionSteps,
                )).'</ol>';
        }

        $summary = $resolutionSteps !== []
            ? 'New resolution for '.$subject.': '.$resolutionSteps[0]
            : 'New reported concern for '.$subject.': '.$description;
        $summary = mb_strlen($summary) > 500 ? mb_substr($summary, 0, 497).'...' : $summary;
        $fingerprint = hash('sha256', 'update|'.$article->id.'|'.$ticket->id.'|'.hash('sha256', $section));

        return KnowledgeArticleSuggestion::query()->firstOrCreate(
            ['fingerprint' => $fingerprint],
            [
                'target_article_id' => $article->id,
                'title' => $article->draft_title ?? $article->title,
                'category' => $article->draft_category ?? $article->category,
                'summary' => $summary,
                'proposed_body' => $section,
                'source_ticket_ids' => [$ticket->id],
                'shared_terms' => $sharedTerms,
                'similarity_score' => $score,
                'status' => 'pending',
            ],
        );
    }

    /**
     * @param  list<string>  $ticketTerms
     * @return array{article: KnowledgeArticle, shared_terms: list<string>, score: int}|null
     */
    private function bestArticleMatch(Ticket $ticket, array $ticketTerms): ?array
    {
        $subjectTerms = $this->terms($ticket->subject);
        $ticketCategoryTerms = $this->terms($ticket->category?->name ?? '');

        $matches = $this->articleCandidates()
            ->map(function (KnowledgeArticle $article) use ($ticketTerms, $subjectTerms, $ticketCategoryTerms): array {
                $titleTerms = $this->terms(implode(' ', array_filter([
                    $article->title,
                    $article->draft_title,
                ])));
                $summaryTerms = $this->terms(implode(' ', array_filter([
                    $article->summary,
                    $article->draft_summary,
                ])));
                $bodyTerms = $this->terms($this->plainText(implode(' ', array_filter([
                    $article->body,
                    $article->draft_body,
                ]))));
                $categoryTerms = $this->terms(implode(' ', array_filter([
                    $article->category,
                    $article->draft_category,
                ])));
                $articleTerms = array_values(array_unique([
                    ...$titleTerms,
                    ...$summaryTerms,
                    ...$bodyTerms,
                    ...$categoryTerms,
                ]));
                $sharedTitleTerms = array_values(array_intersect($subjectTerms, $titleTerms));
                $sharedTerms = array_values(array_intersect($ticketTerms, $articleTerms));
                $subjectCoverage = count($subjectTerms) === 0
                    ? 0
                    : count($sharedTitleTerms) / count($subjectTerms);
                $overallCoverage = count($ticketTerms) === 0
                    ? 0
                    : count($sharedTerms) / count($ticketTerms);
                $summaryCoverage = count($ticketTerms) === 0
                    ? 0
                    : count(array_intersect($ticketTerms, $summaryTerms)) / count($ticketTerms);
                $categoryCoverage = count($ticketCategoryTerms) === 0
                    ? 0
                    : count(array_intersect($ticketCategoryTerms, $categoryTerms)) / count($ticketCategoryTerms);
                $score = (int) round(
                    ($subjectCoverage * 55)
                    + ($summaryCoverage * 20)
                    + ($overallCoverage * 15)
                    + ($categoryCoverage * 10),
                );
                $matchesTitle = count($sharedTitleTerms) >= 3 && $subjectCoverage >= 0.4;
                $matchesContent = count($sharedTerms) >= 4 && $overallCoverage >= 0.5;
                $matchesCategory = $categoryCoverage >= 0.75
                    && count($sharedTerms) >= 3
                    && $overallCoverage >= 0.35;

                return [
                    'article' => $article,
                    'shared_terms' => $sharedTerms,
                    'score' => $score,
                    'subject_coverage' => $subjectCoverage,
                    'category_coverage' => $categoryCoverage,
                    'is_match' => $score >= 35 && ($matchesTitle || $matchesContent || $matchesCategory),
                ];
            });

        return $matches
            ->filter(fn (array $match): bool => $match['is_match'])
            ->sort(fn (array $first, array $second): int => ($second['score'] <=> $first['score'])
                ?: ($second['subject_coverage'] <=> $first['subject_coverage'])
                ?: ($second['category_coverage'] <=> $first['category_coverage'])
                ?: ($second['article']->id <=> $first['article']->id))
            ->first();
    }

    /**
     * @return Collection<int, KnowledgeArticle>
     */
    private function articleCandidates(): Collection
    {
        if ($this->articleCandidates === null) {
            $this->articleCandidates = KnowledgeArticle::query()
                ->get([
                    'id',
                    'title',
                    'draft_title',
                    'category',
                    'draft_category',
                    'summary',
                    'draft_summary',
                    'body',
                    'draft_body',
                ]);
        }

        return $this->articleCandidates;
    }

    /**
     * @param  list<string>  $firstTerms
     * @param  list<string>  $secondTerms
     */
    private function similarityScore(array $firstTerms, array $secondTerms): int
    {
        $sharedTerms = count(array_intersect($firstTerms, $secondTerms));
        $shorterTermCount = min(count($firstTerms), count($secondTerms));
        $unionTermCount = count(array_unique([...$firstTerms, ...$secondTerms]));

        if ($sharedTerms === 0 || $shorterTermCount === 0 || $unionTermCount === 0) {
            return 0;
        }

        $containment = $sharedTerms / $shorterTermCount;
        $jaccard = $sharedTerms / $unionTermCount;

        return (int) round((($containment * 0.65) + ($jaccard * 0.35)) * 100);
    }

    private function normalizedText(string $text): string
    {
        return mb_strtolower($this->plainText($text));
    }

    private function plainText(string $text): string
    {
        $plainText = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $plainText) ?? '');
    }

    private function resolutionSteps(Collection $tickets): array
    {
        $steps = [];

        foreach ($tickets as $ticket) {
            $ticket->loadMissing(['comments']);

            foreach ($ticket->comments
                ->where('is_internal', false)
                ->sortBy('created_at') as $comment) {
                $step = trim(preg_replace('/\s+/', ' ', $comment->body) ?? '');

                if ($step === '') {
                    continue;
                }

                $key = mb_strtolower($step);

                if (! isset($steps[$key])) {
                    $steps[$key] = $step;
                }

                if (count($steps) >= 6) {
                    break 2;
                }
            }
        }

        return array_values($steps);
    }

    private function newArticleBody(Ticket $ticket, Collection $sourceTickets, array $resolutionSteps): string
    {
        $symptoms = collect($sourceTickets)
            ->map(fn (Ticket $source): string => trim($source->subject))
            ->filter()
            ->unique()
            ->take(5)
            ->map(fn (string $subject): string => '<li>'.e($subject).'</li>')
            ->implode('');

        return '<h2>Overview</h2>'
            .'<p>'.e($ticket->description).'</p>'
            .' <h2>Common symptoms</h2><ul>'.$symptoms.'</ul>'
            .' <h2>Resolution steps</h2><ol>'
            .implode('', array_map(
                fn (string $step): string => '<li>'.e($step).'</li>',
                $resolutionSteps,
            ))
            .'</ol>'
            .' <h2>Before contacting support</h2>'
            .'<p>Complete the resolution steps above and record any remaining error message, screen, or affected account before reopening or creating a ticket.</p>';
    }

    private function articleTitle(string $subject): string
    {
        $title = trim(preg_replace('/\s+/', ' ', $subject) ?? '');
        $title = mb_ucfirst(mb_strtolower($title));

        if (mb_strlen($title) > 180) {
            $title = mb_substr($title, 0, 177).'...';
        }

        return $title !== '' ? $title : 'Support troubleshooting guide';
    }

    private function summary(Ticket $ticket, array $resolutionSteps): string
    {
        $summary = 'Troubleshooting guidance generated from similar resolved tickets.';

        if ($resolutionSteps !== []) {
            $summary = 'Learn the common symptoms and steps used to resolve this issue: '.mb_substr($resolutionSteps[0], 0, 180);
        }

        return mb_strlen($summary) > 500 ? mb_substr($summary, 0, 497).'...' : $summary;
    }

    private function terms(string $text): array
    {
        $normalizedText = preg_replace('/\bwi[\s-]*fi\b/iu', 'wifi', $text) ?? $text;
        $tokens = preg_split('/[^\pL\pN]+/u', mb_strtolower($normalizedText), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter(
            array_map(fn (string $term): string => $this->normalizeTerm($term), $tokens ?: []),
            fn (string $term): bool => mb_strlen($term) > 2
                && ! in_array($term, self::STOP_WORDS, true),
        )));
    }

    private function normalizeTerm(string $term): string
    {
        if (mb_strlen($term) > 4 && str_ends_with($term, 'ies')) {
            return mb_substr($term, 0, -3).'y';
        }

        if (mb_strlen($term) > 4 && preg_match('/(?:sses|shes|ches|xes|zes)$/u', $term) === 1) {
            return mb_substr($term, 0, -2);
        }

        if (
            mb_strlen($term) > 3
            && str_ends_with($term, 's')
            && preg_match('/(?:ss|us|is)$/u', $term) !== 1
        ) {
            return mb_substr($term, 0, -1);
        }

        return $term;
    }
}
