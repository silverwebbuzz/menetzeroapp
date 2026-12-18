@extends('layouts.public')

@section('title', 'Enter your code — MENetZero Smart inputs')

@push('styles')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<section class="mkt-section">
    <div class="mkt-container max-w-md">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-8">
            <h1 class="text-2xl font-bold text-gray-900">Check your email</h1>
            <p class="text-gray-600 mt-2">
                We sent a 6-digit code to <strong>{{ $lead->email }}</strong>. It works for {{ config('bills.smart_inputs.otp_minutes') }} minutes.
                If you can’t see it, check your spam folder.
            </p>

            @if (session('status'))
                <div class="mkt-alert-success mt-4">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="mkt-alert-error mt-4">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('smart-inputs.verify') }}" class="mt-6 space-y-4">
                @csrf
                <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus
                       placeholder="123456" class="mkt-form-input text-center text-2xl tracking-[0.4em] font-semibold">
                <button type="submit" class="mkt-btn mkt-btn-primary mkt-btn-block">Continue</button>
            </form>

            <div class="mt-6 flex items-center justify-between text-sm">
                <form method="POST" action="{{ route('smart-inputs.resend') }}">
                    @csrf
                    <button type="submit" class="mkt-text-brand hover:underline">Send a new code</button>
                </form>
                <a href="{{ route('smart-inputs.index') }}#try" class="text-gray-500 hover:underline">Use a different email</a>
            </div>
        </div>
    </div>
</section>
@endsection
