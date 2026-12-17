<?php

namespace App\Http\Controllers;

use App\Models\Borrower;
use App\Models\Loan;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $q = trim((string) $request->input('q'));
        $user = $request->user();
        $borrowers = collect();
        $loans = collect();
        if (mb_strlen($q) >= 2) {
            if ($user->can('borrowers.view')) {
                $borrowers = Borrower::visibleTo($user)->search($q)->with('address')->limit(30)->get();
            }
            if ($user->can('loans.view')) {
                $loans = Loan::visibleTo($user)->with('borrower')->where(fn ($w) => $w->where('loan_number', 'like', "%{$q}%")
                    ->orWhereHas('borrower', fn ($b) => $b->where('full_name', 'like', "%{$q}%")->orWhere('mobile', 'like', "%{$q}%")))->limit(30)->get();
            }
        }

        return view('search', compact('q', 'borrowers', 'loans'));
    }
}
