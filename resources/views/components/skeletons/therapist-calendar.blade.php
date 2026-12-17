<div class="animate-pulse space-y-6" aria-hidden="true">
    <div class="h-12 w-72 rounded-lg bg-ink/10"></div>
    <div class="rounded-xl border border-maroon/10 bg-white p-5">
        <div class="flex justify-between">
            <div class="h-6 w-48 rounded bg-ink/10"></div>
            <div class="h-9 w-40 rounded bg-ink/10"></div>
        </div>
        <div class="mt-5 grid grid-cols-7 gap-2">
            @foreach (range(1, 14) as $cell)
                <div class="min-h-28 rounded border border-maroon/5 bg-cream/40"></div>
            @endforeach
        </div>
    </div>
</div>
