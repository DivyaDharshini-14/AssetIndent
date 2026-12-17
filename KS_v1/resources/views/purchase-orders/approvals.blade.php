@extends('layouts/contentNavbarLayout')

@section('title', 'Waiting for PO Approval')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="mb-1">Waiting for Purchase Order Approval</h4>
        <p class="text-muted mb-0">
            All purchase orders pending approval. Items you can act on appear first.
        </p>
    </div>
    <div class="d-flex gap-2">
        @if (config('app.enable_approval_delegation', false))
            <a href="{{ route('approval-delegations.index') }}" class="btn btn-outline-primary btn-sm">Approval Delegations</a>
        @endif
        <a href="{{ route('purchase-orders.index') }}" class="btn btn-secondary btn-sm">All Purchase Orders</a>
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
            <div class="col-md-4">
                <label class="form-label">Vendor</label>
                <select name="vendor_id" class="form-select">
                    <option value="">All Vendors</option>
                    @foreach ($vendors as $vendor)
                        <option value="{{ $vendor->id }}" @selected((int) request('vendor_id') === (int) $vendor->id)>
                            {{ $vendor->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary" type="submit">Filter</button>
                <a class="btn btn-outline-secondary" href="{{ route('purchase-orders.approvals') }}">Reset</a>
            </div>
        </form>
    </div>
</div>

@if (config('app.enable_bulk_approve', false))
<form method="POST" action="{{ route('purchase-orders.bulk-approve') }}" id="po-bulk-approve-form">
    @csrf
@endif
    <div class="card">
        @if (config('app.enable_bulk_approve', false))
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <input type="text" name="remarks" class="form-control form-control-sm" style="min-width: 240px;" placeholder="Bulk approval remarks (optional)">
                    <button type="submit" class="btn btn-success btn-sm" id="po-bulk-approve-btn" disabled>
                        Bulk Approve Selected
                    </button>
                </div>
                <small class="text-muted">Select one or more POs assigned to you.</small>
            </div>
        @endif
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr>
                        @if (config('app.enable_bulk_approve', false))
                            <th style="width: 36px;">
                                <input type="checkbox" class="form-check-input" id="po-select-all">
                            </th>
                        @endif
                        <th>PO Number</th>
                        <th>Vendor</th>
                        <th>Created By</th>
                        <th>Approval Level</th>
                        <th>Assigned Approver</th>
                        <th>Grand Total</th>
                        <th>Pending Since</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($purchaseOrders as $po)
                        @php
                            $isMine = (bool) ($po->is_waiting_for_me ?? false);
                        @endphp
                        <tr class="{{ $isMine ? 'table-primary' : '' }}">
                            @if (config('app.enable_bulk_approve', false))
                                <td>
                                    <input type="checkbox"
                                           class="form-check-input po-row-checkbox"
                                           name="po_ids[]"
                                           value="{{ $po->id }}"
                                           @disabled(! $isMine)>
                                </td>
                            @endif
                            <td>
                                <a href="{{ route('purchase-orders.show', $po) }}">{{ $po->po_no }}</a>
                            </td>
                            <td>{{ $po->vendor->name ?? '--' }}</td>
                            <td>{{ $po->createdBy->name ?? '--' }}</td>
                            <td>
                                @if ($po->current_sequence)
                                    <span class="badge bg-label-info">Level {{ $po->current_sequence }}</span>
                                @else
                                    --
                                @endif
                            </td>
                            <td>
                                {{ $po->awaiting_label ?? '--' }}
                                @if ($isMine)
                                    <span class="badge bg-primary ms-1">You</span>
                                @endif
                            </td>
                            <td>{{ number_format((float) ($po->grand_total ?? 0), 2) }}</td>
                            <td>{{ $po->submitted_at?->format('d M Y, h:i A') ?? $po->created_at?->format('d M Y, h:i A') }}</td>
                            <td>
                                <a href="{{ route('purchase-orders.show', $po) }}" class="btn btn-sm btn-{{ $isMine ? 'primary' : 'outline-secondary' }}">
                                    {{ $isMine ? 'Review & Act' : 'View' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">No purchase orders waiting for approval.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($purchaseOrders->hasPages())
            <div class="card-footer">{{ $purchaseOrders->links() }}</div>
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
    const selectAll = document.getElementById('po-select-all');
    const checkboxes = Array.from(document.querySelectorAll('.po-row-checkbox:not(:disabled)'));
    const bulkBtn = document.getElementById('po-bulk-approve-btn');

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
