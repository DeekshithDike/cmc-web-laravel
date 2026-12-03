<form method="post" action="{{ $verifyUrl }}" class="sa-form">
    @csrf
    <label>
        Email code
        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required>
    </label>
    @error('code')<p class="sa-field-error">{{ $message }}</p>@enderror
    @if (session('error'))
        <p class="sa-field-error">{{ session('error') }}</p>
    @endif
    @if (session('status'))
        <p class="sa-field-ok">{{ session('status') }}</p>
    @endif
    <button type="submit" class="sa-btn">Verify and sign in</button>
</form>
<form method="post" action="{{ $resendUrl }}" class="sa-inline-form">
    @csrf
    <button type="submit" class="sa-link-btn">Resend code</button>
</form>
