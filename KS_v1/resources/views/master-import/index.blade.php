@extends('layouts/contentNavbarLayout')

@section('title', 'Master Data Import')

@section('content')
<div class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4 class="py-2 mb-0">Master Data Import</h4>
            <span class="badge bg-label-primary px-3 py-2">Database: assetindentnew</span>
        </div>

        {{-- Alerts --}}
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <div class="d-flex align-items-center">
                    <i class="bx bx-check-circle me-2 fs-4"></i>
                    <div>
                        <strong>{{ session('success') }}</strong>
                        @if(session('zip_summary'))
                            <ul class="mb-0 mt-2 ps-3">
                                @foreach(session('zip_summary') as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if(session('import_details'))
                            <div class="mt-2 small text-muted">
                                @foreach(session('import_details') as $detail)
                                    <div>✓ {{ $detail }}</div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <div class="d-flex align-items-center">
                    <i class="bx bx-error-circle me-2 fs-4"></i>
                    <div>{{ session('error') }}</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="nav-align-top mb-4">
            <ul class="nav nav-tabs nav-fill" role="tablist">
                <li class="nav-item">
                    <button type="button" class="nav-link active" role="tab" data-bs-toggle="tab" data-bs-target="#nav-single" aria-controls="nav-single" aria-selected="true">
                        <i class="bx bx-file me-1"></i> Upload Single Module CSV
                    </button>
                </li>
                <li class="nav-item">
                    <button type="button" class="nav-link" role="tab" data-bs-toggle="tab" data-bs-target="#nav-zip" aria-controls="nav-zip" aria-selected="false">
                        <i class="bx bx-archive me-1"></i> Upload Full Master ZIP (All 10 Modules)
                    </button>
                </li>
            </ul>

            <div class="tab-content border border-top-0 rounded-bottom p-4 bg-white">
                {{-- Tab 1: Single Module CSV --}}
                <div class="tab-pane fade show active" id="nav-single" role="tabpanel">
                    <form action="{{ route('master-import.upload') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="import_type" value="single">

                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label fw-bold">Select Master Module <span class="text-danger">*</span></label>
                                <select name="module" class="form-select" required>
                                    <option value="">-- Choose Module (In Order 01 to 10) --</option>
                                    @foreach($modules as $key => $title)
                                        <option value="{{ $key }}">{{ $title }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Choose which table you are uploading to.</div>
                            </div>

                            <div class="col-md-5">
                                <label class="form-label fw-bold">Select CSV File <span class="text-danger">*</span></label>
                                <input type="file" name="file" class="form-control" accept=".csv,text/csv" required>
                                <div class="form-text">Accepted format: UTF-8 .csv</div>
                            </div>

                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bx bx-upload me-1"></i> Import CSV
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                {{-- Tab 2: Full ZIP Upload --}}
                <div class="tab-pane fade" id="nav-zip" role="tabpanel">
                    <form action="{{ route('master-import.upload') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="import_type" value="zip">

                        <div class="row g-3 align-items-center">
                            <div class="col-md-8">
                                <label class="form-label fw-bold">Select Master.zip File <span class="text-danger">*</span></label>
                                <input type="file" name="file" class="form-control" accept=".zip,application/zip" required>
                                <div class="form-text">
                                    Uploads and executes all 10 CSVs automatically in strict dependency order (01_companies &rarr; 10_vendors).
                                </div>
                            </div>

                            <div class="col-md-4 d-flex align-items-end">
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="bx bx-check-double me-1"></i> Import All 10 Modules (ZIP)
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Guide Card --}}
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-header bg-light py-3">
                <h6 class="mb-0 fw-bold"><i class="bx bx-info-circle me-1 text-primary"></i> Upload Sequence & Reference Rules</h6>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 80px;">Order</th>
                                <th>File / Table</th>
                                <th>Required Columns</th>
                                <th>Optional Columns</th>
                                <th>Linking Method</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><strong>01</strong></td><td>Companies</td><td><code>name, code</code></td><td>Address, City, State, Contact, Email</td><td>Root entity (No parent)</td></tr>
                            <tr><td><strong>02</strong></td><td>Branches</td><td><code>name, code, company_name</code></td><td>Address, City, State, Phone, Email</td><td>Matches Company name or code</td></tr>
                            <tr><td><strong>03</strong></td><td>Branch Locations</td><td><code>branch_name, location_name</code></td><td>-</td><td>Matches Branch name or code</td></tr>
                            <tr><td><strong>04</strong></td><td>Departments</td><td><code>department_name</code></td><td>-</td><td>Unique department name</td></tr>
                            <tr><td><strong>05</strong></td><td>Designations</td><td><code>designation_name</code></td><td>-</td><td>Unique designation name</td></tr>
                            <tr><td><strong>06</strong></td><td>Brands</td><td><code>brand_name</code></td><td><code>brand_description</code></td><td>Unique brand name</td></tr>
                            <tr><td><strong>07</strong></td><td>Asset Categories</td><td><code>category_name</code></td><td><code>parent_category</code></td><td>Parent name = Sub-category</td></tr>
                            <tr><td><strong>08</strong></td><td>Asset Types</td><td><code>asset_type_name, category_name, sub_category_name</code></td><td><code>asset_type_description</code></td><td>Matches Category & Sub Category</td></tr>
                            <tr><td><strong>09</strong></td><td>Item Masters</td><td><code>item_name, category_name, asset_type_name</code></td><td><code>item_code, uom, description</code></td><td>Code auto-generated if blank</td></tr>
                            <tr><td><strong>10</strong></td><td>Vendors</td><td><code>name, phone_number</code></td><td><code>email, gst_number, brands, address</code></td><td>Brands matched by name</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection
