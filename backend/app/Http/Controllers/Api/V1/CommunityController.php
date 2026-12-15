<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Services\StudentLearning;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CommunityController
{
    private function result($data)
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }

    private function posts(Request $r, int $course)
    {
        $id = $r->user()->id;
        abort_unless(app(StudentLearning::class)->access($id, $course), 403);
        $blocked = DB::table('community_blocks')->where('user_id', $id)->select('blocked_id')->union(DB::table('community_blocks')->where('blocked_id', $id)->select('user_id'));

        return DB::table('discussion_posts')->where('course_id', $course)->where('hidden', false)->whereNotIn('user_id', $blocked);
    }

    public function feed(Request $r, int $course)
    {
        $q = $this->posts($r, $course);
        $parent = $r->integer('thread');
        if ($parent) {
            abort_unless((clone $q)->whereNull('parent_id')->where('id', $parent)->exists(), 404);
            $q->where('parent_id', $parent);
        } else {
            $q->whereNull('parent_id');
        }
        if ($r->filled('search')) {
            $q->where('body', 'like', '%'.mb_substr($r->string('search'), 0, 100).'%');
        }
        if ($r->boolean('saved')) {
            $q->whereIn('id', DB::table('discussion_marks')->where('user_id', $r->user()->id)->select('post_id'));
        }

        return $this->result($q->latest('id')->paginate(20));
    }

    public function write(Request $r, int $course)
    {
        $q = $this->posts($r, $course);
        $f = $r->validate(['action' => ['required', Rule::in(['post', 'reply', 'helpful', 'bookmark', 'unbookmark', 'report', 'block'])], 'id' => ['required_unless:action,post', 'integer'], 'body' => ['required_if:action,post,reply', 'string', 'max:3000'], 'category' => ['required_if:action,post', Rule::in(['Discussion', 'Technical question', 'Assignment clarification'])]]);
        $id = $r->user()->id;

        return DB::transaction(function () use ($f, $q, $id, $course) {
            $a = $f['action'];
            $p = null;
            if ($a !== 'post') {
                $p = (clone $q)->where('id', $f['id'])->lockForUpdate()->first();
                abort_unless($p, 404);
                if ($p->parent_id) {
                    abort_unless((clone $q)->where('id', $p->parent_id)->exists(), 404);
                }
            }
            if (in_array($a, ['reply', 'post'])) {
                abort_if($p?->parent_id, 422);
                DB::table('discussion_posts')->insert(['user_id' => $id, 'course_id' => $course, 'parent_id' => $p?->id, 'category' => $p ? 'Answer' : $f['category'], 'body' => $f['body'], 'created_at' => now(), 'updated_at' => now()]);
                if ($p && $p->user_id != $id) {
                    $this->notify($p->user_id, 'Discussion reply', 'Your course discussion has a new reply.');
                }
            } elseif ($a === 'helpful') {
                abort_unless($p->parent_id && (clone $q)->where('id', $p->parent_id)->where('user_id', $id)->exists(), 403);
                DB::table('discussion_posts')->where('id', $p->id)->update(['helpful' => true]);
            } elseif ($a === 'block') {
                abort_if($p->user_id == $id, 422);
                DB::table('community_blocks')->insertOrIgnore(['user_id' => $id, 'blocked_id' => $p->user_id]);
            } else {
                $table = $a === 'report' ? 'discussion_reports' : 'discussion_marks';
                $key = ['user_id' => $id, 'post_id' => $p->id];
                if ($a === 'unbookmark') {
                    DB::table($table)->where($key)->delete();
                } else {
                    DB::table($table)->insertOrIgnore($key);
                }
            }

            return $this->result(['saved' => true]);
        });
    }

    private function notify($id, $title, $body)
    {
        DB::table('notifications')->insert(['user_id' => $id, 'type' => 'community', 'title' => $title, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function staff(Request $r)
    {
        $admin = $r->user()->can('portal.admin');
        abort_unless($admin || $r->user()->can('portal.mentor'), 403);
        $students = DB::table('mentor_assignments as a')->join('users as u', 'u.id', '=', 'a.student_id')->where('mentor_id', $r->user()->id)->get(['u.id', 'u.name']);
        $courses = DB::table('enrollments as e')->join('courses as c', 'c.id', '=', 'e.course_id')
            ->whereIn('e.user_id', $students->pluck('id'))->select('e.user_id', 'c.title', 'e.status')
            ->selectSub(DB::table('lesson_progress')->whereColumn('enrollment_id', 'e.id')->whereNotNull('completed_at')->selectRaw('count(*)'), 'completed_lessons')
            ->selectSub(DB::table('submissions')->whereColumn('enrollment_id', 'e.id')->where('status', 'revision_requested')->selectRaw('count(*)'), 'revision_requests')
            ->get()->groupBy('user_id');
        foreach ($students as $student) {
            $student->courses = $courses->get($student->id, collect())->map(fn ($course) => collect($course)->except('user_id'));
        }

        return $this->result(['students' => $students, 'reports' => $admin ? DB::table('discussion_posts')->whereIn('id', DB::table('discussion_reports')->select('post_id'))->oldest('id')->limit(100)->get(['id', 'body']) : [], 'admin' => $admin]);
    }

    public function manage(Request $r)
    {
        $a = $r->validate(['action' => ['required', Rule::in(['assign', 'feedback', 'profile', 'hide', 'dismiss', 'announce'])]])['action'];
        if (in_array($a, ['feedback', 'profile'])) {
            abort_unless($r->user()->can('portal.mentor'), 403);
            $body = $r->validate(['body' => 'required|string|max:2000'])['body'];
            if ($a === 'profile') {
                DB::table('mentor_profiles')->updateOrInsert(['user_id' => $r->user()->id], ['bio' => $body]);
            } else {
                $id = $r->integer('id');
                abort_unless(DB::table('mentor_assignments')->where('mentor_id', $r->user()->id)->where('student_id', $id)->exists(), 403);
                $this->notify($id, 'Mentor feedback and next action', $body);
            }
        } else {
            abort_unless($r->user()->can('portal.admin'), 403);
            if ($a === 'assign') {
                $mentor = User::findOrFail($r->integer('mentor'));
                $student = User::findOrFail($r->integer('id'));
                abort_unless($mentor->can('portal.mentor') && $student->can('onboarding.manage-own'), 422);
                DB::table('mentor_assignments')->updateOrInsert(['student_id' => $student->id], ['mentor_id' => $mentor->id]);
            } elseif ($a === 'announce') {
                $body = $r->validate(['body' => 'required|string|max:2000'])['body'];
                $course = $r->integer('course');
                abort_unless(DB::table('courses')->where('id', $course)->exists(), 422);
                DB::transaction(function () use ($course, $body) {
                    foreach (DB::table('enrollments')->where('course_id', $course)->whereIn('status', ['active', 'completed'])->pluck('user_id') as $id) {
                        $this->notify($id, 'Course announcement', $body);
                    }
                });
            } else {
                DB::transaction(function () use ($r, $a) {
                    $id = $r->integer('id');
                    if ($a === 'hide') {
                        DB::table('discussion_posts')->where('id', $id)->update(['hidden' => true]);
                    }
                    DB::table('discussion_reports')->where('post_id', $id)->delete();
                });
            }
        }

        return $this->result(['saved' => true]);
    }

    public function courses(Request $r)
    {
        return $this->result(DB::table('courses as c')->join('course_entitlements as e', 'e.course_id', '=', 'c.id')->where('e.user_id', $r->user()->id)->where('e.status', 'granted')->where(fn ($q) => $q->whereNull('e.expires_at')->orWhere('e.expires_at', '>', now()))->distinct()->orderBy('c.title')->get(['c.id', 'c.title']));
    }

    public function tickets(Request $r)
    {
        return $this->result(DB::table('support_tickets')->where('user_id', $r->user()->id)->latest('id')->limit(100)->get(['id', 'subject', 'status', 'body', 'reply']));
    }

    public function openTicket(Request $r)
    {
        $f = $r->validate(['subject' => 'required|string|max:150', 'body' => 'required|string|max:3000']);
        DB::table('support_tickets')->insert($f + ['user_id' => $r->user()->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        return $this->tickets($r);
    }

    public function mentor(Request $r)
    {
        return $this->result(DB::table('mentor_assignments as a')->join('users as u', 'u.id', '=', 'a.mentor_id')->leftJoin('mentor_profiles as p', 'p.user_id', '=', 'u.id')->where('student_id', $r->user()->id)->get(['u.name', 'p.bio']));
    }
}
