<x-layouts::auth :title="__('Verify your email')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Verify your email')"
            :description="__('Confirm that you want to verify the email address associated with this account.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        @if ($errors->has('token'))
            <flux:text class="text-center text-red-600">{{ $errors->first('token') }}</flux:text>
        @else
            <div id="token-missing" class="text-center">
                <flux:text>{{ __('Open this page using the verification link sent to your email.') }}</flux:text>
            </div>
        @endif

        <form id="token-verification-form" method="POST" action="{{ route('verification.token.verify') }}" class="hidden flex-col gap-6">
            @csrf
            <input type="hidden" name="token" value="">

            <flux:button type="submit" variant="primary" class="w-full">
                {{ __('Confirm email verification') }}
            </flux:button>
        </form>

        <script>
            (() => {
                const token = new URLSearchParams(window.location.hash.slice(1)).get('token');
                const form = document.getElementById('token-verification-form');
                const input = form?.querySelector('input[name="token"]');

                if (/^[1-9][0-9]{0,19}\.[a-f0-9]{64}$/.test(token ?? '') && input) {
                    input.value = token;
                    form.classList.remove('hidden');
                    form.classList.add('flex');
                    document.getElementById('token-missing')?.classList.add('hidden');
                }

                window.history.replaceState(null, '', window.location.pathname + window.location.search);
            })();
        </script>
    </div>
</x-layouts::auth>