@extends('layouts.app')

@section('title', 'Dashboard')
@section('breadcrumb', 'Dashboard')

@section('content')
    <div class="mb-7 flex flex-col justify-between gap-5 xl:flex-row xl:items-end">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-maroon/60">Good morning <span class="px-1 text-gold">/</span> Spa desk</p>
            <h1 class="mt-2 font-display text-5xl leading-tight text-maroon sm:text-6xl">Welcome back, {{ auth()->user()->name }}</h1>
            <p class="mt-2 text-sm text-ink/65">{{ $todayLabel }} <span class="px-1 text-gold">·</span> Here&apos;s today&apos;s overview at Chillax Spa.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('appointments', ['new' => 1]) }}" aria-label="Client Reception - New Appointment" class="dashboard-gold-action inline-flex min-h-12 items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-maroon shadow-sm transition focus:outline-none focus:ring-2 focus:ring-gold focus:ring-offset-2">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                New Appointment
            </a>
            <a href="{{ route('pos') }}" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-maroon/15 bg-white px-4 py-2.5 text-sm font-semibold text-maroon shadow-sm transition hover:border-gold hover:bg-gold/10 focus:outline-none focus:ring-2 focus:ring-gold focus:ring-offset-2">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3h2l2.4 12.4a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 2-1.6L22 8H6"/><circle cx="10" cy="21" r="1"/><circle cx="18" cy="21" r="1"/></svg>
                Open POS
            </a>
            <a href="{{ route('customers', ['new' => 1]) }}" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-maroon/15 bg-white px-4 py-2.5 text-sm font-semibold text-ink shadow-sm transition hover:border-gold hover:bg-gold/10 focus:outline-none focus:ring-2 focus:ring-gold focus:ring-offset-2">
                Add Customer
            </a>
        </div>
    </div>

    @php
        $dashboardCards = [
            ['label' => "Today's Sales", 'value' => '₱'.number_format($todaySales, 2), 'target' => $todaySales, 'prefix' => '₱', 'decimals' => 2, 'note' => number_format($paidTransactionsToday).' paid transactions'],
            ['label' => "Today's Appointments", 'value' => number_format($todayAppointments), 'target' => $todayAppointments, 'note' => number_format($completedAppointments).' completed'],
            ['label' => 'Available Therapists', 'value' => $availableTherapists.' of '.$therapistCount.' therapists', 'target' => $availableTherapists, 'suffix' => ' of '.$therapistCount.' therapists', 'note' => 'Currently available'],
            ['label' => 'Pending Appointments', 'value' => number_format($pendingAppointments), 'target' => $pendingAppointments, 'note' => 'Today and future'],
        ];
        $adminDashboardCards = [];
        if (auth()->user()->isAdmin()) {
            $adminDashboardCards = [
                ['label' => 'Commission Today', 'value' => '₱'.number_format($adminExtras['commission_today'], 2), 'target' => $adminExtras['commission_today'], 'prefix' => '₱', 'decimals' => 2, 'note' => 'Paid transactions'],
                ['label' => 'Sales this month', 'value' => '₱'.number_format($adminExtras['sales_this_month'], 2), 'target' => $adminExtras['sales_this_month'], 'prefix' => '₱', 'decimals' => 2, 'note' => 'Paid transactions'],
            ];
        }
        $statusLabels = [
            'pending' => 'Pending',
            'confirmed' => 'Confirmed',
            'arrived' => 'Arrived',
            'in_service' => 'In Service',
            'service_finished' => 'Service Finished',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ];
    @endphp

    <section class="grid gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(320px,0.8fr)]" aria-label="Spa dashboard overview">
        <div class="min-w-0 space-y-5">
            <article class="dashboard-card overflow-hidden rounded-2xl border border-maroon/10 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-maroon/55">Last seven days</p>
                        <h2 class="mt-1 font-display text-3xl text-maroon">Weekly Sales</h2>
                        <p class="mt-1 text-sm text-ink/55">Paid transactions, including today</p>
                    </div>
                    <div class="weekly-sales-total shrink-0 rounded-xl px-4 py-2.5 text-right" aria-label="Total sales over the last seven days">
                        <span class="weekly-sales-total-label block text-[10px] font-bold uppercase tracking-[0.12em]">7-day total</span>
                        <span class="weekly-sales-total-value mt-0.5 block">₱{{ number_format($weeklyTotal, 2) }}</span>
                    </div>
                </div>
                @if ($hasWeeklySales)
                    <div class="h-[250px] w-full sm:h-[290px]">
                        <canvas id="weekly-sales-chart" aria-label="Weekly sales chart"></canvas>
                    </div>
                @else
                    <div class="dashboard-empty-state relative flex h-[220px] items-center justify-center rounded-xl text-sm text-ink/55">No sales in the last 7 days.</div>
                @endif
            </article>

            <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Spa performance">
                @foreach ($dashboardCards as $stat)
                    <article class="dashboard-card rounded-2xl border border-maroon/10 bg-white p-4 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-ink/60">{{ $stat['label'] }}</p>
                                <p class="dashboard-stat-value mt-2 break-words text-2xl font-bold tracking-tight text-maroon" data-dashboard-counter="{{ $stat['target'] }}" data-dashboard-counter-prefix="{{ $stat['prefix'] ?? '' }}" data-dashboard-counter-suffix="{{ $stat['suffix'] ?? '' }}" data-dashboard-counter-decimals="{{ $stat['decimals'] ?? 0 }}">{{ $stat['value'] }}</p>
                                <p class="mt-1 text-xs text-ink/50">{{ $stat['note'] }}</p>
                            </div>
                            <span class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-gold ring-4 ring-gold/15" aria-hidden="true"></span>
                        </div>
                    </article>
                @endforeach
            </section>
            @if (! empty($adminDashboardCards))
                <section class="grid gap-3 sm:grid-cols-2" aria-label="Additional admin performance">
                    @foreach ($adminDashboardCards as $stat)
                        <article class="dashboard-card rounded-2xl border border-maroon/10 bg-white p-4 shadow-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-xs font-medium text-ink/60">{{ $stat['label'] }}</p>
                                    <p class="dashboard-stat-value mt-2 break-words text-2xl font-bold tracking-tight text-maroon" data-dashboard-counter="{{ $stat['target'] }}" data-dashboard-counter-prefix="{{ $stat['prefix'] ?? '' }}" data-dashboard-counter-suffix="{{ $stat['suffix'] ?? '' }}" data-dashboard-counter-decimals="{{ $stat['decimals'] ?? 0 }}">{{ $stat['value'] }}</p>
                                    <p class="mt-1 text-xs text-ink/50">{{ $stat['note'] }}</p>
                                </div>
                                <span class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-gold ring-4 ring-gold/15" aria-hidden="true"></span>
                            </div>
                        </article>
                    @endforeach
                </section>
            @endif
        </div>

        <aside class="min-w-0">
            <article class="dashboard-card h-full rounded-2xl border border-maroon/10 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-maroon/55">Today at Chillax</p>
                        <h2 class="mt-1 font-display text-3xl text-maroon">Appointments by Status</h2>
                    </div>
                    <a href="{{ route('appointments') }}" class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg border border-maroon/15 px-3 py-2 text-xs font-semibold text-maroon transition hover:border-gold hover:bg-gold/10">View all</a>
                </div>

                <dl class="mt-5 space-y-2">
                    @foreach ($statusLabels as $status => $label)
                        <div class="dashboard-status-tile flex items-center justify-between gap-3 rounded-xl px-3.5 py-3">
                            <dt class="flex items-center gap-2.5 text-sm font-medium text-ink">
                                <span class="appointment-status-dot appointment-status--{{ $status }} h-2 w-2 rounded-full" aria-hidden="true"></span>
                                {{ $label }}
                            </dt>
                            <dd class="appointment-status appointment-status--{{ $status }} rounded-lg px-2.5 py-1 text-sm font-bold">{{ number_format($appointmentStatusCounts[$status]) }}</dd>
                        </div>
                    @endforeach
                </dl>

                <div class="mt-5 border-t border-maroon/10 pt-5">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-ink">Next appointment</h3>
                        @if ($upcomingAppointments->isNotEmpty())
                            <span class="text-xs text-ink/50">{{ $upcomingAppointments->count() }} upcoming</span>
                        @endif
                    </div>
                    @if ($upcomingAppointments->isNotEmpty())
                        @php
                            $nextAppointment = $upcomingAppointments->first();
                        @endphp
                        <div class="dashboard-card dashboard-highlight-card rounded-xl border border-gold/25 bg-gold/10 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-ink">{{ $nextAppointment->customer->customer_name }}</p>
                                    <p class="mt-1 truncate text-xs text-ink/60">{{ $nextAppointment->service->service_name }} <span class="px-1 text-gold">·</span> {{ $nextAppointment->therapist->therapist_name }}</p>
                                </div>
                                <span class="shrink-0 rounded-lg bg-white px-2.5 py-1.5 text-xs font-bold text-maroon">{{ \Illuminate\Support\Carbon::parse($nextAppointment->appointment_time)->format('g:i A') }}</span>
                            </div>
                            <a href="{{ route('appointments', ['date' => $nextAppointment->appointment_date]) }}" class="mt-3 inline-flex min-h-11 min-w-11 items-center text-xs font-semibold text-maroon hover:text-gold">Open schedule <span class="pl-1" aria-hidden="true">→</span></a>
                        </div>
                    @else
                        <p class="dashboard-status-tile rounded-xl px-4 py-5 text-center text-sm text-ink/55">No more appointments today.</p>
                    @endif
                </div>
            </article>
        </aside>
    </section>

    <section class="mt-5 grid min-w-0 gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(300px,0.8fr)]">
        <article class="dashboard-card min-w-0 overflow-hidden rounded-2xl border border-maroon/10 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-maroon/10 px-5 py-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.12em] text-maroon/55">Today&apos;s schedule</p>
                    <h2 class="mt-1 font-display text-3xl text-maroon">Upcoming Appointments</h2>
                </div>
                <a href="{{ route('appointments') }}" class="inline-flex min-h-11 min-w-11 shrink-0 items-center text-sm font-semibold text-maroon transition hover:text-gold">View schedule <span aria-hidden="true">→</span></a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="bg-cream/75 text-xs uppercase tracking-wide text-ink/60">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-semibold">Time</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Customer</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Service</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Therapist</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-maroon/5">
                        @forelse ($upcomingAppointments as $appointment)
                            <tr class="transition hover:bg-cream/40">
                                <td class="whitespace-nowrap px-5 py-4 font-semibold text-maroon">{{ \Illuminate\Support\Carbon::parse($appointment->appointment_time)->format('g:i A') }}</td>
                                <td class="whitespace-nowrap px-5 py-4 font-medium text-ink">{{ $appointment->customer->customer_name }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-ink/70">{{ $appointment->service->service_name }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-ink/70">{{ $appointment->therapist->therapist_name }}</td>
                                <td class="px-5 py-4">
                                    <span class="appointment-status appointment-status--{{ $appointment->appointment_status }} whitespace-nowrap px-2.5 py-1 text-xs font-semibold">{{ $statusLabels[$appointment->appointment_status] ?? ucfirst($appointment->appointment_status) }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-sm text-ink/55">No more appointments today.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>

        <article class="dashboard-card rounded-2xl border border-maroon/10 bg-white p-5 shadow-sm sm:p-6">
            <div class="mb-3">
                <p class="text-xs font-semibold uppercase tracking-[0.12em] text-maroon/55">On shift today</p>
                <h2 class="mt-1 font-display text-3xl text-maroon">Therapist Availability</h2>
            </div>
            <div class="divide-y divide-maroon/5">
                @forelse ($therapists as $therapist)
                    @php
                        $initials = collect(preg_split('/\s+/', trim($therapist->therapist_name)))->filter()->take(2)->map(fn ($part) => strtoupper(substr($part, 0, 1)))->implode('');
                        $currentServiceAppointment = $therapist->appointments->first();
                        $until = $currentServiceAppointment
                            ? \Illuminate\Support\Carbon::parse($currentServiceAppointment->appointment_date.' '.$currentServiceAppointment->appointment_time, 'Asia/Manila')->addMinutes((int) $currentServiceAppointment->service->duration)->format('g:i A')
                            : null;
                    @endphp
                    <div class="flex items-center justify-between gap-3 py-3 first:pt-1 last:pb-1">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gold/20 text-xs font-bold text-maroon">{{ $initials }}</span>
                            <div class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-ink">{{ $therapist->therapist_name }}</span>
                                @if ($therapist->dashboard_availability_status === 'in_service' && $until)
                                    <span class="text-xs text-ink/55">In service until {{ $until }}</span>
                                @endif
                            </div>
                        </div>
                        @if ($therapist->dashboard_availability_status === 'available')
                            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Available</span>
                        @elseif ($therapist->dashboard_availability_status === 'in_service')
                            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-teal-100 px-2.5 py-1 text-xs font-semibold text-teal-800"><span class="h-1.5 w-1.5 rounded-full bg-teal-600"></span>In Service</span>
                        @else
                            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600"><span class="h-1.5 w-1.5 rounded-full bg-gray-500"></span>Off Duty</span>
                        @endif
                    </div>
                @empty
                    <p class="py-6 text-sm text-ink/55">No therapists found.</p>
                @endforelse
            </div>
        </article>
    </section>

    @if ($hasWeeklySales)
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script>
            const weeklyLabels = @json($weeklyLabels);
            const weeklySales = @json($weeklyValues);
            const peso = value => `₱${Number(value).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
            const getWeeklySalesColors = () => document.documentElement.classList.contains('dark')
                ? {
                    bar: '#f3d577',
                    border: '#ffe28a',
                    foreground: '#f2e9eb',
                    grid: 'rgba(255, 255, 255, 0.12)',
                }
                : {
                    bar: 'rgba(97, 18, 27, 0.78)',
                    border: '#61121B',
                    foreground: '#342B29',
                    grid: 'rgba(97, 18, 27, 0.08)',
                };
            const weeklySalesColors = getWeeklySalesColors();
            const weeklySalesChart = new Chart(document.getElementById('weekly-sales-chart'), {
                type: 'bar',
                data: {
                    labels: weeklyLabels,
                    datasets: [{
                        label: 'Sales',
                        data: weeklySales,
                        backgroundColor: weeklySalesColors.bar,
                        borderColor: weeklySalesColors.border,
                        borderWidth: 1,
                        borderRadius: 8,
                        borderSkipped: false,
                        maxBarThickness: 38,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {display: false},
                        tooltip: {animation: {duration: 0}, callbacks: {label: context => `Sales: ${peso(context.parsed.y)}`}},
                    },
                    scales: {
                        x: {grid: {display: false}, ticks: {color: weeklySalesColors.foreground}},
                        y: {
                            beginAtZero: true,
                            ticks: {color: weeklySalesColors.foreground, callback: value => peso(value)},
                            grid: {color: weeklySalesColors.grid},
                        },
                    },
                },
            });

            function updateWeeklySalesTheme() {
                const colors = getWeeklySalesColors();
                const dataset = weeklySalesChart.data.datasets[0];

                dataset.backgroundColor = colors.bar;
                dataset.borderColor = colors.border;
                weeklySalesChart.options.scales.x.ticks.color = colors.foreground;
                weeklySalesChart.options.scales.y.ticks.color = colors.foreground;
                weeklySalesChart.options.scales.y.grid.color = colors.grid;
                weeklySalesChart.update('none');
            }

            document.addEventListener('app:theme-changed', updateWeeklySalesTheme);
            document.addEventListener('app:page-unloading', () => {
                document.removeEventListener('app:theme-changed', updateWeeklySalesTheme);
                weeklySalesChart.destroy();
            }, {once: true});
        </script>
    @endif
@endsection
