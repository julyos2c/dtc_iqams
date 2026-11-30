<x-mail::message>
# Reset your IQAMS password

Hello {{ $user->name }},

A password reset was requested for your IQAMS account, either by you or by your IQAMS administrator.

<x-mail::panel>
**Your username:** {{ $user->username }}
</x-mail::panel>

Open the private link below to choose a new password. Only you will know it; administrators cannot see or retrieve passwords.

<x-mail::button :url="$url" color="success">
Choose a new password
</x-mail::button>

This link can be used **once** and expires in **{{ $expires }} minutes**. Your current password keeps working until you complete the reset. If the link expires, request another at [{{ $forgotUrl }}]({{ $forgotUrl }}).

**Security notice:** if you did not request this, you can ignore this email. Your password will not change unless the link is used. IQAMS staff will never ask for your password.

Danao Technological College<br>
IQAMS
</x-mail::message>
