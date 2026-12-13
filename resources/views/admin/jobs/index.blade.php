@extends('layouts.app')
@section('title', 'Tin tuyển dụng')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <nav class="flex flex-wrap gap-2">
            @foreach (['all' => 'Tất cả', 'open' => 'Đang tuyển', 'closed' => 'Đã đóng', 'hidden' => 'Bị ẩn ('.$hiddenCount.')'] as $value => $label)
                <a href="{{ route('admin.jobs.index', array_filter(['filter' => $value === 'all' ? null : $value, 'q' => request('q')])) }}"
                   @class([
                       'rounded-full px-4 py-1.5 text-sm font-medium',
                       'bg-slate-900 text-white' => $filter === $value,
                       'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' => $filter !== $value,
                   ])>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" class="flex gap-2">
            @if ($filter !== 'all') <input type="hidden" name="filter" value="{{ $filter }}"> @endif
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Tiêu đề, công ty, email NTD…" class="form-input w-64">
            <button class="btn-primary">Tìm</button>
        </form>
    </div>

    @error('hidden_reason')
        <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold tracking-wider text-slate-500 uppercase">
                <tr>
                    <th class="px-6 py-3">Tin tuyển dụng</th>
                    <th class="px-6 py-3">Nhà tuyển dụng</th>
                    <th class="px-6 py-3">Hồ sơ</th>
                    <th class="px-6 py-3">Trạng thái</th>
                    <th class="px-6 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($jobs as $job)
                    <tr class="align-top hover:bg-slate-50">
                        <td class="max-w-md px-6 py-3">
                            <a href="{{ route('jobs.show', $job) }}" target="_blank" class="font-semibold text-slate-900 hover:text-blue-700">{{ $job->title }}</a>
                            <p class="text-xs text-slate-500">{{ $job->company_name }} · {{ $job->location }} · đăng {{ $job->created_at->format('d/m/Y') }}</p>
                            @if ($job->isHiddenByAdmin())
                                <p class="mt-1 text-xs text-red-700">Lý do ẩn: {{ $job->hidden_reason }}</p>
                            @endif
                        </td>
                        <td class="px-6 py-3 text-slate-600">
                            {{ $job->employer?->company?->name ?? $job->employer?->name }}<br>
                            <span class="text-xs text-slate-400">{{ $job->employer?->email }}</span>
                        </td>
                        <td class="px-6 py-3 text-slate-600">{{ $job->applications_count }}</td>
                        <td class="px-6 py-3 whitespace-nowrap">
                            @if ($job->isHiddenByAdmin())
                                <span class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-700">Bị ẩn</span>
                            @elseif ($job->isVisible())
                                <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Đang hiển thị</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{{ $job->status->label() }}{{ $job->status === \App\Enums\JobPostStatus::Open ? ' · không hiển thị' : '' }}</span>
                            @endif
                        </td>
                        <td class="px-6 py-3 text-right whitespace-nowrap">
                            @if ($job->isHiddenByAdmin())
                                <form method="POST" action="{{ route('admin.jobs.unhide', $job) }}" onsubmit="return confirm('Hiển thị lại tin này?')">
                                    @csrf @method('PATCH')
                                    <button class="font-semibold text-blue-600 hover:text-blue-700">Hiện lại</button>
                                </form>
                            @else
                                <details class="text-left">
                                    <summary class="cursor-pointer list-none text-right font-semibold text-red-600 hover:text-red-700">Ẩn tin</summary>
                                    <form method="POST" action="{{ route('admin.jobs.hide', $job) }}" class="mt-2 w-72 space-y-2">
                                        @csrf @method('PATCH')
                                        <textarea name="hidden_reason" rows="3" required minlength="10" maxlength="500" class="form-input w-full" placeholder="Lý do ẩn (gửi cho nhà tuyển dụng)…"></textarea>
                                        <button class="btn-primary w-full">Xác nhận ẩn</button>
                                    </form>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-6 py-12 text-center text-slate-500">Không có tin tuyển dụng nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-6">{{ $jobs->links() }}</div>
@endsection
