<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\ProfessionalIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IdentityController
{
    public function __construct(private ProfessionalIdentity $identity) {}

    public function passport(Request $request): JsonResponse
    {
        return $this->result($this->identity->passport($request->user()->id));
    }

    public function certificates(Request $request): JsonResponse
    {
        return $this->result($this->identity->credentials()->where('user_id', $request->user()->id)->latest('issued_at')->get());
    }

    public function verify(string $serial): JsonResponse
    {
        $row = $this->identity->credentials()->where('serial', $serial)->first();
        abort_unless($row, 404);

        return $this->result(['serial' => $row->serial, 'status' => $row->revoked_at ? 'Revoked' : 'Valid', 'name' => $row->name, 'title' => $row->title, 'issued_at' => substr($row->issued_at, 0, 10)]);
    }

    public function edit(Request $request): JsonResponse
    {
        $id = $request->user()->id;
        $profile = DB::table('professional_profiles')->where('user_id', $id)->first();

        return $this->result(['profile' => $profile ? $this->fields($profile) + ['public_id' => $profile->public_id, 'published' => (bool) $profile->published, 'selection' => json_decode($profile->selection)] : null, 'choices' => $this->identity->exhibits($id)]);
    }

    public function save(Request $request): JsonResponse
    {
        $fields = $request->validate(['published' => ['required', 'boolean'], 'introduction' => ['nullable', 'string', 'max:1500'], 'education' => ['nullable', 'string', 'max:1000'],
            'github' => ['nullable', 'url:https', 'max:255', 'regex:~^https://github\.com/[A-Za-z0-9-]+/?$~i'],
            'linkedin' => ['nullable', 'url:https', 'max:255', 'regex:~^https://(www\.)?linkedin\.com/in/[\w%-]+/?$~i'],
            'selection' => ['present', 'array', 'list', 'max:150'], 'selection.*' => ['required', 'string', 'distinct', 'max:64']]);
        $id = $request->user()->id;
        DB::transaction(function () use ($id, $fields) {
            DB::table('users')->where('id', $id)->lockForUpdate()->first();
            if (array_diff($fields['selection'], $this->identity->exhibits($id)->pluck('key')->all())) {
                throw ValidationException::withMessages(['selection' => 'Choose evidence from your available items.']);
            }
            $profile = DB::table('professional_profiles')->where('user_id', $id);
            $data = $fields;
            $data['selection'] = json_encode($fields['selection'], JSON_THROW_ON_ERROR);
            $data['updated_at'] = now();
            if ($profile->exists()) {
                $profile->update($data);
            } else {
                DB::table('professional_profiles')->insert($data + ['user_id' => $id, 'public_id' => (string) Str::uuid(), 'created_at' => now()]);
            }
        });

        return $this->edit($request);
    }

    public function portfolio(string $publicId): JsonResponse
    {
        $p = DB::table('professional_profiles as p')->join('users as u', 'u.id', '=', 'p.user_id')->whereNull('u.suspended_at')->where('p.public_id', $publicId)->where('p.published', true)->first(['p.*', 'u.name']);
        abort_unless($p, 404);

        return $this->result($this->fields($p) + ['name' => $p->name, 'items' => $this->identity->exhibits($p->user_id)->whereIn('key', json_decode($p->selection, true))->map(fn ($item) => array_diff_key($item, ['key' => true]))->values()]);
    }

    private function fields(object $p): array
    {
        return array_intersect_key((array) $p, array_flip(['introduction', 'education', 'github', 'linkedin']));
    }

    private function result(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
