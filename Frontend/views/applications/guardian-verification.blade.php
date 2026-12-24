@if ($ppi->requiresGuardianVerification())
    <section id="application-guardian-verification" class="scroll-mt-20 space-y-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <h2 class="text-lg font-semibold">Guardian verification</h2>
        <p>Consent {{ $ppi->guardian_consented_at ? 'recorded' : 'missing' }}</p>
        <p>Status: <span class="rlcp-status" data-stage="{{ $ppi->guardianVerificationStatus() === 'verified' ? 'approved' : 'needs_information' }}"><span class="rlcp-status-dot" aria-hidden="true"></span>{{ ucfirst(str_replace('_', ' ', $ppi->guardianVerificationStatus())) }}</span></p>
        @can('verifyGuardian', $ppi)
            @if ($ppi->beneficiaryApplication?->status !== 'enrolled')
                @php($caseworkerGuardian = ($isAssignedCaseworker ?? false) && old('_work_section') === 'guardian')
                <form data-rlc-form="{{ auth()->id() }}" method="post" action="{{ route('ppi-applications.guardian-verification.store', $ppi) }}{{ ($isAssignedCaseworker ?? false) ? '#case-assessment' : '' }}" class="grid max-w-xl gap-4">
                    @csrf
                    @if ($isAssignedCaseworker ?? false)
                        <input type="hidden" name="_work_section" value="guardian">
                    @endif
                    <flux:field>
                        <flux:label>Outcome</flux:label>
                        <flux:select name="status" required>
                            <option value="pending">Pending</option>
                            <option value="verified" @selected($caseworkerGuardian && old('status') === 'verified')>Verified</option>
                            <option value="unable_to_verify" @selected($caseworkerGuardian && old('status') === 'unable_to_verify')>Unable to verify</option>
                        </flux:select>
                    </flux:field>
                    <flux:field>
                        <flux:label>Method</flux:label>
                        <flux:select name="method" required>
                            <option value="">Choose a method</option>
                            <option value="in_person" @selected($caseworkerGuardian && old('method') === 'in_person')>In person</option>
                            <option value="home_visit" @selected($caseworkerGuardian && old('method') === 'home_visit')>Home visit</option>
                            <option value="phone" @selected($caseworkerGuardian && old('method') === 'phone')>Phone contact check</option>
                        </flux:select>
                    </flux:field>
                    <flux:field>
                        <flux:label>Evidence checked</flux:label>
                        <flux:select name="evidence">
                            <option value="">Choose evidence when applicable</option>
                            @if ($ppi->guardian_relationship === 'Parent')
                                <option value="parent_birth_certificate_and_id" @selected($caseworkerGuardian && old('evidence') === 'parent_birth_certificate_and_id')>PSA/LCR birth certificate and parent ID or Barangay certificate</option>
                            @elseif ($ppi->guardian_relationship === 'Guardian')
                                <option value="court_order_and_id" @selected($caseworkerGuardian && old('evidence') === 'court_order_and_id')>Court guardianship order and guardian ID</option>
                                <option value="dswd_document_and_id" @selected($caseworkerGuardian && old('evidence') === 'dswd_document_and_id')>DSWD custody or certification document and guardian ID</option>
                                <option value="parent_authorization_and_barangay_certificate_and_id" @selected($caseworkerGuardian && old('evidence') === 'parent_authorization_and_barangay_certificate_and_id')>Signed parent authorization, Barangay guardianship certificate, and guardian ID</option>
                            @endif
                        </flux:select>
                    </flux:field>
                    <label class="flex items-start gap-3 text-sm"><input class="mt-0.5 size-5 shrink-0" type="checkbox" name="contact_confirmed" value="1" @checked($caseworkerGuardian && old('contact_confirmed') == 1)><span>Confirmed the guardian can be reached through the recorded contact channel</span></label>
                    <label class="flex items-start gap-3 text-sm"><input class="mt-0.5 size-5 shrink-0" type="checkbox" name="applicant_responded" value="1" @checked($caseworkerGuardian && old('applicant_responded') == 1)><span>The applicant or guardian responded or presented evidence during this check</span></label>
                    <flux:field>
                        <flux:label>Remarks (optional)</flux:label>
                        <flux:description>Do not enter ID numbers or document details.</flux:description>
                        <flux:textarea name="remarks" maxlength="500" rows="3">{{ $caseworkerGuardian ? old('remarks') : '' }}</flux:textarea>
                    </flux:field>
                    @if (! ($isAssignedCaseworker ?? false) || $caseworkerGuardian)
                        @foreach (['guardian_verification', 'status', 'method', 'evidence', 'contact_confirmed', 'applicant_responded', 'remarks'] as $field)
                            @error($field)<p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        @endforeach
                    @endif
                    <flux:button type="submit" variant="primary" class="w-full sm:w-fit">Save verification</flux:button>
                </form>
            @endif
        @endcan
    </section>
@endif
