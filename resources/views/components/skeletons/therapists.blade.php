<div class="space-y-5" aria-hidden="true">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div class="space-y-3"><div class="skeleton-block h-12 w-96 max-w-full rounded-lg"></div><div class="skeleton-block h-4 w-80 max-w-full rounded"></div></div><div class="skeleton-block h-11 w-36 rounded-lg"></div></div>
    <section class="mb-5 flex flex-col gap-3 rounded-xl border border-maroon/10 bg-white p-4 sm:flex-row sm:items-end sm:justify-between"><div class="grid gap-3 sm:grid-cols-2"><div class="skeleton-block h-10 w-44 rounded-lg"></div><div class="skeleton-block h-10 w-64 rounded-lg"></div></div><div class="skeleton-block h-10 w-32 rounded-lg"></div></section>
    <div class="skeleton-block h-4 w-80 rounded"></div>
    <div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">@foreach (range(1, 3) as $card)<section class="rounded-xl border border-maroon/10 bg-white p-5 shadow-sm"><div class="skeleton-block h-4 w-32 rounded"></div><div class="skeleton-block mt-4 h-9 w-28 rounded"></div><div class="skeleton-block mt-3 h-3 w-40 rounded"></div></section>@endforeach</div>
    <section class="min-w-0 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm">
        <div class="border-b border-maroon/10 px-5 py-4"><div class="skeleton-block h-5 w-40 rounded"></div><div class="skeleton-block mt-2 h-3 w-64 rounded"></div></div>
        <div class="overflow-hidden p-4"><div class="skeleton-block mb-4 h-9 rounded"></div>@foreach (range(1, 6) as $row)<div class="skeleton-block mb-3 h-14 rounded"></div>@endforeach</div>
    </section>
</div>
