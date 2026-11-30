@php
    $statusStyle = match ($status) {
        'approved' => 'bg-green-100 text-green-900 dark:bg-green-950 dark:text-green-200',
        'declined', 'did_not_pass_screening' => 'bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200',
        'closed' => 'bg-zinc-100 text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100',
        default => 'bg-amber-100 text-amber-950 dark:bg-amber-950 dark:text-amber-100',
    };
@endphp
<span class="inline-block rounded-full px-2.5 py-1 text-xs font-medium {{ $statusStyle }}">{{ \App\Services\ApplicationWorkspace::label($status) }}</span>
