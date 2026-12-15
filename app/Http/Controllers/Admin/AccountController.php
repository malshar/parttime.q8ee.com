<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    /** Registered instructor accounts, the ones still waiting for activation first. */
    public function index(): View
    {
        $this->authorize('viewAny', Application::class);

        return view('admin.accounts.index', [
            'accounts' => User::query()
                ->where('role', User::ROLE_INSTRUCTOR)
                ->with('instructor')
                ->orderByRaw('email_verified_at is not null')
                ->orderByDesc('created_at')
                ->get(),
        ]);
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
}
