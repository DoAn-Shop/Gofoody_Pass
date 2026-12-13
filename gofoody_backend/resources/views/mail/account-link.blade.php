<x-mail::message>
# {{ __("mail.account_link.$purpose.heading") }}

{{ __("mail.account_link.$purpose.intro", ['role' => $role->label()]) }}

<x-mail::button :url="$url">
{{ __("mail.account_link.$purpose.action") }}
</x-mail::button>

{{ __("mail.account_link.$purpose.expiry", ['minutes' => $minutes, 'hours' => intdiv($minutes, 60)]) }}

{{ __("mail.account_link.$purpose.ignore") }}

{{ config('app.name') }}
</x-mail::message>
