{{-- Grouped application details, the same groups as the drawer. --}}
@foreach (array_intersect_key(\App\Services\ApplicationSummary::sections($case, $household), array_flip($groups)) as $title => $fields)
    <section>
        <h2>{{ $title }}</h2>
        <dl>
            @foreach ($fields as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ filled($value) ? $value : '—' }}</dd></div>
            @endforeach
        </dl>
    </section>
@endforeach
