<x-mail::message>
# Welcome to IQAMS

Hello {{ $user->name }},

An account has been created for you in **IQAMS**, the Danao Technological College attendance and academic management system.

<x-mail::panel>
**Your username:** {{ $user->username }}
</x-mail::panel>

To activate your account, open the private link below and create your own password. Nobody at the college, including administrators, will know or be able to see this password.

<x-mail::button :url="$url" color="success">
Activate my account
</x-mail::button>

This link can be used **once** and expires in **{{ $expires }} minutes**. If it expires, request a new one at [{{ $forgotUrl }}]({{ $forgotUrl }}) using this email address, or ask your administrator to resend the invitation.

**Security notice:** IQAMS staff will never ask for your password. If you were not expecting this account, you can ignore this email; no password has been set.

Danao Technological College<br>
IQAMS
</x-mail::message>
