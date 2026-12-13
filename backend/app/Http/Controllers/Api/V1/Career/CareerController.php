<?php

namespace App\Http\Controllers\Api\V1\Career;

use App\Services\Career\Library;
use App\Services\Video\Playback;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class CareerController
{
    private const VIEWS = ['guides' => 'content', 'reels' => 'content', 'opportunities' => 'opportunities', 'roadmaps' => 'roadmaps'];

    public function __construct(private Library $library) {}

    public function index(Request $request, string $view): JsonResponse
    {
        $group = self::VIEWS[$view] ?? abort(404);
        $fields = $request->validate([
            'page' => ['sometimes', 'integer', 'between:1,10000'], 'category' => ['nullable', Rule::in(Library::CATEGORIES)],
            'kind' => ['nullable', Rule::in(Library::TYPES)], 'collection' => ['nullable', 'string', 'max:100'],
            'saved' => ['sometimes', 'boolean'], 'q' => ['nullable', 'string', 'max:120'],
        ]);
        $query = $this->query($request, $view);
        $user = $request->user()->id;
        if (filled($fields['q'] ?? null)) {
            $query->whereLike('title', '%'.trim($fields['q']).'%');
        }
        if ($group === 'content' && ($category = $fields['category'] ?? null)) {
            $query->where('category', $category);
        }
        if ($group === 'opportunities' && ($kind = $fields['kind'] ?? null)) {
            $query->where('kind', $kind);
        }
        $collections = $view === 'reels' ? (clone $query)->whereNotNull('collection')->orderBy('collection')->distinct()->pluck('collection') : [];
        if ($view === 'reels' && ($collection = $fields['collection'] ?? null)) {
            $query->where('collection', $collection);
        }
        if ($group !== 'roadmaps') {
            [$bookmark, $foreign] = $this->bookmarkTable($group);
            if (! empty($fields['saved'])) {
                $query->whereIn('id', DB::table($bookmark)->where('user_id', $user)->select($foreign));
            }
            $query->addSelect(['bookmarked' => DB::table($bookmark)->where('user_id', $user)
                ->whereColumn($foreign, Library::TABLES[$group].'.id')->selectRaw('COUNT(*)')]);
        }
        if ($view === 'reels') {
            $query->orderBy('collection')->orderBy('position');
        }
        $guides = $view === 'guides' && empty($fields['saved']) && $request->integer('page', 1) === 1
            ? collect(config('career_guides'))->filter(fn ($guide) => (empty($fields['category']) || $guide[0] === $fields['category'])
                && (empty($fields['q']) || Str::contains(Str::lower($guide[1]), Str::lower(trim($fields['q'])))))->values() : [];

        return $this->result(['entries' => $query->orderByDesc('id')->paginate(12), 'starter_guides' => $guides, 'collections' => $collections]);
    }

    public function show(Request $request, string $view, int $entry): JsonResponse
    {
        $group = self::VIEWS[$view] ?? abort(404);
        $row = $this->query($request, $view)->find($entry);
        abort_unless($row, 404);
        $extra = [];
        if ($group !== 'roadmaps') {
            [$bookmark, $foreign] = $this->bookmarkTable($group);
            $extra['bookmarked'] = DB::table($bookmark)->where('user_id', $request->user()->id)->where($foreign, $entry)->exists();
        } else {
            $extra['steps'] = $this->library->steps($request->user(), $entry);
        }
        if ($view === 'reels') {
            $extra['duration_seconds'] = $this->library->reel($entry)?->duration_seconds;
        }

        return $this->result((array) $row + $extra);
    }

    public function playback(Request $request, int $entry, Playback $playback): JsonResponse
    {
        abort_unless($this->query($request, 'reels')->where('id', $entry)->exists(), 404);
        $asset = $this->library->reel($entry);
        abort_unless($this->library->readyReel($asset), 404);

        return $this->result($playback->source($asset, ''));
    }

    public function bookmark(Request $request, string $view, int $entry): JsonResponse
    {
        $group = self::VIEWS[$view] ?? abort(404);
        abort_if($group === 'roadmaps', 404);
        $save = $request->validate(['saved' => ['required', 'boolean']])['saved'];
        [$table, $foreign] = $this->bookmarkTable($group);
        $key = ['user_id' => $request->user()->id, $foreign => $entry];
        if ($save) {
            abort_unless($this->query($request, $view)->where('id', $entry)->exists(), 404);
            DB::table($table)->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table($table)->where($key)->delete();
        }

        return $this->result(['saved' => (bool) $save]);
    }

    public function progress(Request $request, int $entry, int $step): JsonResponse
    {
        $done = $request->validate(['done' => ['required', 'boolean']])['done'];
        DB::transaction(function () use ($request, $entry, $step, $done): void {
            abort_unless($this->query($request, 'roadmaps')->lockForUpdate()->find($entry)
                && DB::table('career_roadmap_steps')->where('career_roadmap_id', $entry)->where('id', $step)->exists(), 404);
            $key = ['user_id' => $request->user()->id, 'career_roadmap_step_id' => $step];
            if ($done) {
                DB::table('career_step_progress')->insertOrIgnore($key + ['completed_at' => now()]);
            } else {
                DB::table('career_step_progress')->where($key)->delete();
            }
        }, attempts: 3);

        return $this->result(['done' => (bool) $done]);
    }

    private function query(Request $request, string $view): Builder
    {
        $group = self::VIEWS[$view] ?? abort(404);
        $fields = match ($group) {
            'content' => ['id', 'title', 'body', 'category', 'collection', 'position', 'publish_at'],
            'opportunities' => ['id', 'title', 'description', 'kind', 'source_name', 'source_url', 'verified_at', 'eligibility', 'location', 'compensation', 'deadline'],
            'roadmaps' => ['id', 'title', 'description', 'publish_at'],
        };
        $query = $this->library->visible($group, $request->user())->select($fields);
        if ($group === 'content') {
            $reels = fn ($q) => $q->from('reels')->whereColumn('career_article_id', 'career_content.id');
            if ($view === 'guides') {
                $query->whereNotExists($reels);
            } else {
                $query->whereExists($reels);
            }
        }

        return $query;
    }

    private function bookmarkTable(string $group): array
    {
        return $group === 'content' ? ['career_content_bookmarks', 'career_article_id'] : ['career_bookmarks', 'opportunity_id'];
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
