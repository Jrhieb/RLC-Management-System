@if ($ppi->requiresGuardianVerification())
    <section id="application-guardian-verification" class="scroll-mt-20 space-y-3 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <h2 class="text-lg font-semibold">Guardian verification</h2>
        <p>Consent {{ $ppi->guardian_consented_at ? 'recorded' : 'missing' }}</p>
        <p>Status: {{ ucfirst(str_replace('_', ' ', $ppi->guardianVerificationStatus())) }}</p>
        @can('verifyGuardian', $ppi)
            @if ($ppi->beneficiaryApplication?->status !== 'enrolled')
                @php($caseworkerGuardian = ($isAssignedCaseworker ?? false) && old('_work_section') === 'guardian')
                <form method="post" action="{{ route('ppi-applications.guardian-verification.store', $ppi) }}{{ ($isAssignedCaseworker ?? false) ? '#case-assessment' : '' }}" class="grid max-w-xl gap-3">
                    @csrf
                    @if ($isAssignedCaseworker ?? false)
                        <input type="hidden" name="_work_section" value="guardian">
                    @endif
                    <label>Outcome
                        <select name="status" required>
                            <option value="pending">Pending</option>
                            <option value="verified" @selected($caseworkerGuardian && old('status') === 'verified')>Verified</option>
                            <option value="unable_to_verify" @selected($caseworkerGuardian && old('status') === 'unable_to_verify')>Unable to verify</option>
                        </select>
                    </label>
                    <label>Method
                        <select name="method" required>
                            <option value="">Choose a method</option>
                            <option value="in_person" @selected($caseworkerGuardian && old('method') === 'in_person')>In person</option>
                            <option value="home_visit" @selected($caseworkerGuardian && old('method') === 'home_visit')>Home visit</option>
                            <option value="phone" @selected($caseworkerGuardian && old('method') === 'phone')>Phone contact check</option>
                        </select>
                    </label>
                    <label>Evidence checked
                        <select name="evidence">
                            <option value="">Choose evidence when applicable</option>
                            @if ($ppi->guardian_relationship === 'Parent')
                                <option value="parent_birth_certificate_and_id" @selected($caseworkerGuardian && old('evidence') === 'parent_birth_certificate_and_id')>PSA/LCR birth certificate and parent ID or Barangay certificate</option>
                            @elseif ($ppi->guardian_relationship === 'Guardian')
                                <option value="court_order_and_id" @selected($caseworkerGuardian && old('evidence') === 'court_order_and_id')>Court guardianship order and guardian ID</option>
                                <option value="dswd_document_and_id" @selected($caseworkerGuardian && old('evidence') === 'dswd_document_and_id')>DSWD custody or certification document and guardian ID</option>
                                <option value="parent_authorization_and_barangay_certificate_and_id" @selected($caseworkerGuardian && old('evidence') === 'parent_authorization_and_barangay_certificate_and_id')>Signed parent authorization, Barangay guardianship certificate, and guardian ID</option>
                            @endif
                        </select>
                    </label>
                    <label><input type="checkbox" name="contact_confirmed" value="1" @checked($caseworkerGuardian && old('contact_confirmed') == 1)> Confirmed the guardian can be reached through the recorded contact channel</label>
                    <label><input type="checkbox" name="applicant_responded" value="1" @checked($caseworkerGuardian && old('applicant_responded') == 1)> The applicant or guardian responded or presented evidence during this check</label>
                    <label>Remarks (optional)<textarea name="remarks" maxlength="500" placeholder="Do not enter ID numbers or document details.">{{ $caseworkerGuardian ? old('remarks') : '' }}</textarea></label>
                    @if (! ($isAssignedCaseworker ?? false) || $caseworkerGuardian)
                        @foreach (['guardian_verification', 'status', 'method', 'evidence', 'contact_confirmed', 'applicant_responded', 'remarks'] as $field)
                            @error($field)<p role="alert">{{ $message }}</p>@enderror
                        @endforeach
                    @endif
                    <button type="submit" class="w-fit rounded border px-4 py-2">Save verification</button>
                </form>
            @endif
        @endcan
    </section>
@endif
