<?php

namespace App\Http\Controllers\Api\V1\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusinessController
{
    public function enquiries(Request $r)
    {
        $r->validate(['status' => ['nullable', Rule::in(['new', 'contacted', 'qualified', 'closed'])], 'source' => 'nullable|string|max:100', 'due' => 'nullable|boolean']);
        $q = DB::table('public_enquiries');
        if ($r->filled('status')) {
            $q->where('crm_status', $r->input('status'));
        }
        if ($r->filled('source')) {
            $q->where('attribution->utm_source', $r->input('source'));
        }
        if ($r->boolean('due')) {
            $q->where('follow_up_at', '<=', now())->where('crm_status', '<>', 'closed');
        }

        return $this->result($q->latest('id')->paginate(25, ['id', 'email', 'kind', 'course_slug', 'attribution', 'crm_status', 'follow_up_at', 'created_at', 'message']));
    }

    public function save(Request $r, int $lead)
    {
        $f = $r->validate(['crm_status' => ['required', Rule::in(['new', 'contacted', 'qualified', 'closed'])], 'follow_up_at' => 'present|nullable|date_format:Y-m-d H:i:s']);
        abort_unless(DB::table('public_enquiries')->where('id', $lead)->exists(), 404);
        DB::table('public_enquiries')->where('id', $lead)->update($f + ['updated_at' => now()]);

        return $this->result(['saved' => true]);
    }

