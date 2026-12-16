<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountRequest;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AccountController extends Controller
{
    /** Every account: the ones waiting for activation first, then the newest. */
    public function index(): View
    {
        $this->authorize('viewAny', Application::class);

        return view('admin.accounts.index', [
            'accounts' => User::query()
                ->with('instructor')
                ->orderByRaw('email_verified_at is not null')
                ->orderByDesc('created_at')
                ->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('viewAny', Application::class);

        return view('admin.accounts.form', ['account' => null]);
    }

    /** The account is created active with no usable password; its owner sets one from the emailed link. */
    public function store(AccountRequest $request): RedirectResponse
    {
        $this->authorize('viewAny', Application::class);
        $user = new User($request->safe()->only('name', 'email', 'role') + ['password' => Str::password(40)]);
        $user->email_verified_at = now();
        $user->save();
        AuditLog::record($request->user()->id, 'create_account', $user, null, $user->role);

        $sent = $this->sendPasswordLink($user);

        return redirect()->route('admin.accounts.index')
            ->with('status', __($sent ? 'app.accounts.created' : 'app.accounts.created_no_mail', ['name' => $user->name]));
    }

    public function edit(User $user): View
    {
        $this->authorize('viewAny', Application::class);

        return view('admin.accounts.form', ['account' => $user]);
    }

    public function update(AccountRequest $request, User $user): RedirectResponse
    {
        $this->authorize('viewAny', Application::class);
        $user->fill($request->safe()->only('name', 'email'));
        $changed = array_keys($user->getDirty());
        if ($changed !== []) {
            $user->save();
            AuditLog::record($request->user()->id, 'update_account', $user, null, implode(',', $changed));
        }

        return redirect()->route('admin.accounts.index')->with('status', __('app.accounts.updated', ['name' => $user->name]));
    }

    /** Email the owner a fresh link to choose a password. */
    public function passwordLink(Request $request, User $user): RedirectResponse
    {
        $this->authorize('viewAny', Application::class);
        $sent = $this->sendPasswordLink($user);
        AuditLog::record($request->user()->id, 'send_password_link', $user);

        return back()->with($sent ? 'status' : 'error', __($sent ? 'app.accounts.link_sent' : 'app.accounts.link_failed', ['name' => $user->name]));
    }

    /** Activate an account by hand when the emailed link never reached its owner. */
    public function activate(Request $request, User $user): RedirectResponse
    {
        $this->authorize('viewAny', Application::class);
        abort_unless($user->isInstructor(), 404);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            AuditLog::record($request->user()->id, 'activate_account', $user);
        }

        return redirect()->route('admin.accounts.index')->with('status', __('app.accounts.activated', ['name' => $user->name]));
    }

    public function disable(Request $request, User $user): RedirectResponse
    {
        $this->authorize('viewAny', Application::class);
        if ($reason = $this->protectedReason($request->user(), $user)) {
            return back()->withErrors(['account' => $reason]);
        }
        if (! $user->isDisabled()) {
            $user->forceFill(['disabled_at' => now()])->save();
            AuditLog::record($request->user()->id, 'disable_account', $user);
        }

        return back()->with('status', __('app.accounts.disabled_done', ['name' => $user->name]));
    }

    public function enable(Request $request, User $user): RedirectResponse
    {
        $this->authorize('viewAny', Application::class);
        if ($user->isDisabled()) {
            $user->forceFill(['disabled_at' => null])->save();
            AuditLog::record($request->user()->id, 'enable_account', $user);
        }

        return back()->with('status', __('app.accounts.enabled_done', ['name' => $user->name]));
    }

    /** Deletes the account with its profile and draft applications, then their files on disk. */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('viewAny', Application::class);
        if ($reason = $this->protectedReason($request->user(), $user)) {
            return back()->withErrors(['account' => $reason]);
        }
        if ($user->hasOfficialRecord()) {
            return back()->withErrors(['account' => __('app.accounts.cannot_delete_official')]);
        }

        $applications = $user->instructor?->applications()->with('documents')->get() ?? collect();
        $paths = $applications->flatMap(fn (Application $a) => $a->documents->pluck('path'))->filter()->all();
        $name = $user->name;
        DB::transaction(function () use ($request, $user) {
            AuditLog::record($request->user()->id, 'delete_account', null, null, "{$user->role} #{$user->id}");
            $user->delete();
        });
        if ($paths !== []) {
            Storage::disk('local')->delete($paths);
        }
        foreach ($applications as $application) {
            Storage::disk('local')->deleteDirectory("applications/{$application->id}");
        }

        return redirect()->route('admin.accounts.index')->with('status', __('app.accounts.deleted', ['name' => $name]));
    }

    /** Why this account can be neither disabled nor deleted by this admin, if so. */
    private function protectedReason(User $admin, User $user): ?string
    {
        if ($user->is($admin)) {
            return __('app.accounts.not_yourself');
        }
        if ($user->isAdmin() && ! $user->isDisabled()
            && User::where('role', User::ROLE_ADMIN)->whereNull('disabled_at')->count() <= 1) {
            return __('app.accounts.last_admin');
        }

        return null;
    }

    private function sendPasswordLink(User $user): bool
    {
        try {
            return Password::sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT;
        } catch (\Throwable $e) {
            Log::warning('Account password link failed', ['user' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
