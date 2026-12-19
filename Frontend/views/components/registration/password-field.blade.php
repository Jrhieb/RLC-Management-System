{{-- Shared ang password input at visibility control para pareho ang keyboard at form experience. --}}
@props(['name', 'label'])
<div class="registration-field">
    <label for="registration-{{ $name }}">{{ $label }}</label>
    <div class="registration-password">
        <input id="registration-{{ $name }}" name="{{ $name }}" type="password" required autocomplete="new-password"
            placeholder="{{ $label }}" passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
            @error($name) aria-invalid="true" aria-describedby="registration-{{ $name }}-error" @enderror>
        <button type="button" data-password-toggle aria-controls="registration-{{ $name }}" aria-label="Show {{ strtolower($label) }}" aria-pressed="false" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="staff-password-eye-slash" d="m3 3 18 18" stroke-linecap="round"/></svg></button>
    </div>
    @error($name)<p class="registration-error" id="registration-{{ $name }}-error" role="alert">{{ $message }}</p>@enderror
</div>
