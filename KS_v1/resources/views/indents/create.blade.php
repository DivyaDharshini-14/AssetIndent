@extends('layouts/contentNavbarLayout')

@section('title', isset($indent) ? 'Edit Indent' : 'Create Indent')

@section('page-style')
<style>
    .item-suggest-dropdown {
        z-index: 1080;
        max-height: 260px;
        overflow-y: auto;
        background: #fff;
        border: 1px solid #d9dee3;
        border-radius: .375rem;
        box-shadow: 0 .25rem .75rem rgba(34, 48, 62, .14);
    }
    .item-suggest-dropdown .item-suggest-option {
        display: block;
        width: 100%;
        text-align: left;
        border: 0;
        border-bottom: 1px solid #f0f2f4;
        background: transparent;
        padding: .55rem .75rem;
        cursor: pointer;
    }
    .item-suggest-dropdown .item-suggest-option:last-child { border-bottom: 0; }
    .item-suggest-dropdown .item-suggest-option:hover,
    .item-suggest-dropdown .item-suggest-option.is-active {
        background: #f5f5f9;
    }
    .item-suggest-dropdown .item-suggest-title {
        display: block;
        font-weight: 600;
        color: #384551;
        font-size: .875rem;
    }
    .item-suggest-dropdown .item-suggest-meta {
        display: block;
        color: #a1acb8;
        font-size: .75rem;
        margin-top: .1rem;
    }
    .item-suggest-dropdown .item-suggest-empty,
    .item-suggest-dropdown .item-suggest-loading {
        padding: .65rem .75rem;
        color: #a1acb8;
        font-size: .8125rem;
    }
</style>
@endsection

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">{{ isset($indent) ? 'Edit Indent' : 'Create Indent' }}</h4>
    <a href="{{ route('indents.index') }}" class="btn btn-secondary btn-sm">Back to list</a>
