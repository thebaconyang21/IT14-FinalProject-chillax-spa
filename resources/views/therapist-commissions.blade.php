@extends('layouts.app')

@section('title', 'My Commissions')
@section('breadcrumb', 'My Commissions')

@section('content')
    <header class="mb-6">
        <h1 class="font-display text-5xl leading-tight text-maroon dark:text-gold sm:text-6xl">My Commissions</h1>
        <p class="mt-1 text-sm text-ink/65 dark:text-slate-300">{{ $therapist->therapist_name }} · Paid services, at your configured {{ $therapistCommissionRate }}% therapist share.</p>
    </header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <section class="rounded-xl border border-maroon/10 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="today-commission-heading">
            <h2 id="today-commission-heading" class="text-sm font-semibold text-ink/65 dark:text-slate-300">Today's Commission</h2>
            <p class="mt-2 text-3xl font-bold text-maroon dark:text-gold">₱{{ number_format((float) $todayCommission, 2) }}</p>
            <p class="mt-1 text-xs text-ink/50 dark:text-slate-400">{{ \Illuminate\Support\Carbon::parse($today)->format('M j, Y') }}</p>
        </section>
        <section class="rounded-xl border border-maroon/10 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="period-commission-heading">
            <h2 id="period-commission-heading" class="text-sm font-semibold text-ink/65 dark:text-slate-300">Selected Date Range</h2>
            <p class="mt-2 text-3xl font-bold text-maroon dark:text-gold">₱{{ number_format((float) $periodCommission, 2) }}</p>
            <p class="mt-1 text-xs text-ink/50 dark:text-slate-400">{{ \Illuminate\Support\Carbon::parse($fromDate)->format('M j, Y') }} – {{ \Illuminate\Support\Carbon::parse($toDate)->format('M j, Y') }}</p>
        </section>
    </div>

    @if ($errors->any())
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="mb-6 rounded-xl border border-maroon/10 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="commission-filter-heading">
        <h2 id="commission-filter-heading" class="mb-3 text-sm font-semibold text-ink dark:text-white">Filter Paid Commissions</h2>
        <form method="GET" action="{{ route('therapist.commissions') }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
            <div>
                <label for="from-date" class="mb-1 block text-xs font-semibold text-ink/70 dark:text-slate-300">From</label>
                <input id="from-date" name="from_date" type="date" value="{{ request('from_date', $fromDate) }}" required class="h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white">
            </div>
            <div>
                <label for="to-date" class="mb-1 block text-xs font-semibold text-ink/70 dark:text-slate-300">To</label>
                <input id="to-date" name="to_date" type="date" value="{{ request('to_date', $toDate) }}" required class="h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white">
            </div>
            <div class="flex items-end">
                <button type="submit" class="h-10 w-full rounded-lg bg-maroon px-4 text-sm font-semibold text-white hover:bg-maroon/90 sm:w-auto">Apply Range</button>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="commission-history-heading">
        <div class="border-b border-maroon/10 px-5 py-4 dark:border-slate-700">
            <h2 id="commission-history-heading" class="font-semibold text-ink dark:text-white">Commission History</h2>
            <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Only completed, paid services assigned to your therapist profile are shown.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[520px] text-left text-sm">
                <thead class="bg-cream/75 text-xs text-ink/70 dark:bg-slate-800 dark:text-slate-300">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Date</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Service</th>
                        <th scope="col" class="px-5 py-3.5 text-right font-semibold">Your Commission</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-maroon/5 dark:divide-slate-700">
                    @forelse ($commissions as $commission)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-4 text-ink/70 dark:text-slate-300">{{ \Illuminate\Support\Carbon::parse($commission->commission_date)->format('M j, Y') }}</td>
                            <td class="px-5 py-4 font-medium text-ink dark:text-white">{{ $commission->transactionDetail->service_name_snapshot }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-right font-semibold text-emerald-700 dark:text-emerald-300">₱{{ number_format((float) $commission->commission_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-5 py-10 text-center text-sm text-ink/55 dark:text-slate-400">No paid commissions were recorded in this date range.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($commissions->hasPages())
            <div class="border-t border-maroon/10 px-5 py-3 dark:border-slate-700">{{ $commissions->links() }}</div>
        @endif
    </section>
@endsection
