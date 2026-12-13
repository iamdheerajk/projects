<?php

namespace App\Services\Career;

use App\Events\AutomationOccurred;
use Illuminate\Support\Facades\DB;

final class Publication
{
    public function __construct(private Library $library) {}

    public function ready(string $group, object $row): bool
    {
        return match ($group) {
            'content' => ! DB::table('reels')->where('career_article_id', $row->id)->exists() || $this->library->readyReel($this->library->reel($row->id)),
            'opportunities' => $row->verified_at && $row->verified_by && $row->source_url && $row->source_name
                && (! $row->deadline || $row->deadline > max(now()->toDateTimeString(), $row->publish_at ?? '')),
            'roadmaps' => DB::table('career_roadmap_steps')->where('career_roadmap_id', $row->id)->exists(),
        };
    }

    public function release(string $group, object $row): void
    {
        DB::table(Library::TABLES[$group])->where('id', $row->id)->update([
            'status' => 'published', 'publish_at' => now(), 'updated_at' => now(),
        ]);
        [$event, $reference] = match ($group) {
            'content' => [$this->library->reel($row->id) ? 'career.content.published' : 'career.guide.published', 'article_id'],
            'opportunities' => [$row->kind === 'internship' ? 'internship.published' : 'career.opportunity.published', 'opportunity_id'],
            'roadmaps' => ['career.roadmap.published', 'roadmap_id'],
        };
        event(new AutomationOccurred($event, (string) $row->id, references: [$reference => $row->id]));
    }

    public function run(): void
    {
        foreach (Library::TABLES as $group => $table) {
            DB::table($table)->where('studio', true)->where('status', 'scheduled')->where('publish_at', '<=', now())
                ->select('id')->chunkById(100, function ($rows) use ($group, $table): void {
                    foreach ($rows as $candidate) {
                        DB::transaction(function () use ($group, $table, $candidate): void {
                            $row = DB::table($table)->where('status', 'scheduled')->where('publish_at', '<=', now())->lockForUpdate()->find($candidate->id);
                            if ($row && $this->ready($group, $row)) {
                                $this->release($group, $row);
                            }
                        }, attempts: 3);
                    }
                });
        }
    }
}