</div>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">{{ isset($indent) ? 'Edit Indent' : 'New Indent' }}</h5>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ isset($indent) ? route('indents.update', $indent) : route('indents.store') }}">
            @csrf
            @if (isset($indent))
                @method('PUT')
            @endif

            @php
                $allowedStores = $allowedToStores ?? collect($defaultToStore ? [$defaultToStore] : []);
                $allowedStoreIds = $allowedStores->pluck('id')->map(fn ($id) => (int) $id)->all();
                $fallbackToStoreId = $defaultToStore?->id ?? $allowedStores->first()?->id ?? '';
                if (isset($indent) && $indent->to_store_id && in_array((int) $indent->to_store_id, $allowedStoreIds, true)) {
                    $initialToStoreId = $indent->to_store_id;
                } else {
                    $initialToStoreId = $fallbackToStoreId;
                }
                $toStoreId = old('to_store_id', $initialToStoreId);
                $selectedToStore = $allowedStores->firstWhere('id', (int) $toStoreId) ?? $defaultToStore ?? $allowedStores->first();
                $toStoreName = $selectedToStore?->department_name ?? '';

                $fromStores = $fromStoreOptions ?? collect();
                $allowFromSearch = (bool) ($allowFromStoreSearch ?? false);
                $eligibleFromStores = $fromStores->reject(fn ($d) => (int) $d->id === (int) $toStoreId)->values();
                $savedFromStoreId = old('from_store_id', $indent->from_store_id ?? $indent->department_id ?? '');

                if ($allowFromSearch) {
                    $fromStoreId = $savedFromStoreId;
                    $fromStoreName = $departments->firstWhere('id', (int) $fromStoreId)?->department_name
                        ?? ($fromStoreId ? (\App\Models\Department::find($fromStoreId)?->department_name ?? '') : '');
                } else {
                    $eligibleFromIds = $eligibleFromStores->pluck('id')->map(fn ($id) => (int) $id)->all();
                    if ($savedFromStoreId !== '' && in_array((int) $savedFromStoreId, $eligibleFromIds, true)) {
                        $fromStoreId = $savedFromStoreId;
                    } else {
                        $fromStoreId = $eligibleFromStores->first()?->id ?? '';
                    }
                    $fromStoreName = $fromStores->firstWhere('id', (int) $fromStoreId)?->department_name ?? '';
                }

                $itemCategoryId = old('item_category_id', $indent->item_category_id ?? '');
                $priorityValue = old('priority', $indent->priority ?? 'Medium');
                $itemCategoryName = $categories->firstWhere('id', (int) $itemCategoryId)?->category_name ?? '';
            @endphp

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label" for="{{ $allowFromSearch ? 'from_store_display' : 'from_store_id' }}">From Store <span class="text-danger">*</span></label>
                    @if ($allowFromSearch)
                        <input type="hidden" name="from_store_id" id="from_store_id" value="{{ $fromStoreId }}" required>
                        <input type="hidden" name="department_id" id="department_id_mirror" value="{{ $fromStoreId }}">
                        <input type="text"
                               class="form-control @error('from_store_id') is-invalid @enderror"
                               id="from_store_display"
                               value="{{ $fromStoreName }}"
                               placeholder="Type to search..."
                               autocomplete="off"
                               required>
                    @elseif ($fromStores->count() > 1 && $eligibleFromStores->isNotEmpty())
                        <input type="hidden" name="department_id" id="department_id_mirror" value="{{ $fromStoreId }}">
                        @if ($eligibleFromStores->count() === 1 && $allowedStores->count() <= 1)
                            <input type="hidden" name="from_store_id" id="from_store_id" value="{{ $fromStoreId }}" required>
                            <input type="text"
                                   class="form-control bg-light @error('from_store_id') is-invalid @enderror"
                                   id="from_store_display_locked"
                                   value="{{ $fromStoreName }}"
                                   readonly
                                   autocomplete="off"
                                   required>
                        @else
                            <select name="from_store_id"
                                    id="from_store_id"
                                    class="form-select @error('from_store_id') is-invalid @enderror"
                                    required>
                                @foreach ($fromStores as $fromStore)
                                    @if ((int) $fromStore->id !== (int) $toStoreId || $allowedStores->count() > 1)
                                        <option value="{{ $fromStore->id }}"
                                                @selected((string) $fromStoreId === (string) $fromStore->id)
                                                @disabled((int) $fromStore->id === (int) $toStoreId)>
                                            {{ $fromStore->department_name }}
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        @endif
                    @elseif ($eligibleFromStores->count() === 1)
                        <input type="hidden" name="from_store_id" id="from_store_id" value="{{ $fromStoreId }}" required>
                        <input type="hidden" name="department_id" id="department_id_mirror" value="{{ $fromStoreId }}">
                        <input type="text"
                               class="form-control bg-light @error('from_store_id') is-invalid @enderror"
                               id="from_store_display_locked"
                               value="{{ $fromStoreName }}"
                               readonly
                               autocomplete="off"
                               required>
                    @else
                        <input type="hidden" name="from_store_id" id="from_store_id" value="" required>
                        <input type="hidden" name="department_id" id="department_id_mirror" value="">
                        <input type="text"
                               class="form-control bg-light @error('from_store_id') is-invalid @enderror"
                               id="from_store_display_empty"
                               value=""
                               placeholder="No department assigned"
                               readonly
                               autocomplete="off"
                               required>
                        <div class="text-danger small mt-1">
                            No active department is assigned to this requester (or all assigned departments match To Store). Assign a department under Setting → Employee.
                        </div>
                    @endif
                    @error('from_store_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="to_store_id">To Store <span class="text-danger">*</span></label>
                    @if ($allowedStores->count() > 1)
                        <select name="to_store_id"
                                id="to_store_id"
                                class="form-select @error('to_store_id') is-invalid @enderror"
                                required>
                            @foreach ($allowedStores as $allowedStore)
                                <option value="{{ $allowedStore->id }}" @selected((string) $toStoreId === (string) $allowedStore->id)>
                                    {{ $allowedStore->department_name }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        <input type="hidden" name="to_store_id" id="to_store_id" value="{{ $toStoreId }}" required>
                        <input type="text"
                               class="form-control bg-light @error('to_store_id') is-invalid @enderror"
                               id="to_store_display"
                               value="{{ $toStoreName }}"
                               placeholder="No Default To Store configured"
                               readonly
                               autocomplete="off"
                               required>
                        @if ($allowedStores->isEmpty())
                            <div class="text-danger small mt-1">No active Default To Store is configured. Set one under Master → Department.</div>
                        @endif
                    @endif
                    @error('to_store_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="priority">Priority <span class="text-danger">*</span></label>
                    <select class="form-select @error('priority') is-invalid @enderror" id="priority" name="priority" required>
                        @foreach (['Low', 'Medium', 'High', 'Urgent'] as $priority)
                            <option value="{{ $priority }}" {{ $priorityValue === $priority ? 'selected' : '' }}>
                                {{ $priority }}
                            </option>
                        @endforeach
                    </select>
                    @error('priority')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="tag">Tag</label>
                    <input type="text" class="form-control @error('tag') is-invalid @enderror" id="tag" name="tag"
                           value="{{ old('tag', $indent->tag ?? '') }}" placeholder="Type to search..." autocomplete="off">
                    @error('tag')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="required_date">Required Date</label>
                    <input type="date"
                           class="form-control @error('required_date') is-invalid @enderror"
                           id="required_date"
                           name="required_date"
                           value="{{ old('required_date', isset($indent) && $indent->required_date ? \Carbon\Carbon::parse($indent->required_date)->format('Y-m-d') : '') }}">
                    @error('required_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" value="1" id="is_urgent" name="is_urgent"
                               @checked(old('is_urgent', $indent->is_urgent ?? false))>
                        <label class="form-check-label" for="is_urgent">Is Urgent</label>
                    </div>
                </div>
            </div>

            <hr class="my-4">
            <div class="mb-4">
                <label class="form-label" for="purpose">Purpose / Reason <span class="text-danger">*</span></label>
                <textarea class="form-control @error('purpose') is-invalid @enderror" id="purpose" name="purpose" rows="2"
                          placeholder="Enter purpose/reason..." required>{{ old('purpose', $indent->purpose ?? '') }}</textarea>
                @error('purpose')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <hr class="my-4">
            @php
                $oldItems = old('items', isset($indent)
                    ? $indent->items->map->only(['item_master_id', 'item_name', 'quantity', 'item_remarks'])->values()->all()
                    : [['quantity' => 1]]);
            @endphp

            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h6 class="fw-bold mb-0">Indent Items</h6>
                <button type="button" class="btn btn-sm btn-secondary" id="add-item-btn">
                    <i class="bx bx-plus"></i> Add Item
                </button>
            </div>

            @error('items')<div class="text-danger mb-2">{{ $message }}</div>@enderror
            <p class="text-muted">Search Item Master by name. Branch stock is for reference only.</p>
            <div id="items-container"></div>
            <template id="indent-line">
                <div class="item-row border rounded p-3 mb-3">
                    <div class="d-flex justify-content-end mb-2">
                        <button type="button" class="btn btn-outline-danger btn-sm px-2 py-1 remove-item-btn" title="Remove item" aria-label="Remove item">
                            <i class="bx bx-trash"></i>
                        </button>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">Asset Name <span class="text-danger">*</span></label>
                            <input type="hidden" data-key="item_master_id">
                            <input class="form-control" data-key="item_name" placeholder="Enter or search asset name" autocomplete="off" required>
                            <span class="text-danger small item-error d-block"></span>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Asset Type <span class="text-danger">*</span></label>
                            <input class="form-control bg-light" data-field="asset_type_name" placeholder="Auto-filled" readonly>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Asset Category</label>
                            <input class="form-control bg-light" data-field="category_name" placeholder="Auto-filled" readonly>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">Qty <span class="text-danger">*</span></label>
                            <input type="number" min="1" step="1" class="form-control" data-key="quantity" required>
                            <span class="text-danger small quantity-error d-block"></span>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Unit</label>
                            <input class="form-control bg-light" data-field="unit" placeholder="Nos" readonly>
                        </div>
                        <div class="col-12 mt-2">
                            <label class="form-label">Remarks</label>
                            <textarea class="form-control" data-key="item_remarks" maxlength="2000" rows="2" placeholder="Remarks for new asset"></textarea>
                            <span class="text-danger small remarks-error d-block"></span>
                        </div>
                    </div>
                </div>
            </template>

            <div class="text-end mt-3">
                <button type="submit" name="action" value="draft" class="btn btn-outline-secondary">Save Draft</button>
                <button type="submit" name="action" value="submit" class="btn btn-primary">Submit for Approval</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {

    const initialItems = {{ Illuminate\Support\Js::from($oldItems) }};
    const messages = {{ Illuminate\Support\Js::from($errors->getMessages()) }};
    const invalid = @json(\App\Services\Procurement\IndentCatalog::INVALID);
    const container = document.getElementById('items-container');
    const itemSuggestUrl = @json(route('indents.items.suggest'));
    const indentId = @json(isset($indent) ? $indent->id : null);
    const fieldSuggestUrl = @json(route('indents.fields.suggest'));
    function escHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function refreshRemoveButtons() {
        const rows = container.querySelectorAll('.item-row');
        rows.forEach(function (row) {
            const btn = row.querySelector('.remove-item-btn');
            if (btn) btn.disabled = rows.length === 1;
        });
    }

    function createDropdown() {
        const dropdown = document.createElement('div');
        dropdown.className = 'item-suggest-dropdown';
        dropdown.setAttribute('role', 'listbox');
        document.body.appendChild(dropdown);
        return dropdown;
    }

    function positionDropdown(dropdown, inputEl) {
        const rect = inputEl.getBoundingClientRect();
        dropdown.style.position = 'fixed';
        dropdown.style.left = rect.left + 'px';
        dropdown.style.width = Math.max(rect.width, 280) + 'px';
        dropdown.style.top = (rect.bottom + 4) + 'px';
        dropdown.style.right = 'auto';
    }

    function initSuggestions(inputEl, options) {
        if (!inputEl || inputEl.dataset.suggestionsReady === '1') return;
        inputEl.dataset.suggestionsReady = '1';

        let debounceTimer = null;
        let requestToken = 0;
        let dropdown = null;
        let activeIndex = -1;
        let currentItems = [];

        function hideDropdown() {
            ++requestToken;
            clearTimeout(debounceTimer);
            if (dropdown) {
                dropdown.remove();
                dropdown = null;
            }
            activeIndex = -1;
            currentItems = [];
        }

        function ensureDropdown() {
            if (!dropdown) dropdown = createDropdown();
            positionDropdown(dropdown, inputEl);
            return dropdown;
        }

        function setActiveOption(index) {
            if (!dropdown) return;
            const opts = dropdown.querySelectorAll('.item-suggest-option');
            opts.forEach(function (el, i) {
                el.classList.toggle('is-active', i === index);
            });
            if (index >= 0 && opts[index]) opts[index].scrollIntoView({ block: 'nearest' });
            activeIndex = index;
        }

        function selectItem(item) {
            if (!item) return;
            if (typeof options.onSelect === 'function') {
                options.onSelect(item);
            } else if (item.value != null) {
                inputEl.value = item.value;
            } else if (item.item_name != null) {
                inputEl.value = item.item_name;
            }
            hideDropdown();
        }

        function renderSuggestions(items, state) {
            const panel = ensureDropdown();
            panel.innerHTML = '';
            currentItems = items || [];
            activeIndex = -1;

            if (state === 'loading') {
                panel.innerHTML = '<div class="item-suggest-loading">Searching...</div>';
                return;
            }

            if (!currentItems.length) {
                panel.innerHTML = '<div class="item-suggest-empty">' + escHtml(options.emptyText || 'No matches found') + '</div>';
                return;
            }

            currentItems.forEach(function (item, index) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'item-suggest-option';
                btn.setAttribute('role', 'option');
                const title = item.item_master_id ? item.item_name : (item.label || item.value || '');
                const meta = item.meta || '';
                btn.innerHTML =
                    '<span class="item-suggest-title">' + escHtml(title) + '</span>' +
                    (meta ? '<span class="item-suggest-meta">' + escHtml(meta) + '</span>' : '');
                if (item.item_master_id) {
                    btn.innerHTML += '<span class="item-suggest-meta ' + stockColor(item) + '">Branch Stock: ' + escHtml(stockText(item)) + '</span>';
                }
                btn.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    selectItem(item);
                });
                btn.addEventListener('mouseenter', function () {
                    setActiveOption(index);
                });
                panel.appendChild(btn);
            });
        }

        function fetchSuggestions(term) {
            if (typeof options.shouldFetch === 'function' && !options.shouldFetch()) {
                hideDropdown();
                return;
            }

            const token = ++requestToken;
            renderSuggestions([], 'loading');

            fetch(options.buildUrl(term), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(function (r) { if (!r.ok) throw Error(); return r.json(); })
                .then(function (data) {
                    if (token !== requestToken) return;
                    const results = data.results || [];
                    if (typeof options.onResults === 'function') options.onResults(results);
                    renderSuggestions(results);
                })
                .catch(function () {
                    if (token !== requestToken) return;
                    if (typeof options.onResults === 'function') options.onResults([]);
                    ensureDropdown().textContent = 'Search unavailable. Please try again.';
                });
        }

        inputEl.addEventListener('input', function () {
            hideDropdown();
            debounceTimer = setTimeout(function () {
                fetchSuggestions(inputEl.value.trim());
            }, 220);
        });

        inputEl.addEventListener('focus', function () {
            fetchSuggestions(inputEl.value.trim());
        });

        inputEl.addEventListener('keydown', function (e) {
            if (!dropdown) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!currentItems.length) return;
                setActiveOption(Math.min(activeIndex + 1, currentItems.length - 1));
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (!currentItems.length) return;
                setActiveOption(Math.max(activeIndex - 1, 0));
            } else if (e.key === 'Enter') {
                if (activeIndex >= 0 && currentItems[activeIndex]) {
                    e.preventDefault();
                    selectItem(currentItems[activeIndex]);
                }
            } else if (e.key === 'Escape') {
                hideDropdown();
            }
        });

        inputEl.addEventListener('blur', function () {
            setTimeout(hideDropdown, 150);
        });

        if (options.buildUrl === lookupUrl) store.addEventListener('change', hideDropdown);
        window.addEventListener('scroll', function () {
            if (dropdown) positionDropdown(dropdown, inputEl);
        }, true);
        window.addEventListener('resize', function () {
            if (dropdown) positionDropdown(dropdown, inputEl);
        });
    }

    const store = document.getElementById('to_store_id');
    let nextIndex = 0;

    function stockText(item) {
        return item.stock == null ? 'Unavailable' : item.stock + ' ' + item.unit;
    }

    function stockColor(item) {
        return item.stock == null ? 'text-muted' : (item.stock > 0 ? 'text-success' : 'text-danger');
    }

    function display(row, item) {
        row.querySelectorAll('[data-field]').forEach(function (field) {
            field.value = item?.[field.dataset.field] || '';
            if (field.dataset.field === 'stock') {
                field.value = item ? stockText(item) : '';
                field.className = 'form-control bg-light ' + (item ? stockColor(item) : '');
            }
        });
    }

    function lookupUrl(term, ids = []) {
        const url = new URL(itemSuggestUrl, location.href);
        url.searchParams.set('q', term);
        url.searchParams.set('to_store_id', store.value);
        if (indentId) url.searchParams.set('indent_id', indentId);
        ids.forEach(id => url.searchParams.append('ids[]', id));
        return url;
    }

    async function refresh(rows) {
        const pending = [];
        for (const row of rows) {
            const id = row.querySelector('[data-key=item_master_id]').value;
            if (!id) continue;
            const stock = row.querySelector('[data-field=stock]');
            if (stock) {
                stock.value = store.value ? 'Loading...' : 'Select To Store';
                stock.className = 'form-control bg-light text-muted';
            }
            const token = row.lookup = Symbol();
            pending.push({row, id, stock, token});
        }
        while (pending.length) {
            const batch = pending.splice(0, 100);
            try {
                const response = await fetch(lookupUrl('', batch.map(entry => entry.id)), {
                    headers: {Accept: 'application/json'}, cache: 'no-store'
                });
                if (!response.ok) throw Error();
                const {results} = await response.json();
                for (const {row, id, token} of batch) {
                    if (row.lookup !== token) continue;
                    const item = results.find(result => String(result.item_master_id) === id);
                    if (!item || item.item_name !== row.querySelector('[data-key=item_name]').value) {
                        row.invalidate();
                    } else {
                        display(row, item);
                    }
                }
            } catch {
                batch.forEach(({row, token, stock}) => {
                    if (row.lookup === token && stock) stock.value = 'Unavailable';
                });
            }
        }
    }

    function addRow(values = {}, key = nextIndex) {
        const row = document.getElementById('indent-line').content.firstElementChild.cloneNode(true);
        const index = nextIndex++;
        row.querySelectorAll('[data-key]').forEach(input => {
            const field = input.dataset.key;
            input.name = 'items[' + index + '][' + field + ']';
            input.value = values[field] ?? (field === 'quantity' ? 1 : '');
        });
        container.appendChild(row);
        const name = row.querySelector('[data-key=item_name]');
        const id = row.querySelector('[data-key=item_master_id]');
        const error = row.querySelector('.item-error');
        const message = field => messages['items.' + key + '.' + field]?.[0] || '';
        error.textContent = message('item_name') || message('item_master_id');
        row.querySelector('.quantity-error').textContent = message('quantity');
        row.querySelector('.remarks-error').textContent = message('item_remarks');
        row.invalidate = function () {
            row.lookup = null;
            id.value = '';
            display(row, null);
            name.setCustomValidity(invalid);
            error.textContent = invalid;
        };
        if (!id.value && name.value) row.invalidate();
        name.addEventListener('input', () => {
            row.invalidate();
            error.textContent = '';
        });
        name.addEventListener('invalid', () => error.textContent = invalid);
        initSuggestions(name, {
            emptyText: invalid,
            buildUrl: lookupUrl,
            onSelect(item) {
                name.value = item.item_name;
                id.value = item.item_master_id;
                error.textContent = '';
                name.setCustomValidity('');
                display(row, item);
                refresh([row]);
            }
        });
        refreshRemoveButtons();
    }

    Object.entries(initialItems).forEach(([key, item]) => addRow(item, key));
    if (!container.children.length) addRow();
    document.getElementById('add-item-btn').addEventListener('click', () => addRow());
    store.addEventListener('change', () => refresh(container.children));
    refresh(container.children);
    container.addEventListener('click', function (e) {
        const removeBtn = e.target.closest('.remove-item-btn');
        if (!removeBtn || removeBtn.disabled) return;
        removeBtn.closest('.item-row').remove();
        refreshRemoveButtons();
    });
    function wireHeaderField(displayEl, hiddenEl, field, onSelect, extraQueryFn) {
        if (!displayEl) return;
        initSuggestions(displayEl, {
            emptyText: 'No matches found',
            buildUrl: function (term) {
                let url = fieldSuggestUrl + '?field=' + encodeURIComponent(field) + '&q=' + encodeURIComponent(term || '') + '&limit=20';
                if (typeof extraQueryFn === 'function') {
                    const extra = extraQueryFn();
                    if (extra) url += extra;
                }
                return url;
            },
            onSelect: function (item) {
                if (typeof onSelect === 'function') {
                    onSelect(item);
                    return;
                }
                if (hiddenEl) hiddenEl.value = item.value || '';
                displayEl.value = item.label || item.value || '';
            }
        });
        if (hiddenEl) {
            displayEl.addEventListener('input', function () {
                if (!displayEl.value.trim()) {
                    hiddenEl.value = '';
                }
            });
        }
    }

    const fromStoreHidden = document.getElementById('from_store_id');
    const fromStoreDisplay = document.getElementById('from_store_display');
    const deptMirror = document.getElementById('department_id_mirror');
    const toStoreHidden = document.getElementById('to_store_id');
    const toStoreDisplay = document.getElementById('to_store_display');
    const prioritySelect = document.getElementById('priority');
    const tagInput = document.getElementById('tag');

    if (fromStoreDisplay) {
        wireHeaderField(fromStoreDisplay, fromStoreHidden, 'store', function (item) {
            fromStoreHidden.value = item.value || '';
            fromStoreDisplay.value = item.label || '';
            if (deptMirror) deptMirror.value = item.value || '';
        });
    }

    if (fromStoreHidden && fromStoreHidden.tagName === 'SELECT') {
        const syncMirrorFromSelect = function () {
            if (deptMirror) deptMirror.value = fromStoreHidden.value || '';
        };
        fromStoreHidden.addEventListener('change', syncMirrorFromSelect);

        if (toStoreHidden && toStoreHidden.tagName === 'SELECT') {
            const excludeSelectedToStore = function () {
                const selectedTo = String(toStoreHidden.value || '');
                let firstEnabled = null;
                Array.from(fromStoreHidden.options).forEach(function (opt) {
                    const match = opt.value && opt.value === selectedTo;
                    opt.disabled = match;
                    opt.hidden = match;
                    if (!match && firstEnabled === null) {
                        firstEnabled = opt.value;
                    }
                });
                if (fromStoreHidden.value === selectedTo && firstEnabled !== null) {
                    fromStoreHidden.value = firstEnabled;
                }
                syncMirrorFromSelect();
            };
            toStoreHidden.addEventListener('change', excludeSelectedToStore);
            excludeSelectedToStore();
        }
    }

    if (prioritySelect) {
        prioritySelect.addEventListener('change', function () {
            if (String(prioritySelect.value).toLowerCase() === 'urgent') {
                const urgent = document.getElementById('is_urgent');
                if (urgent) urgent.checked = true;
            }
        });
    }

    wireHeaderField(tagInput, null, 'tag', function (item) {
        tagInput.value = item.value || item.label || '';
    });

    if (fromStoreDisplay && deptMirror && fromStoreHidden) {
        fromStoreDisplay.addEventListener('input', function () {
            if (!fromStoreDisplay.value.trim()) {
                fromStoreHidden.value = '';
                deptMirror.value = '';
            }
        });
    }
});
</script>
@endsection
