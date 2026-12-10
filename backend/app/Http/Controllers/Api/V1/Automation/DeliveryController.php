<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Services\Automation\Dispatcher;
use App\Services\Automation\MakeGateway;
use App\Services\Automation\Preferences;
use App\Services\Automation\Scenarios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DeliveryController
{
    public function claim(Request $request, MakeGateway $make, Dispatcher $dispatcher): JsonResponse
    {
        $make->verify($request, 'claim');
        $fields = $request->validate(['delivery_id' => ['required', 'uuid'], 'attempt' => ['required', 'integer', 'min:1']]);
        $message = $dispatcher->claim($fields['delivery_id'], $fields['attempt']);

        return response()->json(['data' => ['authorized' => $message !== null, 'message' => $message]])->header('Cache-Control', 'no-store');
    }

    public function receipt(Request $request, MakeGateway $make, Dispatcher $dispatcher): JsonResponse
    {
        $make->verify($request, 'receipt');
        $fields = $request->validate(['delivery_id' => ['required', 'uuid'], 'attempt' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:sent,delivered,failed,unknown']]);
        abort_unless($dispatcher->receipt($fields['delivery_id'], $fields['attempt'], $fields['status']), 409);

        return response()->json(['data' => ['recorded' => true]])->header('Cache-Control', 'no-store');
    }

    public function unsubscribe(string $delivery, Preferences $preferences): JsonResponse
    {
        $row = DB::table('delivery_logs')->where('public_id', $delivery)->where('channel', 'email')->whereNotNull('claimed_at')->first();
        abort_unless($row, 404);
        $preferences->change($row->user_id, 'email', Scenarios::purpose($row->scenario), false);

        return response()->json(['data' => ['unsubscribed' => true]])->header('Cache-Control', 'no-store');
    }
}
