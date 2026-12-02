<x-layouts::auth :title="__('Confirm it\'s you')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Confirm it\'s you')"
            :description="__('This is a secure area of the application. Please confirm it\'s you before continuing.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        {{-- @chisel-passkeys --}}
        <x-passkey-verify
            options-route="passkey.confirm-options"
            submit-route="passkey.confirm"
            :label="__('Confirm with passkey')"
            :loading-label="__('Confirming...')"
            :separator="__('Or confirm with an emailed code')"
        />
        {{-- @end-chisel-passkeys --}}

        <livewire:auth.confirm-with-code />
    </div>
</x-layouts::auth>
