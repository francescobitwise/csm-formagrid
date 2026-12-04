@php
    $passwordIntent = 'set_learner_password_'.$learner->id;
    $passwordErrorBag = 'learner_password_'.$learner->id;
@endphp

<form method="post" action="{{ route('tenant.admin.learners.password.update', $learner) }}" class="space-y-4" id="set-learner-password-form-{{ $learner->id }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="form_intent" value="{{ $passwordIntent }}">

    <p class="text-sm text-base-content/65">
        Imposta una password per {{ $learner->displayName() }}. L’allievo potrà usarla subito. Una sessione già aperta viene chiusa.
    </p>

    <div class="form-control w-full">
        <label class="label" for="learner_password_{{ $learner->id }}">
            <span class="label-text">Nuova password</span>
        </label>
        <input id="learner_password_{{ $learner->id }}" name="password" type="password" class="input input-bordered w-full" required autocomplete="new-password">
        @error('password', $passwordErrorBag) <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
    </div>

    <div class="form-control w-full">
        <label class="label" for="learner_password_confirmation_{{ $learner->id }}">
            <span class="label-text">Conferma password</span>
        </label>
        <input id="learner_password_confirmation_{{ $learner->id }}" name="password_confirmation" type="password" class="input input-bordered w-full" required autocomplete="new-password">
    </div>

    <label class="flex cursor-pointer items-start gap-3 text-sm">
        <input type="hidden" name="send_credentials_email" value="0">
        <input type="checkbox" name="send_credentials_email" value="1" class="checkbox checkbox-primary mt-0.5 shrink-0" @checked(old('form_intent') === $passwordIntent && old('send_credentials_email'))>
        <span>
            <span class="font-medium">Invia la nuova password via email</span>
            <span class="mt-0.5 block text-xs text-base-content/60">Se non la spunti, comunicala tu all’allievo.</span>
        </span>
    </label>
</form>
