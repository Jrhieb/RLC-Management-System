<!DOCTYPE html>
{{-- Ito ang email body para sa application update gamit ang notice data na ipinasa ng backend. --}}
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="font-family: sans-serif; line-height: 1.6; color: #18181b;">
    <h1 style="font-size: 22px;">{{ $subjectLine }}</h1>
    <p style="white-space: pre-line;">{{ $applicantMessage }}</p>
    @if ($reference)
        <p>Application reference: {{ $reference }}</p>
        <p>Keep this reference for any follow-up about your application.</p>
    @endif
    <p>Risen Lord Church Philippines</p>
</body>
</html>
