@extends('layouts/contentNavbarLayout')

@section('title', 'Waiting for Indent Approval')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="mb-1">Waiting for Indent Approval</h4>
        <p class="text-muted mb-0">
            All indents pending approval. Items assigned to you appear first — you can act only on those.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if (config('app.enable_approval_delegation', false))
            <a href="{{ route('approval-delegations.index') }}" class="btn btn-outline-primary btn-sm">Approval Delegations</a>
        @endif
        <a href="{{ route('indents.index') }}" class="btn btn-secondary btn-sm">All Indents</a>
    </div>
</div>

@if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="row g-3 mb-4">
    @if ($isApprovalAdmin ?? false)
        <div class="col-md-4">
            <div class="card h-100">
                <div class="card-body">
                    <small class="text-muted d-block">All waiting</small>
                    <h4 class="mb-0">{{ $allWaitingCount }}</h4>
                </div>
            </div>
        </div>
    @endif
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body">
                <small class="text-muted d-block">Assigned to me</small>
                <h4 class="mb-0 text-primary">{{ $waitingForMeCount }}</h4>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            @if ($isApprovalAdmin ?? false)
                <div class="col-md-3">
                    <label class="form-label">View</label>
                    <select name="scope" class="form-select">
                        <option value="all" @selected(($scope ?? 'all') === 'all')>All waiting approvals</option>
                        <option value="mine" @selected(($scope ?? '') === 'mine')>Assigned to me only</option>
                    </select>
                </div>
            @endif
            <div class="col-md-3">
                <label class="form-label">Priority</label>
                <select name="priority" class="form-select">
                    <option value="">All</option>
                    @foreach (['Low', 'Medium', 'High', 'Urgent'] as $priority)
                        <option value="{{ $priority }}" @selected(request('priority') === $priority)>{{ $priority }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary" type="submit">Filter</button>
                <a class="btn btn-outline-secondary" href="{{ route('indents.approvals') }}">Reset</a>
            </div>
        </form>
    </div>
</div>

@if (config('app.enable_bulk_approve', false))
<form method="POST" action="{{ route('indents.bulk-approve') }}" id="indent-bulk-approve-form">
    @csrf
@endif
<div class="card">
    @if (config('app.enable_bulk_approve', false))
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <input type="text" name="remarks" class="form-control form-control-sm" style="min-width: 240px;" placeholder="Bulk approval remarks (optional)">
                <button type="submit" class="btn btn-success btn-sm" id="indent-bulk-approve-btn" disabled>
                    Bulk Approve Selected
                </button>
            </div>
            <small class="text-muted">Select one or more indents assigned to you.</small>
        </div>
    @endif
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    @if (config('app.enable_bulk_approve', false))
                        <th style="width: 36px;">
                            <input type="checkbox" class="form-check-input" id="indent-select-all">
                        </th>
                    @endif
                    <th>Indent Number</th>
                    <th>Requester</th>
                    <th>From Store</th>
                    <th>Approval Level</th>
                    <th>Assigned Approver</th>
                    <th>Pending Since</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($indents as $indent)
                    @php
                        $isMine = (bool) ($indent->is_waiting_for_me ?? ((int) $indent->assigned_approver_id === (int) auth()->id()));
                        $assigneeLabel = $indent->awaiting_label
                            ?? ($indent->assignedApprover->name ?? '--');
                    @endphp
                    <tr class="{{ $isMine ? 'table-primary' : '' }}">
                        @if (config('app.enable_bulk_approve', false))
                            <td>
                                <input type="checkbox"
                                       class="form-check-input indent-row-checkbox"
                                       name="indent_ids[]"
                                       value="{{ $indent->id }}"
                                       @disabled(! $isMine)>
                            </td>
                        @endif
                        <td>
                            <a href="{{ route('indents.show', ['indent' => $indent, 'from' => 'approvals']) }}">{{ $indent->indent_no }}</a>
                            @if ($indent->is_urgent)
                                <span class="badge bg-label-danger">Urgent</span>
                            @endif
                            @if ($isMine)
                                <div><span class="badge bg-label-success">Waiting for you</span></div>
                            @endif
                        </td>
                        <td>{{ $indent->requestedBy->name ?? '--' }}</td>
                        <td>{{ $indent->fromStore->department_name ?? $indent->department->department_name ?? '--' }}</td>
                        <td><span class="badge bg-label-primary">Level {{ $indent->current_sequence }}</span></td>
                        <td>
                            <strong>{{ $assigneeLabel }}</strong>
                        </td>
                        <td>{{ $indent->submitted_at?->diffForHumans() ?? '--' }}</td>
                        <td>
                            <span class="badge bg-label-{{ $indent->priority === 'Urgent' || $indent->is_urgent ? 'danger' : ($indent->priority === 'High' ? 'warning' : 'info') }}">
                                {{ $indent->priority }}
                            </span>
                        </td>
                        <td>{{ $indent->approval_status ?? $indent->status?->value }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-1 flex-wrap">
                                @if ($isMine)
                                    <a class="btn btn-sm btn-primary" href="{{ route('indents.show', ['indent' => $indent, 'from' => 'approvals']) }}" title="Approve / Act">
                                        <i class="bx bx-check-circle me-1"></i> Approve
                                    </a>
                                @else
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('indents.show', ['indent' => $indent, 'from' => 'approvals']) }}" title="View">
                                        <i class="bx bx-show"></i>
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="text-center py-4 text-muted">
                            No indents are currently waiting for approval.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($indents->hasPages())
        <div class="card-footer">{{ $indents->links() }}</div>
    @endif
</div>
@if (config('app.enable_bulk_approve', false))
</form>
@endif
@endsection

@section('page-script')
@if (config('app.enable_bulk_approve', false))
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('indent-select-all');
    const checkboxes = Array.from(document.querySelectorAll('.indent-row-checkbox:not(:disabled)'));
    const bulkBtn = document.getElementById('indent-bulk-approve-btn');

    function syncButton() {
        const checked = checkboxes.filter(cb => cb.checked).length;
        if (bulkBtn) bulkBtn.disabled = checked === 0;
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checkboxes.forEach(cb => { cb.checked = selectAll.checked; });
            syncButton();
        });
    }

    checkboxes.forEach(cb => cb.addEventListener('change', syncButton));
    syncButton();
});
</script>
@endif
@endsection
