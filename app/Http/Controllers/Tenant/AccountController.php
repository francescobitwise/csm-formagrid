<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\User;
use App\Support\TenantImpersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

final class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('tenant.account', [
            'user' => $user,
            'impersonating' => TenantImpersonation::isActive(),
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        if (TenantImpersonation::isActive()) {
            return back()->withErrors([
                'password' => 'Non puoi cambiare la password mentre entri come un altro utente.',
            ]);
        }

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', PasswordRule::defaults()],
        ], [
            'current_password.current_password' => 'La password attuale non è corretta.',
            'password.confirmed' => 'La conferma non coincide con la nuova password.',
            'password.different' => 'La nuova password deve essere diversa da quella attuale.',
        ]);

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
            'must_change_password' => false,
        ])->save();

        $request->session()->regenerate();
        $user->forceFill([
            'current_session_id' => $request->session()->getId(),
        ])->save();

        return redirect()
            ->route('tenant.account.edit')
            ->with('toast', 'Password aggiornata.');
    }
}
