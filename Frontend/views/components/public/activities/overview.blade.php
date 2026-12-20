@props(['posts'])
@php($counts = array_count_values(array_column($posts, 'category')))
<nav class="activity-stats" aria-label="Published stories by topic">
    @foreach ([
        ['All', 'All Activities', 'calendar', count($posts)],
        ['Education', 'Education', 'learning', $counts['Education'] ?? 0],
        ['Health', 'Health & Wellness', 'heart', $counts['Health'] ?? 0],
        ['Faith & Community', 'Faith & Community', 'church', ($counts['Faith'] ?? 0) + ($counts['Community'] ?? 0)],
    ] as [$topic, $label, $icon, $count])
        @php($first = collect($posts)->first(fn ($post) => $topic === 'All' || in_array($post['category'], explode(' & ', $topic), true)))
        <a @if ($first) href="{{ $first['url'] }}" aria-haspopup="dialog" aria-expanded="false" @else aria-disabled="true" @endif
           data-stat="{{ $topic }}">
            <span class="stat-icon"><x-public.icon :name="$icon" /></span>
            <strong>{{ $label }}</strong>
            <span class="stat-count"><span data-count>{{ $count }}</span> {{ $count === 1 ? 'story' : 'stories' }}</span>
            @if ($first)
                <span class="stat-explore">Explore <x-public.icon name="arrow" /></span>
            @endif
        </a>
    @endforeach
</nav>
