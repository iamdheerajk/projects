<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Events\AutomationOccurred;
use App\Services\AdminAudit;
use App\Services\Automation\Audience;
use App\Services\Automation\Dispatcher;
use App\Services\Automation\MakeGateway;
use App\Services\Automation\Outbox;
use App\Services\Automation\Scenarios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AdminAutomationController
{
    public function overview(Outbox $outbox, MakeGateway $make): JsonResponse
    {
        $scenarios = DB::table('automation_scenarios')->get()->keyBy('key');

        return $this->result([
            'enabled' => $outbox->enabled(), 'make_configured' => $make->configured(),
            'scenarios' => collect(Scenarios::DEFINITIONS)->map(fn ($definition, $key) => (array) $scenarios[$key] +
                ['event' => $definition[0], 'purpose' => Scenarios::purpose($key)])->map(function ($row) {
                    $row['channels'] = json_decode($row['channels'], true);

                    return $row;
                })->values(),
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'view' => ['required', 'in:events,delivery,failed'], 'page' => ['sometimes', 'integer', 'between:1,10000'],
        ]);
        if ($fields['view'] === 'events') {
            return $this->result(DB::table('automation_events')->whereNotNull('public_id')->latest('id')
                ->paginate(20, ['id', 'public_id', 'event_type', 'created_at', 'processed_at']));
        }
        $rows = DB::table('delivery_logs')->whereNotNull('public_id')->when($fields['view'] === 'failed', fn ($q) => $q->where('status', 'failed'))
            ->latest('id')->paginate(20, ['id', 'public_id', 'scenario', 'channel', 'status', 'attempts', 'failure', 'updated_at']);

        return $this->result($rows);
    }

    public function toggle(Request $request, AdminAudit $audit): JsonResponse
    {
        $fields = $request->validate(['enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $fields, $audit): void {
            DB::table('automation_controls')->where('id', 1)->update($fields);
            $audit->record($request->user(), 'automation.toggle', 'automation_controls', 1, $fields);
        });

        return $this->result(['saved' => true]);
    }

    public function scenario(Request $request, string $scenario, AdminAudit $audit): JsonResponse
    {
        abort_unless(isset(Scenarios::DEFINITIONS[$scenario]), 404);
        $segments = match ($scenario) {
            'project_opportunity' => ['project_skills'],
            'mentor_escalation' => ['students'],
            default => ['students', 'enrolled', 'inactive'],
        };
        $fields = $request->validate([
            'enabled' => ['required', 'boolean'], 'segment' => ['required', Rule::in($segments)],
            'channels' => ['required', 'array', 'list', 'min:1', 'max:5'], 'channels.*' => ['required', 'distinct', Rule::in(Scenarios::CHANNELS)],
            'subject' => ['required', 'string', 'max:150', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:2500'],
            'whatsapp_template' => [Rule::requiredIf(in_array('whatsapp', (array) $request->input('channels'), true)),
                'nullable', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/D'],
        ]);
        DB::transaction(function () use ($request, $scenario, $fields, $audit): void {
            $fields['channels'] = json_encode($fields['channels'], JSON_THROW_ON_ERROR);
            DB::table('automation_scenarios')->where('key', $scenario)->update($fields + ['updated_at' => now()]);
            $audit->record($request->user(), 'automation.scenario_saved', 'automation_controls', 1, ['scenario' => $scenario]);
        });

        return $this->result(['saved' => true]);
    }

    public function audience(Request $request, Audience $audience): JsonResponse
    {
        $fields = $request->validate(['segment' => ['required', Rule::in(Scenarios::SEGMENTS)],
            'project_id' => ['required_if:segment,project_skills', 'integer', 'exists:projects,id'],
            'channel' => ['required', Rule::in(Scenarios::CHANNELS)]]);
        $count = 0;
        $audience->query($fields['segment'], refs: ['project_id' => $fields['project_id'] ?? null])
            ->select('users.id')->chunkById(200, function ($users) use ($fields, $audience, &$count): void {
                foreach ($users as $user) {
                    $scenario = (object) ['key' => 'marketing', 'segment' => $fields['segment']];
                    $count += (int) ($audience->consent($user->id, $fields['channel'], 'marketing')
                        && ($fields['segment'] !== 'inactive' || $audience->matches($user, $scenario, [])));
                }
            });

        return $this->result(['marketing_opt_ins' => $count]);
    }

    public function campaign(Request $request, AdminAudit $audit, Outbox $outbox): JsonResponse
    {
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'operation_key' => ['required', 'uuid'], 'confirm' => ['accepted'],
        ]);
        DB::transaction(function () use ($request, $fields, $audit, $outbox): void {
            $scenario = DB::table('automation_scenarios')->where('key', 'marketing')->lockForUpdate()->first();
            abort_unless($outbox->enabled() && $scenario->enabled, 409);
            $slug = 'automation-'.Str::lower($fields['operation_key']);
            if (DB::table('campaigns')->where('slug', $slug)->exists()) {
                return;
            }
            $id = DB::table('campaigns')->insertGetId([
                'slug' => $slug, 'title' => $fields['title'], 'status' => 'queued', 'channel' => 'automation',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            event(new AutomationOccurred('campaign.requested', (string) $id, references: ['campaign_id' => $id, 'campaign_template' => [
                'segment' => $scenario->segment, 'channels' => json_decode($scenario->channels, true),
                'subject' => $scenario->subject, 'body' => $scenario->body, 'whatsapp_template' => $scenario->whatsapp_template,
            ]]));
            $audit->record($request->user(), 'automation.campaign_queued', 'campaigns', $id);
        });

        return $this->result(['queued' => true]);
    }

    public function retry(Request $request, int $delivery, Dispatcher $dispatcher, AdminAudit $audit): JsonResponse
    {
        $request->validate(['confirm' => ['accepted']]);
        DB::transaction(function () use ($request, $delivery, $dispatcher, $audit): void {
            abort_unless($dispatcher->retry($delivery), 409);
            $audit->record($request->user(), 'automation.delivery_retried', 'delivery_logs', $delivery);
        });

        return $this->result(['queued' => true]);
    }

    private function result(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
