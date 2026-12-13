@extends('layouts.app')
@section('title', 'Quản trị hệ thống')

@section('content')
    @php
        $maxActivity = max(1, $trend->max('users'), $trend->max('applications'));
        $maxRevenue = max(1, $trend->max('revenue'));
        $funnelColors = ['submitted' => 'bg-slate-400', 'viewed' => 'bg-sky-500', 'interview' => 'bg-amber-500', 'passed' => 'bg-teal-500', 'rejected' => 'bg-red-400', 'withdrawn' => 'bg-zinc-300'];
        $money = fn (int $vnd) => number_format($vnd, 0, ',', '.').' đ';
    @endphp

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <div class="{{ $stat['border'] }} rounded-xl border border-l-4 border-slate-200 bg-white p-5">
                <p class="text-sm text-slate-500">{{ $stat['label'] }}</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ number_format($stat['value']) }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl border border-slate-200 bg-white p-6 lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-slate-900">Hoạt động 6 tháng gần nhất</h3>
                    <p class="text-xs text-slate-500">Người dùng mới và hồ sơ ứng tuyển mới theo tháng</p>
                </div>
                <div class="flex gap-4 text-xs text-slate-600">
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-blue-500"></span>Người dùng mới</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-amber-500"></span>Hồ sơ ứng tuyển</span>
                </div>
            </div>
            <div class="mt-5 flex h-48 items-end gap-4 border-b border-slate-200">
                @foreach ($trend as $month)
                    <div class="flex h-full flex-1 items-end justify-center gap-1">
                        <div class="group relative flex h-full w-1/3 flex-col justify-end">
                            <span class="pointer-events-none absolute -top-1 left-1/2 hidden -translate-x-1/2 -translate-y-full rounded bg-slate-900 px-1.5 py-0.5 text-[10px] whitespace-nowrap text-white group-hover:block">{{ $month['users'] }} người dùng</span>
                            <div class="rounded-t {{ $month['users'] ? 'bg-blue-500' : 'bg-slate-100' }}" style="height: {{ $month['users'] ? max(4, round($month['users'] / $maxActivity * 100)) : 2 }}%"></div>
                        </div>
                        <div class="group relative flex h-full w-1/3 flex-col justify-end">
                            <span class="pointer-events-none absolute -top-1 left-1/2 hidden -translate-x-1/2 -translate-y-full rounded bg-slate-900 px-1.5 py-0.5 text-[10px] whitespace-nowrap text-white group-hover:block">{{ $month['applications'] }} hồ sơ</span>
                            <div class="rounded-t {{ $month['applications'] ? 'bg-amber-500' : 'bg-slate-100' }}" style="height: {{ $month['applications'] ? max(4, round($month['applications'] / $maxActivity * 100)) : 2 }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-4 text-[11px] text-slate-500">
                @foreach ($trend as $month)
                    <span class="flex-1 text-center">{{ $month['label'] }}</span>
                @endforeach
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h3 class="font-semibold text-slate-900">Việc cần xử lý</h3>
            <ul class="mt-4 space-y-2">
                @foreach ($todo as $item)
                    <li>
                        <a href="{{ $item['route'] }}" class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2.5 text-sm hover:border-slate-300 hover:bg-slate-50">
                            <span class="text-slate-700">{{ $item['label'] }}</span>
                            <span @class([
                                'rounded-full px-2.5 py-0.5 text-xs font-bold',
                                'bg-amber-100 text-amber-800' => $item['value'] > 0,
                                'bg-slate-100 text-slate-500' => $item['value'] === 0,
                            ])>{{ $item['value'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h3 class="font-semibold text-slate-900">Doanh thu gói dịch vụ</h3>
            <div class="mt-4 grid grid-cols-3 gap-3 text-center">
                <div class="rounded-lg bg-slate-50 p-3">
                    <p class="text-xs text-slate-500">Tổng doanh thu</p>
                    <p class="mt-1 font-bold text-slate-900">{{ $money($revenue['total']) }}</p>
                </div>
                <div class="rounded-lg bg-slate-50 p-3">
                    <p class="text-xs text-slate-500">Tháng này</p>
                    <p class="mt-1 font-bold text-teal-700">{{ $money($revenue['month']) }}</p>
                </div>
                <div class="rounded-lg bg-slate-50 p-3">
                    <p class="text-xs text-slate-500">Đơn đã thanh toán</p>
                    <p class="mt-1 font-bold text-slate-900">{{ $revenue['orders'] }}</p>
                </div>
            </div>
            <div class="mt-5 flex h-32 items-end gap-4 border-b border-slate-200">
                @foreach ($trend as $month)
                    <div class="group relative flex h-full flex-1 flex-col justify-end">
                        <span class="pointer-events-none absolute -top-1 left-1/2 hidden -translate-x-1/2 -translate-y-full rounded bg-slate-900 px-1.5 py-0.5 text-[10px] whitespace-nowrap text-white group-hover:block">{{ $money($month['revenue']) }}</span>
                        <div class="rounded-t {{ $month['revenue'] ? 'bg-teal-500' : 'bg-slate-100' }}" style="height: {{ $month['revenue'] ? max(4, round($month['revenue'] / $maxRevenue * 100)) : 2 }}%"></div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-4 text-[11px] text-slate-500">
                @foreach ($trend as $month)
                    <span class="flex-1 text-center">{{ $month['label'] }}</span>
                @endforeach
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6">
            <h3 class="font-semibold text-slate-900">Tình trạng hồ sơ ứng tuyển</h3>
            <p class="text-xs text-slate-500">Tỷ lệ hồ sơ theo trạng thái trên toàn hệ thống</p>
            <div class="mt-4 flex h-3 overflow-hidden rounded-full bg-slate-100">
                @foreach ($funnel as $row)
                    @if ($row['total'])
                        <div class="{{ $funnelColors[$row['status']->value] }}" style="width: {{ $row['percent'] }}%"></div>
                    @endif
                @endforeach
            </div>
            <ul class="mt-4 space-y-2 text-sm">
                @foreach ($funnel as $row)
                    <li class="flex items-center gap-2.5">
                        <span class="{{ $funnelColors[$row['status']->value] }} size-2.5 rounded-full"></span>
                        <span class="flex-1 text-slate-600">{{ $row['status']->label() }}</span>
                        <span class="font-semibold text-slate-900">{{ $row['total'] }}</span>
                        <span class="w-10 text-right text-xs text-slate-400">{{ $row['percent'] }}%</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-6 py-4">
            <h3 class="font-semibold text-slate-900">Người dùng mới đăng ký</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold tracking-wider text-slate-500 uppercase">
                    <tr>
                        <th class="px-6 py-3">Tên</th>
                        <th class="px-6 py-3">Email</th>
                        <th class="px-6 py-3">Vai trò</th>
                        <th class="px-6 py-3">Trạng thái</th>
                        <th class="px-6 py-3">Ngày tạo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($latestUsers as $member)
                        <tr class="hover:bg-slate-50">
                            <td class="px-6 py-3 font-medium whitespace-nowrap text-slate-900">{{ $member->name }}</td>
                            <td class="px-6 py-3 text-slate-600">{{ $member->email }}</td>
                            <td class="px-6 py-3">
                                <span @class([
                                    'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                    'bg-blue-100 text-blue-700' => $member->isCandidate(),
                                    'bg-emerald-100 text-emerald-700' => $member->isEmployer(),
                                    'bg-amber-100 text-amber-800' => $member->isAdmin(),
                                ])>{{ $member->role->label() }}</span>
                            </td>
                            <td class="px-6 py-3">
                                @if ($member->is_active)
                                    <span class="inline-flex items-center gap-1.5 text-emerald-700"><span class="size-2 rounded-full bg-emerald-500"></span>Hoạt động</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 text-red-700"><span class="size-2 rounded-full bg-red-500"></span>Bị khóa</span>
                                @endif
                            </td>
                            <td class="px-6 py-3 whitespace-nowrap text-slate-500">{{ $member->created_at?->format('d/m/Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-slate-500">Chưa có người dùng.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
