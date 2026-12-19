{{-- Binabasa ang current step para pareho ang progress display sa registration page at dialog. --}}
@props(['step' => 1, 'headingId' => 'registration-team-title'])
<div class="registration-panel">
    <aside class="registration-brand registration-brand--devices" aria-labelledby="{{ $headingId }}">
        <div class="registration-brand__message">
            <h2 id="{{ $headingId }}">Start Here.<br>Make an Impact.</h2>
            <p>Driven by Faith. Powered by Innovation.</p>
        </div>
        <div class="registration-brand__devices" aria-hidden="true">
            <img src="{{ asset('images/homepage/staff-registration-assets4.png') }}" width="1080" height="1350" alt="">
            <img src="{{ asset('images/homepage/staff-registration-assets1.png') }}" width="1080" height="1350" alt="">
        </div>
        <ol class="registration-sr-only" aria-label="Registration progress">
            @foreach (['Create Account', 'Verify Email', 'Account Review'] as $label)
                <li @if ($loop->iteration === (int) $step) aria-current="step" @endif>{{ $label }}</li>
            @endforeach
        </ol>
    </aside>
    <div class="registration-content">{{ $slot }}</div>
</div>
