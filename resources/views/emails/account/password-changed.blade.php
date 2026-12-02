<x-mail::message>
# Your IQAMS password was changed

Hello {{ $user->name }},

The password for your IQAMS account (**{{ $user->username }}**) was changed on **{{ $changedAt }}**.

If you made this change, no action is needed. You can sign in here:

<x-mail::button :url="$loginUrl">
Sign in to IQAMS
</x-mail::button>

**Did not change your password?** Reset it immediately at [{{ $forgotUrl }}]({{ $forgotUrl }}) and contact your IQAMS administrator. Other signed-in sessions were signed out where applicable.

This message does not contain your password. IQAMS staff will never ask for it.

Danao Technological College<br>
IQAMS
</x-mail::message>
