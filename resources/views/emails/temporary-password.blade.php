<x-mail::layout>
<x-slot:header>
<x-mail::header :url="$loginUrl">VeriFaceX</x-mail::header>
</x-slot:header>

# Your VeriFaceX account is ready

Hello {{ $recipientName }},

Welcome to VeriFaceX, the attendance and entry-monitoring system for Visayas State University Alangalang.

An administrator has created your **{{ $roleName }}** account for VeriFaceX.

## Your sign-in details

<x-mail::panel>
**University ID:** {{ $universityId }}

<strong>Temporary password:</strong> <code>{{ $temporaryPassword }}</code>
</x-mail::panel>

## Get started

1. Open VeriFaceX using the button below.
2. Login with your University ID and the temporary password above.
3. Set a new password when prompted before continuing to your portal.

<x-mail::button :url="$loginUrl" color="success">
Sign in to VeriFaceX
</x-mail::button>

If the button does not work, copy this address into your browser:<br>
[{{ $loginUrl }}]({{ $loginUrl }})

**Keep your account secure:** do not share or forward this email. Your temporary password stops working after you replace it. An administrator will never need your new password.

If you did not expect this account or need help signing in, contact your VeriFaceX administrator through your university's usual support channel.

Regards,<br>
**VeriFaceX Administration**<br>
Visayas State University Alangalang

---
This is an automated account-creation message. It does not confirm attendance or verify ownership of your email address.
<x-slot:footer>
<x-mail::footer>
&copy; {{ date('Y') }} VeriFaceX. All rights reserved.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
