{{-- Dito nakikita ang guardian communication records para masundan ang notices para sa napiling application. --}}
@if ($application)
    <section aria-labelledby="guardian-communications">
        <h2 id="guardian-communications">Guardian communications</h2>
        <p>Contact preference: {{ match ($application->contact_preference) { 'both' => 'Email and SMS', 'sms' => 'SMS', 'phone' => 'Phone follow-up', 'email' => 'Email', default => 'Previously recorded contact details' } }}</p>
        @forelse ($application->guardianNotices as $notice)
            <p>{{ ucfirst($notice->kind) }} ? {{ strtoupper($notice->channel) }} ? {{ match ($notice->status) {
                'accepted' => 'Accepted by provider', 'call_needed' => 'Phone follow-up needed',
                'completed' => 'Phone follow-up completed', 'sending', 'uncertain' => 'Verify with provider',
                default => ucfirst($notice->status),
            } }}</p>
            @if (in_array($notice->status, ['failed', 'call_needed'], true))
                <form method="POST" action="{{ route('ppi-notices.update', [$application, $notice]) }}">
                    @csrf
                    <button type="submit">{{ $notice->status === 'failed' ? 'Retry '.strtoupper($notice->channel) : 'Mark call completed' }}</button>
                </form>
            @endif
        @empty
            <p>No guardian communications recorded.</p>
        @endforelse
    </section>
@endif
