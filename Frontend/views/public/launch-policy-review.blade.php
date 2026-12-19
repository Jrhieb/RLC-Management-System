@php($title = $policy === 'privacy' ? 'Privacy Notice' : 'Terms of Use')

<x-layouts::app :title="$title">
    <div class="mx-auto max-w-4xl space-y-6 px-5 py-8">
        <header class="space-y-3">
            <h1 class="text-2xl font-semibold">{{ $title }}</h1>
            <p class="text-sm">Draft for RLCP review. Confirm the privacy contact, data retention schedule, and policy wording before public release.</p>
            <nav class="flex flex-wrap gap-4 text-sm" aria-label="Policy drafts">
                <a class="underline underline-offset-4" href="{{ route('launch-review.privacy') }}" @if ($policy === 'privacy') aria-current="page" @endif>Privacy Notice draft</a>
                <a class="underline underline-offset-4" href="{{ route('launch-review.terms') }}" @if ($policy === 'terms') aria-current="page" @endif>Terms of Use draft</a>
            </nav>
        </header>

        @if ($policy === 'privacy')
            <article class="space-y-3 [&_h1]:text-lg [&_h1]:font-semibold [&_h2]:mt-6 [&_h2]:font-semibold [&_ul]:list-disc [&_ul]:ps-6 [&_ol]:list-decimal [&_ol]:ps-6">
                {!! \Illuminate\Support\Str::markdown(\Illuminate\Support\Str::after(file_get_contents(base_path('Frontend/views/public/ppi-privacy-staging-v1.md')), "\n"), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
            </article>
        @else
            <article class="space-y-5">
                <section class="space-y-2">
                    <h2 class="font-semibold">Using the RLCP website</h2>
                    <p>Risen Lord Church Phils., Inc. provides public information about its programs and community activities. Some services require a staff account or a program application.</p>
                </section>
                <section class="space-y-2">
                    <h2 class="font-semibold">Program applications</h2>
                    <p>Provide accurate information and submit details about another person only if you’re authorized to do so. RLCP reviews applications through its intake process. Submission begins the review and does not guarantee enrollment or assistance.</p>
                </section>
                <section class="space-y-2">
                    <h2 class="font-semibold">Staff access</h2>
                    <p>Staff accounts are for approved users. Keep account credentials private and access applicant or beneficiary information only as needed for assigned work. Contact RLCP if you suspect someone else has used your account.</p>
                </section>
                <section class="space-y-2">
                    <h2 class="font-semibold">Privacy and questions</h2>
                    <p>See the Privacy Notice for information about personal data and how to contact RLCP. Use the contact details on the RLCP website for questions about applications or staff access.</p>
                </section>
            </article>
        @endif
    </div>
</x-layouts::app>
