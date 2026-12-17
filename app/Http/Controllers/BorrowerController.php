<?php

namespace App\Http\Controllers;

use App\Livewire\BorrowerWizard;
use App\Models\AuditLog;
use App\Models\Borrower;
use App\Models\BorrowerConsent;
use App\Models\Loan;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DocumentVault;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BorrowerController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $q = Borrower::visibleTo($user)->with(['address', 'staff'])->withCount('loans')
            ->search($request->input('q'))
            ->when($request->input('filter') === 'active', fn ($w) => $w->whereHas('loans', fn ($l) => $l->whereIn('status', Loan::RUNNING)))
            ->when($request->input('village'), fn ($w, $v) => $w->whereHas('address', fn ($a) => $a->where('village', $v)))
            ->when($request->input('district'), fn ($w, $v) => $w->whereHas('address', fn ($a) => $a->where('district', $v)));

        $sort = $request->input('sort', 'latest');
        $q = match ($sort) {
            'name' => $q->orderBy('full_name'),
            'code' => $q->orderBy('borrower_code'),
            default => $q->latest('id'),
        };
        $borrowers = $q->paginate(20)->withQueryString();

        // Outstanding per borrower (current schedule of running loans)
        $outstanding = \DB::table('loan_installments')->join('loans', 'loans.id', '=', 'loan_installments.loan_id')
            ->whereIn('loans.borrower_id', $borrowers->pluck('id'))->whereIn('loans.status', Loan::RUNNING)->where('loan_installments.is_current', true)
            ->groupBy('loans.borrower_id')
            ->selectRaw('loans.borrower_id, SUM(principal_due - principal_paid - principal_waived + interest_due - interest_paid - interest_waived) o')
            ->pluck('o', 'borrower_id');

        $villages = \DB::table('borrower_addresses')->whereNotNull('village')->distinct()->orderBy('village')->pluck('village');
        $districts = \DB::table('borrower_addresses')->whereNotNull('district')->distinct()->orderBy('district')->pluck('district');

        return view('borrowers.index', compact('borrowers', 'outstanding', 'villages', 'districts'));
    }

    public function create()
    {
        return view('borrowers.create');
    }

    public function show(Request $request, Borrower $borrower)
    {
        $this->authorize('view', $borrower);
        $user = $request->user();
        $borrower->load(['address', 'staff', 'guarantors', 'consents.recorder', 'creator']);
        $loans = $borrower->loans()->visibleTo($user)->with(['installments'])->latest('id')->get();
        $tab = $request->input('tab', 'overview');

        $data = [
            'borrower' => $borrower, 'tab' => $tab, 'loans' => $loans,
            'activeLoans' => $loans->filter(fn ($l) => $l->isRunning() || $l->isPreDisbursement()),
            'previousLoans' => $loans->filter(fn ($l) => in_array($l->status, ['completed', 'written_off', 'cancelled'], true)),
            'summaries' => $loans->mapWithKeys(fn ($l) => [$l->id => $l->summary()]),
            'canDocs' => $user->can('viewDocuments', $borrower),
        ];
        $data['totals'] = [
            'outstanding' => $loans->filter->isRunning()->sum(fn ($l) => $data['summaries'][$l->id]['outstanding']),
            'principal' => $loans->filter->isRunning()->sum(fn ($l) => $data['summaries'][$l->id]['remaining_principal']),
            'interest' => $loans->filter->isRunning()->sum(fn ($l) => $data['summaries'][$l->id]['remaining_interest']),
            'overdue' => $loans->filter->isRunning()->sum(fn ($l) => $data['summaries'][$l->id]['overdue_amount']),
            'paid' => $borrower->repayments()->where('status', 'posted')->sum('amount'),
        ];
        if ($tab === 'repayments') {
            $data['repayments'] = $borrower->repayments()->with(['loan', 'collector'])->whereIn('loan_id', $loans->pluck('id'))->latest('received_on')->latest('id')->paginate(25)->withQueryString();
        }
        if ($tab === 'documents' && $data['canDocs']) {
            $data['documents'] = $borrower->documents()->with(['uploader', 'verifier', 'guarantor'])->latest()->get();
        }
        if ($tab === 'agreements') {
            $data['agreements'] = $borrower->agreements()->with(['loan', 'currentVersion'])->whereIn('loan_id', $loans->pluck('id'))->latest()->get();
        }
        if ($tab === 'notes') {
            $data['notes'] = $borrower->notesList()->with('user')->get();
        }
        if ($tab === 'timeline') {
            $data['timeline'] = AuditLog::with('user')->where('borrower_id', $borrower->id)
                ->orWhere(fn ($q) => $q->where('auditable_type', $borrower->getMorphClass())->where('auditable_id', $borrower->id))
                ->latest('id')->limit(200)->get();
        }

        return view('borrowers.show', $data);
    }

    public function edit(Borrower $borrower)
    {
        $this->authorize('update', $borrower);
        $staff = User::role('staff')->where('is_active', true)->orderBy('name')->pluck('name', 'id');

        return view('borrowers.edit', ['borrower' => $borrower->load('address'), 'staff' => $staff]);
    }

    public function update(Request $request, Borrower $borrower)
    {
        $this->authorize('update', $borrower);
        $v = $request->validate($this->rules($borrower));
        $old = $borrower->only(array_keys($this->personal($v)));
        $borrower->update($this->personal($v));
        $borrower->addresses()->updateOrCreate(['type' => 'current'], $this->addressData($v));
        $this->audit->log('borrower.updated', $borrower, $old, $borrower->only(array_keys($old)), $request->input('change_reason'), 'activity', ['borrower_id' => $borrower->id]);

        return redirect()->route('borrowers.show', $borrower)->with('success', __('Borrower updated.'));
    }

    public function destroy(Borrower $borrower)
    {
        $this->authorize('delete', $borrower);
        $borrower->delete();
        $this->audit->log('borrower.archived', $borrower, [], ['archived' => true], null, 'activity', ['borrower_id' => $borrower->id]);

        return redirect()->route('borrowers.index')->with('success', __('Borrower archived.'));
    }

    public function photo(Borrower $borrower, DocumentVault $vault)
    {
        $this->authorize('view', $borrower);
        abort_unless($borrower->photo_path && $vault->exists($borrower->photo_path), 404);

        return $vault->response($borrower->photo_path, null, 'photo');
    }

    public function updatePhoto(Request $request, Borrower $borrower, DocumentVault $vault)
    {
        $this->authorize('update', $borrower);
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $stored = $vault->store($request->file('photo'), 'photos/'.$borrower->id, ['image/jpeg', 'image/png', 'image/webp']);
        $borrower->update(['photo_path' => $stored['path']]);
        $this->audit->log('borrower.photo_updated', $borrower, [], ['photo' => 'updated'], null, 'activity', ['borrower_id' => $borrower->id]);

        return back()->with('success', __('Photo updated.'));
    }

    public function addNote(Request $request, Borrower $borrower)
    {
        $this->authorize('view', $borrower);
        $v = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $note = $borrower->notesList()->create(['body' => $v['body'], 'user_id' => $request->user()->id]);
        $this->audit->log('borrower.note_added', $note, [], ['note' => mb_substr($v['body'], 0, 200)], null, 'activity', ['borrower_id' => $borrower->id]);

        return redirect()->route('borrowers.show', [$borrower, 'tab' => 'notes'])->with('success', __('Note added.'));
    }

    public function addGuarantor(Request $request, Borrower $borrower)
    {
        $this->authorize('update', $borrower);
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'relationship' => ['nullable', 'string', 'max:60'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'], 'address' => ['nullable', 'string', 'max:500'],
            'consent_given' => ['accepted'],
        ]);
        $g = $borrower->guarantors()->create($v + ['consent_given' => true, 'consent_at' => now()]);
        $this->audit->log('guarantor.added', $g, [], ['name' => $g->name], null, 'activity', ['borrower_id' => $borrower->id]);

        return back()->with('success', __('Guarantor added.'));
    }

    public function addConsent(Request $request, Borrower $borrower)
    {
        $this->authorize('update', $borrower);
        $v = $request->validate(['purpose' => ['required', 'string', 'max:500'], 'retention_period' => ['required', 'string', 'max:120'], 'confirm' => ['accepted']]);
        BorrowerConsent::create([
            'borrower_id' => $borrower->id, 'consent_type' => 'kyc_collection', 'consent_text' => BorrowerWizard::consentText(),
            'purpose' => $v['purpose'], 'retention_period' => $v['retention_period'], 'given_at' => now(),
            'recorded_by' => $request->user()->id, 'ip_address' => $request->ip(),
        ]);

        return back()->with('success', __('Consent recorded.'));
    }

    // ------------------------------------------------------------------

    private function rules(?Borrower $b = null): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'relation_type' => ['required', Rule::in(['father', 'husband', 'wife', 'mother', 'other'])],
            'relation_name' => ['required', 'string', 'max:150'],
            'date_of_birth' => ['nullable', 'date', 'before:-18 years'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'alt_mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'monthly_income' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'monthly_expenses' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'existing_obligations' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'existing_obligations_notes' => ['nullable', 'string', 'max:1000'],
            'assigned_staff_id' => ['nullable', 'exists:users,id'],
            'village' => ['required', 'string', 'max:100'], 'panchayat' => ['nullable', 'string', 'max:100'],
            'post_office' => ['nullable', 'string', 'max:100'], 'police_station' => ['nullable', 'string', 'max:100'],
            'block' => ['nullable', 'string', 'max:100'], 'district' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:60'], 'pincode' => ['nullable', 'digits:6'],
            'full_address' => ['nullable', 'string', 'max:500'], 'landmark' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function personal(array $v): array
    {
        $out = collect($v)->only(['full_name', 'relation_type', 'relation_name', 'date_of_birth', 'gender', 'mobile', 'alt_mobile', 'occupation', 'existing_obligations_notes', 'assigned_staff_id', 'notes'])->all();
        foreach (['monthly_income', 'monthly_expenses', 'existing_obligations'] as $m) {
            $out[$m] = isset($v[$m]) && $v[$m] !== '' ? Money::toPaise($v[$m]) : null;
        }

        return $out;
    }

    private function addressData(array $v): array
    {
        return collect($v)->only(['village', 'panchayat', 'post_office', 'police_station', 'block', 'district', 'state', 'pincode', 'full_address', 'landmark'])->all();
    }
}
