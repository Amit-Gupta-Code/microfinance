<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CashService;
use App\Services\SetupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StaffController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index()
    {
        $users = User::with(['roles', 'cashAccount'])->withCount('assignedLoans')->orderBy('name')->get();
        $sessions = DB::table('sessions')->whereNotNull('user_id')->selectRaw('user_id, COUNT(*) c, MAX(last_activity) last')->groupBy('user_id')->get()->keyBy('user_id');

        return view('staff.index', compact('users', 'sessions'));
    }

    public function create()
    {
        return view('staff.create');
    }

    public function store(Request $request, SetupService $setup, CashService $cash)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'role' => ['required', Rule::in(['owner', 'partner', 'staff'])],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'create_cash_account' => ['boolean'],
        ]);
        $user = DB::transaction(function () use ($v, $setup, $cash, $request) {
            $user = $setup->createUser($v['name'], $v['email'], $v['password'], $v['role'], $v['mobile'] ?? null);
            if ($v['role'] === 'staff' && $request->boolean('create_cash_account', true)) {
                $cash->createAccount(['name' => 'Cash with '.$user->name, 'name_hi' => $user->name.' के पास नकद', 'type' => 'staff', 'user_id' => $user->id]);
            }

            return $user;
        });
        $this->audit->security('user.created', ['user_id' => $user->id, 'email' => $user->email, 'role' => $v['role']]);

        return redirect()->route('staff.index')->with('success', __('User :n created with role :r.', ['n' => $user->name, 'r' => $user->roleLabel()]));
    }

    public function edit(User $user)
    {
        return view('staff.edit', ['user' => $user->load('roles'), 'permissions' => $user->getAllPermissions()->pluck('name')]);
    }

    public function update(Request $request, User $user)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'role' => ['required', Rule::in(['owner', 'partner', 'staff'])],
            'is_active' => ['boolean'],
        ]);
        $isActive = $request->boolean('is_active');
        if ($user->id === $request->user()->id && (! $isActive || $v['role'] !== 'owner')) {
            return back()->with('error', __('You cannot deactivate yourself or remove your own owner role.'));
        }
        if ($user->hasRole('owner') && ($v['role'] !== 'owner' || ! $isActive) && User::role('owner')->where('is_active', true)->count() <= 1) {
            return back()->with('error', __('At least one active owner is required.'));
        }
        $oldRole = $user->getRoleNames()->first();
        $user->update(['name' => $v['name'], 'email' => $v['email'], 'mobile' => $v['mobile'] ?? null, 'is_active' => $isActive]);
        $user->syncRoles([$v['role']]);
        if (! $isActive) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            CashAccount::where('user_id', $user->id)->get()->each(fn ($c) => $c->balance() === 0 ? $c->update(['is_active' => false]) : null);
        }
        $this->audit->security('user.updated', ['user_id' => $user->id, 'role' => [$oldRole, $v['role']], 'is_active' => $isActive]);

        return redirect()->route('staff.index')->with('success', __('User updated.'));
    }

    public function resetPassword(Request $request, User $user)
    {
        $v = $request->validate(['password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $user->forceFill(['password' => Hash::make($v['password'])])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $this->audit->security('user.password_reset_by_owner', ['user_id' => $user->id]);

        return back()->with('success', __('Password changed and all sessions of this user were logged out.'));
    }

    public function logoutSessions(User $user)
    {
        $n = DB::table('sessions')->where('user_id', $user->id)->delete();
        $this->audit->security('user.sessions_revoked', ['user_id' => $user->id, 'count' => $n]);

        return back()->with('success', __(':n sessions logged out.', ['n' => $n]));
    }
}
