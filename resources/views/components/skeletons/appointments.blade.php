<div class="space-y-5" aria-hidden="true">
    <div class="mb-5 flex flex-wrap items-start justify-between gap-3"><div class="space-y-3"><div class="skeleton-block h-11 w-64 rounded-lg"></div><div class="skeleton-block h-4 w-80 max-w-full rounded"></div></div><div class="skeleton-block h-10 w-32 rounded-lg"></div></div>
    <div class="grid grid-cols-2 gap-2"><div class="skeleton-block h-12 rounded-lg"></div><div class="skeleton-block h-12 rounded-lg"></div></div>
    <div class="mb-8 grid gap-4 lg:grid-cols-2">
        @foreach (range(1, 2) as $card)
            <section class="rounded-xl border border-maroon/10 bg-white p-4 shadow-sm sm:p-5"><div class="skeleton-block mb-5 h-5 w-40 rounded"></div><div class="skeleton-block mb-4 h-11 rounded-lg"></div><div class="skeleton-block mb-4 h-11 rounded-lg"></div><div class="skeleton-block h-11 rounded-lg"></div></section>
        @endforeach
    </div>
    <section class="mb-6 rounded-xl border border-maroon/10 bg-white p-4 shadow-sm sm:p-5"><div class="skeleton-block mb-3 h-6 w-64 rounded"></div><div class="skeleton-block mb-5 h-4 w-80 max-w-full rounded"></div><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1.5fr_auto]">@foreach (range(1, 4) as $field)<div class="skeleton-block h-11 rounded-lg"></div>@endforeach</div></section>
    <section class="overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm">
        <div class="border-b border-maroon/10 p-4"><div class="skeleton-block mb-4 h-8 w-48 rounded"></div><div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">@foreach (range(1, 5) as $field)<div class="skeleton-block h-10 rounded-lg"></div>@endforeach</div></div>
        <div class="overflow-hidden p-4"><div class="skeleton-block mb-4 h-8 rounded"></div>@foreach (range(1, 6) as $row)<div class="skeleton-block mb-3 h-12 rounded"></div>@endforeach</div>
    </section>
</div>
