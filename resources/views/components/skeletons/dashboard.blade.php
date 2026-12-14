<div class="space-y-5" aria-hidden="true">
    <div class="mb-7 flex flex-col justify-between gap-5 xl:flex-row xl:items-end">
        <div class="space-y-3">
            <div class="skeleton-block h-3 w-36 rounded"></div>
            <div class="skeleton-block h-12 w-80 max-w-full rounded-lg"></div>
            <div class="skeleton-block h-4 w-72 max-w-full rounded"></div>
        </div>
        <div class="flex gap-2"><div class="skeleton-block h-12 w-36 rounded-xl"></div><div class="skeleton-block h-12 w-28 rounded-xl"></div><div class="skeleton-block h-12 w-36 rounded-xl"></div></div>
    </div>
    <div class="grid gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(320px,0.8fr)]">
        <div class="min-w-0 space-y-5">
            <section class="rounded-2xl border border-maroon/10 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5 space-y-3"><div class="skeleton-block h-3 w-28 rounded"></div><div class="skeleton-block h-8 w-44 rounded"></div><div class="skeleton-block h-3 w-52 rounded"></div></div>
                <div class="skeleton-block h-[220px] rounded-xl sm:h-[260px]"></div>
            </section>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach (range(1, 4) as $card)
                    <div class="rounded-2xl border border-maroon/10 bg-white p-4 shadow-sm"><div class="skeleton-block h-3 w-24 rounded"></div><div class="skeleton-block mt-3 h-8 w-28 rounded"></div><div class="skeleton-block mt-2 h-3 w-32 rounded"></div></div>
                @endforeach
            </div>
        </div>
        <section class="rounded-2xl border border-maroon/10 bg-white p-5 shadow-sm sm:p-6">
            <div class="mb-5 space-y-3"><div class="skeleton-block h-3 w-28 rounded"></div><div class="skeleton-block h-8 w-56 rounded"></div></div>
            <div class="space-y-3">@foreach (range(1, 6) as $row)<div class="skeleton-block h-12 rounded-xl"></div>@endforeach</div>
            <div class="mt-6 border-t border-maroon/10 pt-5"><div class="skeleton-block mb-4 h-4 w-36 rounded"></div><div class="skeleton-block h-24 rounded-xl"></div></div>
        </section>
    </div>
    <div class="grid gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(300px,0.8fr)]">
        <section class="overflow-hidden rounded-2xl border border-maroon/10 bg-white shadow-sm">
            <div class="border-b border-maroon/10 px-5 py-4"><div class="skeleton-block h-7 w-60 rounded"></div></div>
            <div class="space-y-4 p-5">@foreach (range(1, 5) as $row)<div class="skeleton-block h-8 rounded"></div>@endforeach</div>
        </section>
        <section class="rounded-2xl border border-maroon/10 bg-white p-5 shadow-sm"><div class="skeleton-block mb-5 h-7 w-52 rounded"></div><div class="space-y-4">@foreach (range(1, 5) as $row)<div class="skeleton-block h-10 rounded-xl"></div>@endforeach</div></section>
    </div>
</div>
