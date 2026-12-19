<x-layouts::auth :title="__('Verify your email')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Verify your email')" :description="__('Enter the six-digit code sent to :email', ['email' => $email])" />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('google.otp.verify') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="code"
                :label="__('Verification code')"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                pattern="[0-9]{6}"
                maxlength="6"
                required
                autofocus
            />

            @error('code')
                <flux:text class="text-red-600">{{ $message }}</flux:text>
            @enderror

            <flux:button type="submit" variant="primary" class="w-full">
                {{ __('Verify and continue') }}
            </flux:button>
        </form>

        <form method="POST" action="{{ route('google.otp.resend') }}" class="text-center">
            @csrf
            <flux:button type="submit" variant="ghost">
                {{ __('Resend verification code') }}
            </flux:button>
        </form>
    </div>

    @include('components.auth.otp-code-autofill')
</x-layouts::auth>