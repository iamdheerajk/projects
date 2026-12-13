<?php

namespace App\Http\Controllers\Api\V1\Career;

use App\Services\AdminAudit;
use App\Services\Career\Library;
use App\Services\Career\Publication;
use App\Services\Video\Playback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class StudioController
{
    public function __construct(private Library $library, private Publication $publication, private AdminAudit $audit) {}

    public function index(Request $request, string $group): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'between:1,10000']]);
        $table = $this->table($group);

        return $this->result(['entries' => DB::table($table)->where('studio', true)->latest('id')
            ->paginate(15, ['id', 'title', 'status', 'publish_at', 'audience'])]);
    }

    public function show(string $group, int $entry): JsonResponse
    {
        $row = DB::table($this->table($group))->where('studio', true)->find($entry);
        abort_unless($row, 404);
        $extra = match ($group) {
            'content' => ['video_asset_id' => $this->library->reel($entry)?->id],
            'roadmaps' => ['steps' => DB::table('career_roadmap_steps')->where('career_roadmap_id', $entry)->orderBy('position')->get()],
            default => [],
        };

        return $this->result((array) $row + $extra + ['ready' => $this->publication->ready($group, $row)]);
    }

    public function options(): JsonResponse
    {
        $options = [];
        foreach (Library::RESOURCES as $kind => $table) {
            $name = $kind === 'skill' ? 'name' : 'title';
            $options[$kind] = DB::table($table)->orderBy($name)->limit(500)->get(['id', "$name as title"]);
        }
        $options['video'] = DB::table('video_assets')->where('delivery', 'hls')->where('status', 'ready')
            ->whereBetween('duration_seconds', [1, 180])->latest('id')->limit(200)->get()
            ->filter(fn ($asset) => $this->library->readyReel($asset))
            ->map(fn ($asset) => ['id' => $asset->id, 'title' => 'Video #'.$asset->id.' · '.$asset->duration_seconds.' seconds'])->values();

        return $this->result($options);
    }

    public function playback(int $entry, Playback $playback): JsonResponse
    {
        abort_unless(DB::table('career_content')->where('studio', true)->where('id', $entry)->exists(), 404);
        $asset = $this->library->reel($entry);
        abort_unless($this->library->readyReel($asset), 404);

        return $this->result($playback->source($asset, ''));
    }

    public function save(Request $request, string $group, ?int $entry = null): JsonResponse
    {
        $table = $this->table($group);
        $common = ['title' => ['required', 'string', 'max:160'], 'audience' => ['required', Rule::in(Library::AUDIENCES)]];
        $specific = match ($group) {
            'content' => ['body' => ['required', 'string', 'max:15000'], 'category' => ['required', Rule::in(Library::CATEGORIES)],
                'collection' => ['nullable', 'string', 'max:100'], 'position' => ['nullable', 'integer', 'between:0,65535'],
                'video_asset_id' => ['nullable', 'integer', 'exists:video_assets,id']],
            'opportunities' => ['description' => ['required', 'string', 'max:8000'], 'kind' => ['required', Rule::in(Library::TYPES)],
                'source_name' => ['required', 'string', 'max:160'], 'source_url' => ['required', 'url:https', 'max:500'],
                'eligibility' => ['required', 'string', 'max:4000'], 'deadline' => ['nullable', 'date', 'after:now'],
                'location' => ['nullable', 'string', 'max:180'], 'compensation' => ['nullable', 'string', 'max:180'],
                'verify_source' => ['sometimes', 'boolean']],
            'roadmaps' => ['description' => ['required', 'string', 'max:8000'], 'steps' => ['required', 'array', 'list', 'min:1', 'max:30'],
                'steps.*' => ['required', 'array:title,instructions,kind,resource_id'], 'steps.*.title' => ['required', 'string', 'max:160'],
                'steps.*.instructions' => ['required', 'string', 'max:4000'], 'steps.*.kind' => ['required', Rule::in([...array_keys(Library::RESOURCES), 'milestone'])],
                'steps.*.resource_id' => ['nullable', 'integer', 'min:1']],
        };
        $fields = $request->validate($common + $specific);
        $actor = $request->user();
        $id = DB::transaction(function () use ($group, $table, $entry, $fields, $actor): int {
            if ($entry) {
                $row = DB::table($table)->where('studio', true)->lockForUpdate()->find($entry);
                abort_unless($row, 404);
                abort_unless($row->status === 'draft', 409, 'Return this entry to draft before editing.');
                $id = $entry;
            }
            $values = array_diff_key($fields, array_flip(['steps', 'video_asset_id', 'verify_source']));
            if ($group === 'content') {
                $values['collection'] = $fields['collection'] ?? null;
                $values['position'] = $fields['position'] ?? 0;
                if (! empty($fields['video_asset_id'])) {
                    abort_unless($this->library->readyReel(DB::table('video_assets')->find($fields['video_asset_id'])), 422,
                        'Choose a ready, captioned vertical cloud video up to three minutes long.');
                    abort_unless(filled($values['collection']), 422, 'Choose a collection for this reel.');
                }
            } elseif ($group === 'opportunities') {
                $values['verified_by'] = ! empty($fields['verify_source']) ? $actor->id : null;
                $values['verified_at'] = $values['verified_by'] ? now() : null;
                $values['deadline'] = isset($fields['deadline']) ? Carbon::parse($fields['deadline'])->utc() : null;
                $values += ['compensation' => null, 'location' => null];
            } else {
                foreach ($fields['steps'] as $index => $step) {
                    $resource = Library::RESOURCES[$step['kind']] ?? null;
                    if ($resource && isset($step['resource_id']) && ! DB::table($resource)->where('id', $step['resource_id'])->exists()) {
                        throw ValidationException::withMessages(["steps.$index.resource_id" => 'Choose a valid Academy resource.']);
                    }
                }
            }
            $values['updated_at'] = now();
            if ($entry) {
                DB::table($table)->where('id', $id)->update($values);
            } else {
                if ($group === 'content') {
                    $values['author_id'] = $actor->id;
                }
                $id = DB::table($table)->insertGetId($values + ['status' => 'draft', 'studio' => true,
                    'slug' => Str::slug(Str::limit($fields['title'], 120, '')).'-'.Str::lower(Str::random(10)), 'created_at' => now()]);
            }
            if ($group === 'content') {
                if (! empty($fields['video_asset_id'])) {
                    DB::table('reels')->updateOrInsert(['career_article_id' => $id], ['video_asset_id' => $fields['video_asset_id'], 'updated_at' => now()]);
                } else {
                    DB::table('reels')->where('career_article_id', $id)->delete();
                }
            }
            if ($group === 'roadmaps') {
                $this->saveSteps($id, $fields['steps']);
            }
            $this->audit->record($actor, 'career.draft_saved', $table, $id);

            return $id;
        }, attempts: 3);

        return $this->result(['id' => $id]);
    }

    private function saveSteps(int $id, array $steps): void
    {
        $query = DB::table('career_roadmap_steps')->where('career_roadmap_id', $id);
        $existing = $query->get()->keyBy('position');
        foreach ($steps as $offset => $step) {
            $position = $offset + 1;
            $step['resource_id'] = $step['kind'] === 'milestone' ? null : ($step['resource_id'] ?? null);
            $previous = $existing->get($position);
            if ($previous && ($previous->title !== $step['title'] || $previous->instructions !== $step['instructions']
                || $previous->kind !== $step['kind'] || (int) $previous->resource_id !== (int) $step['resource_id'])) {
                DB::table('career_step_progress')->where('career_roadmap_step_id', $previous->id)->delete();
            }
            DB::table('career_roadmap_steps')->updateOrInsert(['career_roadmap_id' => $id, 'position' => $position], $step + ['updated_at' => now()]);
        }
        $query->where('position', '>', count($steps))->delete();
    }

    public function change(Request $request, string $group, int $entry): JsonResponse
    {
        $table = $this->table($group);
        $fields = $request->validate(['action' => ['required', 'in:publish,schedule,draft,archive'],
            'publish_at' => ['required_if:action,schedule', 'nullable', 'date', 'after:now'], 'confirm' => ['accepted']]);
        DB::transaction(function () use ($request, $group, $table, $entry, $fields): void {
            $row = DB::table($table)->where('studio', true)->lockForUpdate()->find($entry);
            abort_unless($row, 404);
            $action = $fields['action'];
            if (in_array($action, ['publish', 'schedule'], true)) {
                abort_unless(in_array($row->status, ['draft', 'scheduled'], true), 409);
                $row->publish_at = $action === 'schedule' ? Carbon::parse($fields['publish_at'])->utc()->toDateTimeString() : null;
                abort_unless($this->publication->ready($group, $row), 409, 'Check verification, deadlines, reel readiness and roadmap steps.');
            }
            if ($action === 'publish') {
                $this->publication->release($group, $row);
            } else {
                $status = match ($action) {
                    'schedule' => 'scheduled', 'archive' => 'archived', default => 'draft',
                };
                DB::table($table)->where('id', $entry)->update(['status' => $status,
                    'publish_at' => $status === 'scheduled' ? $row->publish_at : null, 'updated_at' => now()]);
            }
            $this->audit->record($request->user(), 'career.'.$action, $table, $entry);
        }, attempts: 3);

        return $this->result(['saved' => true]);
    }

    private function table(string $group): string
    {
        return Library::TABLES[$group] ?? abort(404);
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
