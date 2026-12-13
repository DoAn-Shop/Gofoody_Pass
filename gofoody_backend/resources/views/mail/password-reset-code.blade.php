<x-mail::message>
# {{ __('mail.password_reset.heading') }}

{{ __('mail.password_reset.intro') }}

<x-mail::panel>
**{{ $code }}**
</x-mail::panel>

{{ __('mail.password_reset.expiry', ['minutes' => \App\Services\Auth\PasswordResetService::TTL_MINUTES]) }}

{{ __('mail.password_reset.ignore') }}

{{ __('mail.password_reset.warning') }}

{{ config('app.name') }}
</x-mail::message>
