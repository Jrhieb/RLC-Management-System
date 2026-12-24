@php
    $activeAppointment = $appointments->firstWhere('cancelled_at', null);
    $rescheduling = $ppi && $activeAppointment;
    $appointmentCancellation = old('action') === 'cancel';
@endphp

<div class="grid items-start gap-5 lg:grid-cols-2">
    <section id="case-contact-form" class="scroll-mt-20 space-y-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:p-5" aria-labelledby="case-contact-form-title">
        <h3 id="case-contact-form-title" class="font-semibold">Record a manual contact</h3>
        @if ($feedbackSection === 'contact')
            <p role="status" data-rlc-toast class="rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-800">{{ session('status') }}</p>
        @endif
        <form data-rlc-form="{{ auth()->id() }}" method="post" action="{{ route('applications.contacts.store', $application) }}#case-contact-form" class="grid gap-4 sm:grid-cols-2">
            @csrf
            <input type="hidden" name="_work_section" value="contact">
            <flux:input type="datetime-local" name="contact_at" label="Contact date and time (Philippine time)" :value="old('contact_at')" required />
            <flux:select name="method" label="Method" required>
                <flux:select.option value="">Choose method</flux:select.option>
                @foreach ($contactMethods as $value => $label)
                    <flux:select.option :value="$value" :selected="$sourceForm !== 'guardian' && old('method') === $value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select name="outcome" label="Outcome" required>
                <flux:select.option value="">Choose outcome</flux:select.option>
                @foreach ($contactOutcomes as $value => $label)
                    <flux:select.option :value="$value" :selected="old('outcome') === $value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input type="date" name="follow_up_on" label="Next follow-up date (optional)" :value="old('follow_up_on')" />
            <div class="space-y-3 sm:col-span-2">
                <flux:textarea name="summary" label="Brief summary" rows="3" maxlength="1000" :error:message="$formErrors->first('summary') ?: null" required>{{ old('summary') }}</flux:textarea>
                <flux:textarea name="private_notes" label="Private staff notes (optional)" rows="3" maxlength="5000">{{ old('private_notes') }}</flux:textarea>
                <p class="text-xs text-zinc-600 dark:text-zinc-300">Do not include passwords, verification codes, reset links, call recordings, or unnecessary sensitive information.</p>
                <flux:button type="submit" variant="primary">Record contact</flux:button>
            </div>
        </form>
    </section>

    <section id="case-appointment-form" class="scroll-mt-20 space-y-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:p-5" aria-labelledby="case-appointment-form-title">
        <h3 id="case-appointment-form-title" class="font-semibold">Assessment appointments</h3>
        @if ($feedbackSection === 'appointment')
            <p role="status" data-rlc-toast class="rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-800">{{ session('status') }}</p>
        @endif
        @if (! $ppi || $canAssess)
            <form data-rlc-form="{{ auth()->id() }}" method="post" action="{{ route('applications.appointments.store', $application) }}#case-appointment-form" class="grid gap-4 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="request_key" value="{{ $appointmentCancellation ? (string) \Illuminate\Support\Str::uuid() : old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                @if ($rescheduling)
                    <input type="hidden" name="action" value="reschedule">
                    <input type="hidden" name="appointment_id" value="{{ $activeAppointment->id }}">
                @endif
                <flux:input type="datetime-local" name="scheduled_at" label="Confirmed date and time (Philippine time)" :value="old('scheduled_at')" required />
                <flux:input name="location_or_method" label="Location or method" :value="old('location_or_method')" maxlength="255" required />
                <div class="space-y-3 sm:col-span-2">
                    <flux:textarea name="instructions" label="Applicant instructions" rows="3" maxlength="3000" required>{{ old('instructions') }}</flux:textarea>
                    <flux:checkbox name="confirmed" value="1" label="I confirm these appointment details." :checked="! $appointmentCancellation && old('confirmed') == 1" required />
                    <flux:button type="submit">{{ $rescheduling ? 'Reschedule appointment' : 'Save confirmed appointment' }}</flux:button>
                </div>
            </form>
            @if ($rescheduling)
                <details class="space-y-3 border-t border-zinc-200 pt-3 dark:border-zinc-700" @if ($appointmentCancellation) open @endif>
                    <summary class="cursor-pointer text-sm font-medium">Cancel appointment</summary>
                    <form data-rlc-form="{{ auth()->id() }}" method="post" action="{{ route('applications.appointments.store', $application) }}#case-appointment-form" class="space-y-3">
                        @csrf
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="request_key" value="{{ $appointmentCancellation ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
                        <input type="hidden" name="appointment_id" value="{{ $activeAppointment->id }}">
                        <flux:checkbox name="confirmed" value="1" label="I confirm cancellation of this appointment." required />
                        <flux:button type="submit" variant="danger">Cancel appointment</flux:button>
                    </form>
                </details>
            @endif
        @else
            <p class="text-sm text-zinc-600 dark:text-zinc-300">Scheduling is unavailable at this stage.</p>
        @endif
        @if ($appointments->isNotEmpty())
            <flux:link href="#case-appointment-history">View appointment history</flux:link>
        @endif
    </section>
</div>
