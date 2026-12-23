<?php

namespace App\Http\Controllers\Department;

use App\Http\Controllers\Controller;
use App\Models\Department;
use Illuminate\Http\Request;
use App\Http\Requests\Department\DepartmentRequest;
use Illuminate\Support\Facades\DB;

class DepartmentController extends Controller
{

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,inactive'],
            'is_default_store' => ['nullable', 'in:1,0'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));

        $departments = Department::query()
            ->when($search !== '', fn ($q) => $q->where('department_name', 'like', "%{$search}%"))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when(isset($filters['is_default_store']) && $filters['is_default_store'] !== '', fn ($q) => $q->where('is_default_store', $filters['is_default_store'] === '1'))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('department.index', compact('departments'));
    }

    public function create()
    {
        return view('department.create');
    }

    public function store(DepartmentRequest $request)
    {
        $validated = $request->validated();
        $isDefault = $request->boolean('is_default_store');

        if ($isDefault && ($validated['status'] ?? '') !== 'active') {
            return back()
                ->withInput()
                ->withErrors(['is_default_store' => 'Only an active department can be set as Default To Store.']);
        }

        $validated['is_default_store'] = $isDefault;

        DB::transaction(function () use ($validated, $isDefault) {
            if ($isDefault) {
                Department::query()->where('is_default_store', true)->update(['is_default_store' => false]);
            }

            Department::create($validated);
        });

        return redirect()
            ->route('department.index')
            ->with('success', 'Department created successfully.');
    }

    public function edit(Department $department)
    {
        return view('department.edit', compact('department'));
    }

    public function update(DepartmentRequest $request, Department $department)
    {
        $validated = $request->validated();
        $isDefault = $request->boolean('is_default_store');

        if ($isDefault && ($validated['status'] ?? '') !== 'active') {
            return back()
                ->withInput()
                ->withErrors(['is_default_store' => 'Only an active department can be set as Default To Store.']);
        }

        $validated['is_default_store'] = $isDefault;

        DB::transaction(function () use ($department, $validated, $isDefault) {
            if ($isDefault) {
                Department::query()
                    ->where('id', '!=', $department->id)
                    ->where('is_default_store', true)
                    ->update(['is_default_store' => false]);
            }

            $department->update($validated);
        });

        return redirect()
            ->route('department.index')
            ->with('success', 'Department updated successfully.');
    }

    public function destroy(Department $department)
    {
        $department->delete();

        return redirect()
            ->route('department.index')
            ->with('success', 'Department deleted successfully.');
    }

    
    public function updateStatus(Request $request)
    {
        $department = Department::findOrFail($request->id);

        $department->status = $request->status;
        if ($request->status !== 'active') {
            $department->is_default_store = false;
        }
        $department->save();

        return response()->json(['success' => true]);
    }
    
}
