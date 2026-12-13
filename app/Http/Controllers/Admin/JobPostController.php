<?php

namespace App\Http\Controllers\Admin;

use App\Enums\JobPostStatus;
use App\Http\Controllers\Controller;
use App\Models\JobPost;
use App\Notifications\JobPostHidden;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Job post moderation: admins search every employer's posts and hide those that break the posting rules.
 */
class JobPostController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'filter' => ['nullable', 'in:all,open,closed,hidden'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = $filters['filter'] ?? 'all';
        $search = trim($filters['q'] ?? '');

        return view('admin.jobs.index', [
            'jobs' => JobPost::query()
                ->with('employer.company')
                ->withCount('applications')
                ->when($filter === 'open', fn ($q) => $q->whereNull('hidden_at')->where('status', JobPostStatus::Open))
                ->when($filter === 'closed', fn ($q) => $q->whereNull('hidden_at')->where('status', JobPostStatus::Closed))
                ->when($filter === 'hidden', fn ($q) => $q->whereNotNull('hidden_at'))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%'.addcslashes($search, '%_').'%';
                    $q->where(fn ($inner) => $inner->where('title', 'like', $like)
                        ->orWhere('company_name', 'like', $like)
                        ->orWhereRelation('employer', 'email', 'like', $like));
                })
                ->latest()
                ->paginate(20)
                ->withQueryString(),
            'filter' => $filter,
            'hiddenCount' => JobPost::query()->whereNotNull('hidden_at')->count(),
        ]);
    }

    public function hide(Request $request, JobPost $job): RedirectResponse
    {
        $data = $request->validate(
            ['hidden_reason' => ['required', 'string', 'min:10', 'max:500']],
            [],
            ['hidden_reason' => 'lý do ẩn tin'],
        );

        if ($job->isHiddenByAdmin()) {
            return back()->withErrors(['hidden_reason' => 'Tin này đã bị ẩn trước đó.']);
        }

        $job->hideByAdmin($request->user(), $data['hidden_reason']);
        $job->employer->notify(new JobPostHidden($job));

        return back()->with('status', "Đã ẩn tin \"{$job->title}\" và thông báo cho nhà tuyển dụng.");
    }

    public function unhide(JobPost $job): RedirectResponse
    {
        $job->unhideByAdmin();

        return back()->with('status', "Đã hiển thị lại tin \"{$job->title}\".");
    }
}
