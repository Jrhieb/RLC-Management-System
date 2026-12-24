<section id="case-history" aria-labelledby="case-history-title" class="scroll-mt-20 space-y-5 border-t border-zinc-200 pt-5 dark:border-zinc-700 [&_table]:w-full [&_table]:text-sm [&_td]:border-t [&_td]:border-zinc-200 [&_td]:px-3 [&_td]:py-2.5 [&_td]:align-top [&_th]:bg-zinc-50 [&_th]:px-3 [&_th]:py-2 [&_th]:text-start [&_th]:font-medium dark:[&_td]:border-zinc-700 dark:[&_th]:bg-zinc-800">
    <h2 id="case-history-title" class="text-xl font-semibold">History</h2>
    <section class="space-y-2" aria-labelledby="case-contact-history-title">
        <h3 id="case-contact-history-title" class="font-semibold">Private contact history</h3>
        @if ($contacts->isEmpty())
            <p class="text-sm text-zinc-600 dark:text-zinc-300">No contacts recorded.</p>
        @else
            <div tabindex="0" role="region" aria-labelledby="case-contact-history-title" class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-[48rem]">
                    <thead><tr>
                        <th scope="col">Date and time (PHT)</th><th scope="col">Method</th><th scope="col">Outcome</th>
                        <th scope="col">Summary</th><th scope="col">Follow-up</th><th scope="col">Staff member</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($contacts as $contact)
                            <tr>
                                <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($contact->contact_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</td>
                                <td>{{ $contactMethods[$contact->method] ?? \Illuminate\Support\Str::headline($contact->method) }}</td>
                                <td>{{ $contactOutcomes[$contact->outcome] ?? \Illuminate\Support\Str::headline($contact->outcome) }}</td>
                                <td class="min-w-44 max-w-md">
                                    <p class="whitespace-pre-line">{{ $contact->summary }}</p>
                                    @if ($contact->private_notes)
                                        <details class="mt-2 space-y-1">
                                            <summary class="cursor-pointer font-medium">Private notes</summary>
                                            <p class="whitespace-pre-line">{{ $contact->private_notes }}</p>
                                        </details>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">{{ $contact->follow_up_on ?: '—' }}</td>
                                <td>{{ $contact->actor_name ?? 'Former staff member' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section id="case-appointment-history" class="scroll-mt-20 space-y-2" aria-labelledby="case-appointment-history-title">
        <h3 id="case-appointment-history-title" class="font-semibold">Appointment history</h3>
        @if ($appointments->isEmpty())
            <p class="text-sm text-zinc-600 dark:text-zinc-300">No appointments recorded.</p>
        @else
            <div tabindex="0" role="region" aria-labelledby="case-appointment-history-title" class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-[34rem]">
                    <thead><tr><th scope="col">Date and time (PHT)</th><th scope="col">Location or method</th><th scope="col">Instructions</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($appointments as $appointment)
                            <tr>
                                <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($appointment->scheduled_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</td>
                                <td>{{ $appointment->location_or_method }}</td>
                                <td class="min-w-40 max-w-md whitespace-pre-line">{{ $appointment->instructions }}</td>
                                <td>{{ $appointment->cancelled_at ? 'Cancelled or replaced' : 'Confirmed' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section id="case-email-history" class="scroll-mt-20 space-y-2" aria-labelledby="case-email-history-title">
        <h3 id="case-email-history-title" class="font-semibold">Applicant email status</h3>
        @if ($feedbackSection === 'email')
            <p role="status" data-rlc-toast class="rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-800">{{ session('status') }}</p>
        @endif
        @if ($emails->isEmpty())
            <p class="text-sm text-zinc-600 dark:text-zinc-300">No applicant emails recorded.</p>
        @else
            <div tabindex="0" role="region" aria-labelledby="case-email-history-title" class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-[34rem]">
                    <thead><tr><th scope="col">Subject</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
                    <tbody>
                        @foreach ($emails as $email)
                            <tr>
                                <td>{{ $email->subject }}</td>
                                <td class="max-w-64">
                                    <p class="font-medium">{{ ucfirst($email->status) }}</p>
                                    @if ($email->status === 'accepted')
                                        <p>{{ $email->delivery_confirmed_at ? 'Recipient-reported receipt recorded' : 'Accepted by provider; delivery not confirmed' }}</p>
                                    @elseif (in_array($email->status, ['uncertain', 'sending'], true))
                                        <p>Check the provider before taking further action.</p>
                                    @endif
                                </td>
                                <td>
                                    @if ($email->status === 'failed')
                                        <form method="post" action="{{ route('applications.emails.retry', [$application, $email->id]) }}#case-email-history">
                                            @csrf
                                            <flux:button type="submit" size="sm">Retry email</flux:button>
                                        </form>
                                    @elseif ($email->status === 'accepted' && ! $email->delivery_confirmed_at)
                                        <form method="post" action="{{ route('applications.emails.receipt', [$application, $email->id]) }}#case-email-history" class="space-y-2">
                                            @csrf
                                            <flux:checkbox name="recipient_confirmed" value="1" label="The recipient confirmed they received this email." required />
                                            <flux:button type="submit" size="sm">Record receipt</flux:button>
                                        </form>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="space-y-2" aria-labelledby="case-review-history-title">
        <h3 id="case-review-history-title" class="font-semibold">Review history</h3>
        @if ($history->isEmpty())
            <p class="text-sm text-zinc-600 dark:text-zinc-300">No review history yet.</p>
        @else
            <div tabindex="0" role="region" aria-labelledby="case-review-history-title" class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-[34rem]">
                    <thead><tr><th scope="col">Date and time (PHT)</th><th scope="col">Action</th><th scope="col">Status</th><th scope="col">Staff member</th></tr></thead>
                    <tbody>
                        @foreach ($history as $event)
                            <tr>
                                <td class="whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($event->created_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</td>
                                <td>{{ \Illuminate\Support\Str::headline($event->event) }}</td>
                                <td>@include('applications.workspace-status', ['status' => $event->status])</td>
                                <td>{{ $event->actor_name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</section>
