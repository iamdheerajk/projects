<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Models\User;
use App\Services\Automation\Preferences;
use App\Services\Automation\Scenarios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PreferencesController
{
    public function show(Request $request, Preferences $preferences): JsonResponse
    {
        return response()->json(['data' => $preferences->read($request->user()->id) + ['web_push_public_key' => config('automation.web_push_public_key')]])->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, Preferences $preferences): JsonResponse
    {
        $fields = $request->validate([
            'channel' => ['required_with:purpose,enabled', Rule::in(Scenarios::CHANNELS)],
            'purpose' => ['required_with:channel,enabled', Rule::in(Preferences::PURPOSES)],
            'enabled' => ['required_with:channel,purpose', 'boolean'],
            'quiet_start' => ['required_with:quiet_end', 'integer', 'between:0,23'],
            'quiet_end' => ['required_with:quiet_start', 'integer', 'between:0,23'],
        ]);
        $user = $request->user()->id;
        if (isset($fields['channel'])) {
            $preferences->change($user, $fields['channel'], $fields['purpose'], (bool) $fields['enabled']);
        }
        if (isset($fields['quiet_start'])) {
            DB::table('automation_contact_settings')->upsert(['user_id' => $user, 'quiet_start' => $fields['quiet_start'], 'quiet_end' => $fields['quiet_end']],
                ['user_id'], ['quiet_start', 'quiet_end']);
        }

        return $this->show($request, $preferences);
    }

    public function subscribe(Request $request): JsonResponse
    {
        abort_unless(config('automation.web_push_public_key'), 409);
        $fields = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:1000'],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/D'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ]);
        $endpoint = parse_url($fields['endpoint']);
        abort_unless(in_array($endpoint['host'] ?? null, ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'], true)
            && ! isset($endpoint['user']) && ! isset($endpoint['port']), 422);
        DB::transaction(function () use ($request, $fields): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            DB::table('automation_contacts')->upsert(['user_id' => $user->id, 'channel' => 'web_push',
                'value' => Crypt::encryptString(json_encode($fields, JSON_THROW_ON_ERROR))], ['user_id', 'channel'], ['value']);
        });

        return response()->json(['data' => ['saved' => true]])->header('Cache-Control', 'no-store');
    }
}