    private function result($data)
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }

    public function report(Request $r)
    {
        $f = $r->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from|before_or_equal:today', 'course' => 'nullable|integer|exists:courses,id']);
        $from = Carbon::parse($f['from'], 'UTC');
        $end = Carbon::parse($f['to'], 'UTC')->addDay();
        abort_if($from->diffInDays($end) > 366, 422);
        $c = $f['course'] ?? null;
        $rows = [];
        $add = function ($group, $metric, $value, $definition) use (&$rows) {
            $rows[] = compact('group', 'metric', 'value', 'definition');
        };
        $range = fn ($q, $col) => $q->where($col, '>=', $from)->where($col, '<', $end);
        $en = DB::table('enrollments as e')->when($c, fn ($q) => $q->where('e.course_id', $c));
        $sessions = (clone $en)->join('learning_sessions as s', 's.enrollment_id', '=', 'e.id');
        $first = function ($q, $field) use ($range) {
            return $range(DB::query()->fromSub($q->groupBy('e.user_id')->selectRaw("e.user_id,min($field) as first_at"), 'firsts'), 'first_at')->count();
        };
        $add('Learning', 'Activated learners', $first(clone $sessions, 's.started_at'), 'Learners whose first session in scope started during the period.');
        $add('Learning', 'First lesson completions', $first((clone $en)->join('lesson_progress as p', 'p.enrollment_id', '=', 'e.id'), 'p.completed_at'), 'Learners whose first completed lesson in scope falls in the period.');
        $week = (clone $sessions)->where('s.started_at', '>=', $end->copy()->subWeek())->where('s.started_at', '<', $end)->select('e.user_id')->distinct();
        $prior = (clone $sessions)->where('s.started_at', '>=', $end->copy()->subWeeks(2))->where('s.started_at', '<', $end->copy()->subWeek())->select('e.user_id')->distinct();
        $add('Learning', 'Weekly active learners', (clone $week)->count('e.user_id'), 'Distinct session participants in the seven days ending on the selected end date.');
        $add('Learning', 'Retained learners', (clone $week)->whereIn('e.user_id', clone $prior)->count('e.user_id'), 'Active in both the final seven days and the preceding seven.');
        $add('Learning', 'Inactive learners', (clone $en)->where('e.enrolled_at', '<', $end->copy()->subWeek())->whereNotIn('e.user_id', clone $week)->distinct()->count('e.user_id'), 'Enrolled before the final week with no session in that week.');
        $add('Learning', 'Re-engaged learners', (clone $week)->whereNotIn('e.user_id', clone $prior)->whereIn('e.user_id', (clone $sessions)->where('s.started_at', '<', $end->copy()->subWeeks(2))->select('e.user_id'))->count('e.user_id'), 'Active in final week after missing the previous week, with an earlier session.');
        $add('Learning', 'Course completions', $range(clone $en, 'e.completed_at')->count(), 'Enrollments completed during period.');
        $add('Learning', 'Assessment completions', $range((clone $en)->join('quiz_attempts as q', 'q.enrollment_id', '=', 'e.id'), 'q.submitted_at')->count(), 'Quiz attempts submitted during period.');
        $prac = (clone $en)->join('submissions as s', 's.enrollment_id', '=', 'e.id')->join('assignments as a', 'a.id', '=', 's.assignment_id')->where('a.kind', 'practical');
        $started = $range($prac, 's.created_at');
        $den = (clone $started)->count();
        $add('Learning', 'Practical submission rate (%)', $den ? round(100 * (clone $started)->where('s.submitted_at', '<', $end)->count() / $den, 1) : null, 'Submitted by period end divided by practical attempts opened during period.');
        $verified = DB::table('skill_evidence as v')->where('v.level', 'verified')->when($c, fn ($q) => $q->join('submissions as s', 's.id', '=', 'v.submission_id')->whereIn('s.enrollment_id', (clone $en)->select('e.id')));
        $add('Learning', 'Skill verifications', $range($verified, 'v.verified_at')->count(), 'Evidence records verified during period.');
        foreach ($range(clone $en, 'e.enrolled_at')->selectRaw('substr(e.enrolled_at,1,7) as cohort,count(*) as enrolled,sum(case when e.completed_at < ? then 1 else 0 end) as finished', [$end])->groupBy('cohort')->orderBy('cohort')->get() as $row) {
            $add('Enrollment cohorts', $row->cohort, round(100 * $row->finished / $row->enrolled, 1), "Completion by period end among {$row->enrolled} enrollments in this month and date range (%).");
        }
        $cash = DB::table('payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')->where('o.gateway_mode', 'live')->where('p.provider', 'razorpay')->where('p.status', 'captured');
        $items = DB::table('order_items')->when($c, fn ($q) => $q->where('course_id', $c))->select('order_id');
        $cash->whereIn('o.id', clone $items);
        $captured = $range(clone $cash, 'p.created_at');
        $add('Commerce', 'Course sales', (clone $captured)->distinct()->count('o.id'), 'Distinct orders with a verified live Razorpay capture recorded during period.');
        foreach ((clone $captured)->groupBy('o.currency')->selectRaw('o.currency,sum(p.amount) as amount')->get() as $row) {
            $add('Commerce', 'Gross revenue '.$row->currency, $row->amount, 'Verified live capture amount by payment record date, before refunds.');
        }
        foreach ($range((clone $cash)->join('refunds as r', 'r.payment_id', '=', 'p.id')->where('r.status', 'recorded'), 'r.created_at')->groupBy('o.currency')->selectRaw('o.currency,sum(r.amount) as amount')->get() as $row) {
            $add('Commerce', 'Refunds '.$row->currency, $row->amount, 'Recorded refunds of verified live captures by refund record date.');
        }
        foreach ((clone $captured)->join('order_items as i', 'i.order_id', '=', 'o.id')->join('courses as c', 'c.id', '=', 'i.course_id')->whereRaw('(select count(*) from order_items where order_id=o.id)=1')->groupBy('c.id', 'c.title', 'o.currency')->selectRaw('c.title,o.currency,sum(p.amount) as amount')->get() as $row) {
            $add('Course revenue', $row->title.' ('.$row->currency.')', $row->amount, 'Captured amount for single-course orders.');
        }
        $orders = $range(DB::table('orders')->where('gateway_mode', 'live')->whereIn('id', clone $items), 'created_at');
        $total = (clone $orders)->count();
        $add('Commerce', 'Checkout conversion (%)', $total ? round(100 * (clone $orders)->whereIn('id', (clone $cash)->where('p.created_at', '<', $end)->select('o.id'))->count() / $total, 1) : null, 'Live orders opened in period with a verified capture by period end divided by all live orders opened in period.');
        $add('Commerce', 'Payment failures', $range(DB::table('payments')->where('provider', 'razorpay')->where('status', 'failed')->whereIn('order_id', DB::table('orders')->where('gateway_mode', 'live')->whereIn('id', clone $items)->select('id')), 'created_at')->count(), 'Recorded failed live Razorpay payment attempts.');
        foreach ((clone $captured)->whereNotNull('o.coupon_code')->groupBy('o.coupon_code')->selectRaw('o.coupon_code,count(distinct o.id) as uses')->get() as $row) {
            $add('Coupon usage', $row->coupon_code, $row->uses, 'Captured live orders using this coupon.');
        }
        if (! $c) {
            foreach ($range(DB::table('project_payments'), 'created_at')->groupBy('currency', 'status')->selectRaw('currency,status,sum(amount) as amount')->get() as $row) {
                $add('Project compensation', $row->status.' '.$row->currency, $row->amount, 'External compensation records by creation date, status and currency; excluded from course revenue.');
            }
            $logs = $range(DB::table('delivery_logs as d'), 'd.created_at');
            foreach ((clone $logs)->groupBy('channel', 'status')->selectRaw('channel,status,count(*) as n')->get() as $row) {
                $add('Automation', $row->channel.' · '.$row->status, $row->n, 'Current provider/dispatcher status of delivery records created during period.');
            }
            $add('Automation', 'Events with failed delivery', (clone $logs)->where('status', 'failed')->distinct()->count('automation_event_id'), 'Distinct events with a currently failed delivery created during period.');
            $rem = (clone $logs)->where('scenario', 'inactivity')->whereNotNull('delivered_at')->where('delivered_at', '<=', $end->copy()->subWeek());
            $n = (clone $rem)->count();
            $after = (clone $rem)->whereExists(function ($q) {
                $q->from('learning_sessions as s')->join('enrollments as e', 'e.id', '=', 's.enrollment_id')->whereColumn('e.user_id', 'd.user_id')->whereColumn('s.started_at', '>', 'd.delivered_at')->whereRaw(DB::connection()->getDriverName() === 'sqlite' ? "s.started_at <= datetime(d.delivered_at,'+7 days')" : 's.started_at <= date_add(d.delivered_at, interval 7 day)');
            })->count();
            $add('Automation', 'Reminder follow-through (%)', $n ? round(100 * $after / $n, 1) : null, 'Delivered inactivity reminders followed by a session within seven days; only complete observation windows. Association, not causal impact.');
        }
        $touches = (clone $captured)->selectSub(DB::table('delivery_logs as d')->whereColumn('d.user_id', 'o.user_id')->whereNotNull('d.campaign_id')->where('d.status', 'delivered')->whereColumn('d.delivered_at', '<=', 'p.created_at')->latest('d.delivered_at')->latest('d.id')->limit(1)->select('d.campaign_id'), 'campaign_id');
        foreach (DB::query()->fromSub($touches, 'touch')->join('campaigns as c', 'c.id', '=', 'touch.campaign_id')->groupBy('c.id', 'c.title')->selectRaw('c.title,count(*) as conversions')->get() as $row) {
            $add('Campaign conversions', $row->title, $row->conversions, 'Verified live purchases credited to the most recent confirmed campaign delivery to the purchaser before capture. This attribution view overlaps enquiry attribution.');
        }
        $attributed = (clone $captured)->join('users as u', 'u.id', '=', 'o.user_id')->selectSub(DB::table('public_enquiries as l')->whereColumn('l.email', 'u.email')->whereColumn('l.created_at', '<=', 'p.created_at')->latest('l.created_at')->latest('l.id')->limit(1)->select('l.id'), 'lead_id');
        $campaigns = DB::query()->fromSub($attributed, 'sale')->join('public_enquiries as l', 'l.id', '=', 'sale.lead_id')->select('l.attribution->utm_campaign as campaign', 'l.attribution->ref as referral')->selectRaw('count(*) as n')->groupBy('campaign', 'referral')->get();
        foreach ($campaigns as $row) {
            $add('Marketing attribution', ($row->campaign ?: 'Untagged').' / '.($row->referral ?: 'No referral'), $row->n, 'Verified captures attributed to the most recent preceding enquiry with matching account email; grouped by campaign and referral tag.');
        }

        return $this->result(['rows' => $rows, 'courses' => DB::table('courses')->orderBy('title')->get(['id', 'title'])]);
    }
}
