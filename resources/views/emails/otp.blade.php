<x-mail::message>
# Sign-in code

{{ $purpose->mailLine() }}

**{{ $code }}**

If you did not request this code, you can ignore this email.

Thanks,<br>
{{ config('citymax.name') }}
</x-mail::message>
