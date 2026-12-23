@extends('layouts/contentNavbarLayout')

@section('title', 'Approval Delegations')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="mb-1">Approval Delegations</h4>
        <p class="text-muted mb-0">
            Delegate your Indent and Purchase Order approval duties for a date range (evaluated in <code>Asia/Kolkata</code>; today is <strong>{{ $today }}</strong>).
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('indents.approvals') }}" class="btn btn-outline-secondary btn-sm">Indent Approvals</a>
        <a href="{{ route('purchase-orders.approvals') }}" class="btn btn-outline-secondary btn-sm">PO Approvals</a>
    </div>
</div>

@if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">Set Approval Delegation</h5>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('approval-delegations.store') }}" class="row g-3">
            @csrf

            @if ($isAdmin)
                <div class="col-md-4">
                    <label class="form-label" for="approver_id">Approver <span class="text-danger">*</span></label>
                    <select name="approver_id" id="approver_id" class="form-select" required>
                        <option value="">Select Approver</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" @selected((int) old('approver_id', auth()->id()) === (int) $u->id)>
                                {{ $u->name }} ({{ $u->email }})
                            </option>
                        @endforeach
                    </select>
                </div>
            @else
                <div class="col-md-4">
                    <label class="form-label">Approver</label>
                    <input type="text" class="form-control bg-light" value="{{ auth()->user()->name }}" readonly>
                </div>
            @endif

            <div class="col-md-4">
                <label class="form-label" for="delegate_id">Delegate User <span class="text-danger">*</span></label>
                <select name="delegate_id" id="delegate_id" class="form-select" required>
                    <option value="">Select Delegate</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}" @selected((int) old('delegate_id') === (int) $u->id)>
                            {{ $u->name }} ({{ $u->email }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label" for="from_date">From Date <span class="text-danger">*</span></label>
                <input type="date" name="from_date" id="from_date" class="form-control" value="{{ old('from_date', $today) }}" required>
            </div>

            <div class="col-md-2">
                <label class="form-label" for="to_date">To Date <span class="text-danger">*</span></label>
                <input type="date" name="to_date" id="to_date" class="form-control" value="{{ old('to_date', $today) }}" required>
            </div>

            <div class="col-md-10">
                <label class="form-label" for="reason">Reason <span class="text-danger">*</span></label>
                <input type="text" name="reason" id="reason" class="form-control" value="{{ old('reason') }}" placeholder="e.g. On leave, travelling" required>
            </div>

            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">Save Delegation</button>
            </div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header pb-0">
        <h5 class="mb-0">Quick Filters</h5>
    </div>
    <div class="card-body pt-2">
        <form method="GET" action="{{ route('approval-delegations.index') }}" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-control" value="{{ request('search') }}" placeholder="Approver, Delegate, or Reason">
            </div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="is_active" class="form-select">
                    <option value="">All</option>
                    <option value="1" @selected(request('is_active') === '1')>Active</option>
                    <option value="0" @selected(request('is_active') === '0')>Inactive</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">From Date</label>
                <input type="date" name="from_date" class="form-control" value="{{ request('from_date') }}">
            </div>
            <div class="col-md-2">
                <label class="form-label">To Date</label>
                <input type="date" name="to_date" class="form-control" value="{{ request('to_date') }}">
            </div>
            <div class="col-md-2 col-12 d-flex align-items-end">
                @include('partials.filter-actions', ['resetUrl' => route('approval-delegations.index')])
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">Delegation History</h5>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Approver</th>
                    <th>Delegate</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Reason</th>
                    <th>State</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($delegations as $delegation)
                    @php
                        $fromStr = $delegation->from_date->toDateString();
                        $toStr = $delegation->to_date->toDateString();
                        if (! $delegation->is_active) {
                            $badge = ['secondary', 'Inactive'];
                        } elseif ($today < $fromStr) {
                            $badge = ['info', 'Scheduled'];
                        } elseif ($today > $toStr) {
                            $badge = ['warning', 'Expired'];
                        } else {
                            $badge = ['success', 'Active Today'];
                        }
                        $canToggle = $isAdmin || (int) $delegation->approver_id === (int) auth()->id();
                    @endphp
                    <tr>
                        <td>{{ $delegation->approver->name ?? '--' }}</td>
                        <td>{{ $delegation->delegate->name ?? '--' }}</td>
                        <td>{{ $delegation->from_date->format('d M Y') }}</td>
                        <td>{{ $delegation->to_date->format('d M Y') }}</td>
                        <td>{{ $delegation->reason }}</td>
                        <td><span class="badge bg-label-{{ $badge[0] }}">{{ $badge[1] }}</span></td>
                        <td>
                            @if ($canToggle)
                                <form method="POST" action="{{ route('approval-delegations.toggle', $delegation) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-{{ $delegation->is_active ? 'danger' : 'success' }}">
                                        {{ $delegation->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>
                            @else
                                <span class="text-muted small">View only</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">No approval delegations configured.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($delegations->hasPages())
        <div class="card-footer">{{ $delegations->links() }}</div>
    @endif
</div>
@endsection
