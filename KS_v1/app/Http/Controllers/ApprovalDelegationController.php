<?php

namespace App\Http\Controllers;

use App\Models\ApprovalDelegation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ApprovalDelegationController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $isAdmin = $this->isAdmin($user);
        $today = ApprovalDelegation::todayDate();

        $delegations = ApprovalDelegation::query()
            ->with(['approver', 'delegate', 'creator'])
            ->when(! $isAdmin, function ($query) use ($user) {
                $query->where(function ($q) use ($user) {
                    $q->where('approver_id', $user->id)
                        ->orWhere('delegate_id', $user->id);
                });
            })
            ->orderByDesc('is_active')
            ->orderByDesc('from_date')
            ->orderByDesc('id')
            ->paginate(20);

        $users = User::query()
            ->where('employee_status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('settings.approval-delegations.index', compact(
            'delegations',
            'users',
            'isAdmin',
            'today'
        ));
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $this->isAdmin($user);

        $rules = [
            'delegate_id' => ['required', 'integer', 'exists:users,id'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ];

        if ($isAdmin) {
            $rules['approver_id'] = ['required', 'integer', 'exists:users,id'];
        }

        $data = $request->validate($rules);

        $approverId = $isAdmin ? (int) $data['approver_id'] : (int) $user->id;
        $delegateId = (int) $data['delegate_id'];

        if ($approverId === $delegateId) {
            return back()
                ->withInput()
                ->withErrors(['delegate_id' => 'Delegate user cannot be the same as the approver.']);
        }

        if (ApprovalDelegation::hasOverlapForApprover($approverId, $data['from_date'], $data['to_date'])) {
            return back()
                ->withInput()
                ->withErrors(['from_date' => 'An active delegation already overlaps this date range for the selected approver.']);
        }

        ApprovalDelegation::create([
            'approver_id' => $approverId,
            'delegate_id' => $delegateId,
            'from_date' => $data['from_date'],
            'to_date' => $data['to_date'],
            'reason' => $data['reason'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        return redirect()
            ->route('approval-delegations.index')
            ->with('success', 'Approval delegation saved.');
    }

    public function toggle(ApprovalDelegation $delegation)
    {
        $user = Auth::user();
        $isAdmin = $this->isAdmin($user);

        if (! $isAdmin && (int) $delegation->approver_id !== (int) $user->id) {
            abort(403, 'You can only manage your own delegations.');
        }

        $nextActive = ! $delegation->is_active;

        if ($nextActive && ApprovalDelegation::hasOverlapForApprover(
            (int) $delegation->approver_id,
            $delegation->from_date->toDateString(),
            $delegation->to_date->toDateString(),
            (int) $delegation->id
        )) {
            return back()->with('error', 'Cannot reactivate: another active delegation overlaps this date range for this approver.');
        }

        $delegation->update(['is_active' => $nextActive]);

        return redirect()
            ->route('approval-delegations.index')
            ->with('success', $nextActive ? 'Delegation activated.' : 'Delegation deactivated.');
    }

    private function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['superadmin', 'Super Admin', 'Admin', 'admin'])
            || $user->can('approval-workflows:manage')
            || $user->can('approval-templates:edit');
    }
}
