<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Company;
use App\Models\Tenant\User;
use App\Notifications\TenantLearnerCredentialsNotification;
use App\Services\LearnerCsvImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class LearnerController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $learners = User::query()
            ->where('role', UserRole::Learner)
            ->when($q !== '', fn (Builder $query) => $this->applyLearnerSearch($query, $q))
            ->with('company')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('tenant.admin.learners.index', [
            'learners' => $learners,
            'q' => $q,
            'companies' => Company::query()->orderBy('name')->get(),
        ]);
    }

    public function indexForCompany(Request $request, Company $company): View
    {
        $q = trim((string) $request->query('q', ''));

        $learners = User::query()
            ->where('role', UserRole::Learner)
            ->where('company_id', $company->id)
            ->when($q !== '', fn (Builder $query) => $this->applyLearnerSearch($query, $q))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('tenant.admin.companies.learners.index', [
            'company' => $company,
            'learners' => $learners,
            'q' => $q,
        ]);
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('tenant.admin.learners.index', ['create' => 1]);
    }

    public function createForCompany(Company $company): RedirectResponse
    {
        return redirect()->route('tenant.admin.companies.learners.index', [
            'company' => $company,
            'create' => 1,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'tax_code' => ['required', 'string', 'max:32'],
            'phone' => ['required', 'string', 'max:64'],
            'company_id' => ['nullable', 'uuid', 'exists:companies,id'],
            'password' => ['nullable', 'string', Password::defaults()],
            'send_credentials_email' => ['sometimes', 'boolean'],
            'night_hours_override' => ['sometimes', 'boolean'],
        ]);

        $plain = $data['password'] ?? '';
        $mustChangePassword = ($plain === '');
        if ($plain === '') {
            $plain = Str::password(18, true, true, false, false);
        }

        $user = User::query()->create([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'tax_code' => strtoupper(trim($data['tax_code'])),
            'phone' => trim($data['phone']),
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'email' => strtolower($data['email']),
            'password' => $plain,
            'role' => UserRole::Learner,
            'company_id' => $data['company_id'] ?? null,
            'email_verified_at' => now(),
            'must_change_password' => $mustChangePassword,
            'night_hours_override' => $request->boolean('night_hours_override'),
        ]);

        if ($request->boolean('send_credentials_email')) {
            $user->notify(new TenantLearnerCredentialsNotification($plain));
            $user->update(['credentials_sent_at' => now()]);
        }

        return redirect()
            ->route('tenant.admin.learners.index')
            ->with('toast', 'Allievo creato.'.($request->boolean('send_credentials_email') ? ' Email con credenziali inviata.' : ''));
    }

    public function storeForCompany(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'tax_code' => ['required', 'string', 'max:32'],
            'phone' => ['required', 'string', 'max:64'],
            'password' => ['nullable', 'string', Password::defaults()],
            'send_credentials_email' => ['sometimes', 'boolean'],
            'night_hours_override' => ['sometimes', 'boolean'],
        ]);

        $plain = $data['password'] ?? '';
        $mustChangePassword = ($plain === '');
        if ($plain === '') {
            $plain = Str::password(18, true, true, false, false);
        }

        $user = User::query()->create([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'tax_code' => strtoupper(trim($data['tax_code'])),
            'phone' => trim($data['phone']),
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'email' => strtolower($data['email']),
            'password' => $plain,
            'role' => UserRole::Learner,
            'company_id' => $company->id,
            'email_verified_at' => now(),
            'must_change_password' => $mustChangePassword,
            'night_hours_override' => $request->boolean('night_hours_override'),
        ]);

        if ($request->boolean('send_credentials_email')) {
            $user->notify(new TenantLearnerCredentialsNotification($plain));
            $user->update(['credentials_sent_at' => now()]);
        }

        return redirect()
            ->route('tenant.admin.companies.learners.index', $company)
            ->with('toast', 'Allievo creato.'.($request->boolean('send_credentials_email') ? ' Email con credenziali inviata.' : ''));
    }

    public function toggleNightOverride(Request $request, User $user): RedirectResponse
    {
        $this->ensureLearner($user);

        $enabled = ! (bool) $user->night_hours_override;
        $user->update(['night_hours_override' => $enabled]);

        return back()->with(
            'toast',
            $enabled
                ? 'Override orari notturni attivato per '.$user->displayName().'.'
                : 'Override orari notturni disattivato per '.$user->displayName().'.'
        );
    }

    public function importForm(): View
    {
        return view('tenant.admin.learners.import', [
        ]);
    }

    public function importStore(Request $request, LearnerCsvImportService $csvImport): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'send_credentials_email' => ['sometimes', 'boolean'],
        ]);

        $result = $csvImport->import(
            $request->file('csv_file'),
            $request->boolean('send_credentials_email')
        );

        if ($request->boolean('send_credentials_email')) {
            foreach ($result['users_to_notify'] as $user) {
                $plain = $result['plain_passwords_by_user_id'][$user->id] ?? null;
                if (is_string($plain) && $plain !== '') {
                    $user->notify(new TenantLearnerCredentialsNotification($plain));
                    $user->update(['credentials_sent_at' => now()]);
                }
            }
        }

        $parts = [
            "Creati: {$result['created']}.",
            "Saltati / errori riga: {$result['skipped']}.",
        ];
        if ($result['errors'] !== []) {
            $parts[] = implode(' ', array_slice($result['errors'], 0, 8));
            if (count($result['errors']) > 8) {
                $parts[] = '…';
            }
        }

        return redirect()
            ->route('tenant.admin.learners.import')
            ->with('toast', implode(' ', $parts));
    }

    public function importFormForCompany(Company $company): View
    {
        return view('tenant.admin.companies.learners.import', [
            'company' => $company,
        ]);
    }

    public function importStoreForCompany(Request $request, Company $company, LearnerCsvImportService $csvImport): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'send_credentials_email' => ['sometimes', 'boolean'],
        ]);

        $result = $csvImport->import(
            $request->file('csv_file'),
            $request->boolean('send_credentials_email'),
            (string) $company->id,
        );

        if ($request->boolean('send_credentials_email')) {
            foreach ($result['users_to_notify'] as $user) {
                $plain = $result['plain_passwords_by_user_id'][$user->id] ?? null;
                if (is_string($plain) && $plain !== '') {
                    $user->notify(new TenantLearnerCredentialsNotification($plain));
                    $user->update(['credentials_sent_at' => now()]);
                }
            }
        }

        $parts = [
            "Creati: {$result['created']}.",
            "Saltati / errori riga: {$result['skipped']}.",
        ];
        if ($result['errors'] !== []) {
            $parts[] = implode(' ', array_slice($result['errors'], 0, 8));
            if (count($result['errors']) > 8) {
                $parts[] = '…';
            }
        }

        return redirect()
            ->route('tenant.admin.companies.learners.import', $company)
            ->with('toast', implode(' ', $parts));
    }

    public function sendCredentials(User $user): RedirectResponse
    {
        $this->ensureLearner($user);

        $plain = Str::password(18, true, true, false, false);
        $user->update([
            'password' => $plain,
            'remember_token' => Str::random(60),
            'must_change_password' => true,
        ]);

        $user->notify(new TenantLearnerCredentialsNotification($plain));
        $user->update(['credentials_sent_at' => now()]);

        return back()->with('toast', 'Nuova password generata e inviata a '.$user->email.'.');
    }

    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        $this->ensureLearner($user);

        $data = $request->validateWithBag('learner_password_'.$user->id, [
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'send_credentials_email' => ['sometimes', 'boolean'],
        ]);

        $plain = $data['password'];

        $user->forceFill([
            'password' => $plain,
            'remember_token' => Str::random(60),
            'must_change_password' => false,
            'current_session_id' => Str::random(40),
        ])->save();

        if ($request->boolean('send_credentials_email')) {
            $user->notify(new TenantLearnerCredentialsNotification($plain, newlyCreated: false));
            $user->update(['credentials_sent_at' => now()]);
        }

        return back()->with(
            'toast',
            'Password aggiornata per '.$user->email.'.'.($request->boolean('send_credentials_email') ? ' Email inviata.' : '')
        );
    }

    public function sendCredentialsBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'learner_ids' => ['required', 'array', 'min:1', 'max:100'],
            'learner_ids.*' => ['required', 'uuid', 'exists:users,id'],
        ]);

        $users = User::query()
            ->whereIn('id', $data['learner_ids'])
            ->where('role', UserRole::Learner)
            ->get();

        $sent = 0;
        foreach ($users as $user) {
            $plain = Str::password(18, true, true, false, false);
            $user->update([
                'password' => $plain,
                'remember_token' => Str::random(60),
                'must_change_password' => true,
            ]);
            $user->notify(new TenantLearnerCredentialsNotification($plain));
            $user->update(['credentials_sent_at' => now()]);
            $sent++;
        }

        return back()->with('toast', "Email inviate a {$sent} allievo/i (password rigenerate).");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureLearner($user);

        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => 'Non puoi eliminare il tuo stesso account.']);
        }

        $user->delete();

        return redirect()
            ->route('tenant.admin.learners.index')
            ->with('toast', 'Allievo eliminato.');
    }

    private function ensureLearner(User $user): void
    {
        abort_unless($user->role === UserRole::Learner, 404);
    }

    private function applyLearnerSearch(Builder $query, string $q): void
    {
        $query->where(function (Builder $sub) use ($q): void {
            $sub->where('first_name', 'like', "%{$q}%")
                ->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%");
        });
    }
}
