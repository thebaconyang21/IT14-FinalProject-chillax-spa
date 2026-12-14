<div class="space-y-5" aria-hidden="true">
    <div class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div class="space-y-3"><div class="skeleton-block h-12 w-80 max-w-full rounded-lg"></div><div class="skeleton-block h-4 w-72 rounded"></div></div><div class="flex gap-2"><div class="skeleton-block h-11 w-32 rounded-lg"></div><div class="skeleton-block h-11 w-36 rounded-lg"></div></div></div>
    <div class="grid min-w-0 items-start gap-5 xl:grid-cols-[minmax(0,1.45fr)_minmax(320px,0.8fr)]">
        <section class="min-w-0 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm">
            <div class="flex flex-col gap-3 border-b border-maroon/10 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5"><div><div class="skeleton-block h-5 w-28 rounded"></div><div class="skeleton-block mt-2 h-3 w-48 rounded"></div></div><div class="skeleton-block h-11 w-64 max-w-full rounded-full"></div></div>
            <div class="overflow-hidden p-4"><div class="skeleton-block mb-4 h-8 rounded"></div>@foreach (range(1, 7) as $row)<div class="skeleton-block mb-3 h-14 rounded"></div>@endforeach</div>
        </section>
        <aside class="space-y-5">
            <section class="overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm"><div class="border-b border-maroon/10 px-5 py-4"><div class="skeleton-block h-5 w-40 rounded"></div></div><div class="space-y-4 p-5"><div class="flex gap-4"><div class="skeleton-block h-14 w-14 rounded-full"></div><div class="flex-1 space-y-2"><div class="skeleton-block h-5 w-40 rounded"></div><div class="skeleton-block h-4 w-28 rounded"></div></div></div><div class="grid grid-cols-2 gap-3"><div class="skeleton-block h-20 rounded-lg"></div><div class="skeleton-block h-20 rounded-lg"></div></div></div></section>
            @foreach (range(1, 2) as $card)<section class="overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm"><div class="border-b border-maroon/10 px-5 py-4"><div class="skeleton-block h-7 w-48 rounded"></div><div class="skeleton-block mt-2 h-3 w-36 rounded"></div></div><div class="space-y-3 p-5">@foreach (range(1, 2) as $row)<div class="skeleton-block h-10 rounded"></div>@endforeach</div></section>@endforeach
        </aside>
    </div>
</div>
