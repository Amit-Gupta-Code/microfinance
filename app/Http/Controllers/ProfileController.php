<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function security(Request $request)
    {
        $user = $request->user();
        $sessions = DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->get()
            ->map(fn ($s) => (object) [
                'id' => $s->id, 'ip' => $s->ip_address, 'agent' => $this->agent((string) $s->user_agent),
                'last' => Carbon::createFromTimestamp($s->last_activity), 'current' => $s->id === $request->session()->getId(),
            ]);

        return view('profile.security', [
            'user' => $user,
            'sessions' => $sessions,
            'twoFactorPending' => $user->two_factor_secret && ! $user->two_factor_confirmed_at,
            'twoFactorEnabled' => (bool) $user->two_factor_confirmed_at,
        ]);
    }

    public function destroySession(Request $request, string $id, AuditLogger $audit)
    {
        abort_if($id === $request->session()->getId(), 422, __('Use Logout to end the current session.'));
        $n = DB::table('sessions')->where('user_id', $request->user()->id)->where('id', $id)->delete();
        $audit->security('session.revoked', ['count' => $n]);

        return back()->with('success', __('Session logged out.'));
    }

    public function logoutOthers(Request $request, AuditLogger $audit)
    {
        $n = DB::table('sessions')->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        $audit->security('session.revoked_others', ['count' => $n]);

        return back()->with('success', __(':n other sessions logged out.', ['n' => $n]));
    }

    private function agent(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari', default => __('Browser'),
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android', str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'macOS', str_contains($ua, 'Linux') => 'Linux', default => '',
        };

        return trim($browser.' · '.$os, ' ·');
    }
}
