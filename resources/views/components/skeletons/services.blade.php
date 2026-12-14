<div class="space-y-5" aria-hidden="true">
    <div class="mb-7 flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div class="space-y-3"><div class="skeleton-block h-12 w-80 max-w-full rounded-lg"></div><div class="skeleton-block h-4 w-72 rounded"></div></div><div class="skeleton-block h-11 w-32 rounded-lg"></div></div>
    <div class="skeleton-block mb-5 h-14 rounded-xl"></div>
    <section class="mb-7 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm">
        <div class="border-b border-maroon/10 px-5 py-4"><div class="skeleton-block h-5 w-32 rounded"></div><div class="skeleton-block mt-2 h-3 w-44 rounded"></div></div>
        <div class="overflow-hidden p-4"><div class="skeleton-block mb-4 h-9 rounded"></div>@foreach (range(1, 6) as $row)<div class="skeleton-block mb-3 h-14 rounded"></div>@endforeach</div>
    </section>
    <section class="overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm">
        <div class="flex flex-col justify-between gap-3 border-b border-maroon/10 px-5 py-4 sm:flex-row sm:items-center"><div><div class="skeleton-block h-8 w-36 rounded"></div><div class="skeleton-block mt-2 h-3 w-52 rounded"></div></div><div class="skeleton-block h-10 w-32 rounded-lg"></div></div>
        <div class="overflow-hidden p-4"><div class="skeleton-block mb-4 h-9 rounded"></div>@foreach (range(1, 4) as $row)<div class="skeleton-block mb-3 h-14 rounded"></div>@endforeach</div>
    </section>
</div>
