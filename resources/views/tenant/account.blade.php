<x-layouts.tenant :title="'Account — '.tenant('organization_name')">
    <div class="mx-auto max-w-xl px-4 py-10 lg:px-6">
        <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">Account</h1>
        <p class="mt-1 text-sm text-base-content/65">I dati con cui accedi. La password la puoi cambiare qui.</p>

        <div class="mt-6 rounded-box border border-base-300 bg-base-100 p-5">
            <dl class="space-y-3 text-sm">
                <div>
                    <dt class="text-base-content/60">Nome</dt>
                    <dd class="font-medium">{{ $user->displayName() }}</dd>
                </div>
                <div>
                    <dt class="text-base-content/60">Email</dt>
                    <dd class="font-medium">{{ $user->email }}</dd>
                </div>
            </dl>
        </div>

        <div class="mt-6 rounded-box border border-base-300 bg-base-100 p-5">
            <h2 class="text-lg font-semibold">Cambia password</h2>

            @if ($impersonating)
                <p class="mt-2 text-sm text-base-content/70">
                    Stai entrando come un altro utente: da qui non puoi cambiare la sua password.
                </p>
            @else
                <p class="mt-2 text-sm text-base-content/65">
                    Servono la password attuale e una nuova di almeno 8 caratteri. Le altre sessioni aperte vengono chiuse.
                </p>

                <form method="post" action="{{ route('tenant.account.password.update') }}" class="mt-5 space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="form-control w-full">
                        <label class="label" for="current_password">
                            <span class="label-text font-medium">Password attuale</span>
                        </label>
                        <input id="current_password" name="current_password" type="password" class="input input-bordered w-full" required autocomplete="current-password">
                        @error('current_password')
                            <x-ui.field-error :message="$message" />
                        @enderror
                    </div>

                    <div class="form-control w-full">
                        <label class="label" for="password">
                            <span class="label-text font-medium">Nuova password</span>
                        </label>
                        <input id="password" name="password" type="password" class="input input-bordered w-full" required autocomplete="new-password">
                        @error('password')
                            <x-ui.field-error :message="$message" />
                        @enderror
                    </div>

                    <div class="form-control w-full">
                        <label class="label" for="password_confirmation">
                            <span class="label-text font-medium">Conferma nuova password</span>
                        </label>
                        <input id="password_confirmation" name="password_confirmation" type="password" class="input input-bordered w-full" required autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary">Salva password</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.tenant>
