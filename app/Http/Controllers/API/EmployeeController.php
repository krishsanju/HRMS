<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use Illuminate\Support\Facades\Storage;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $query = Employee::with('department');

        // Search by name or email
        if ($request->has('search')) {
            $searchTerm = '%' . $request->search . '%';
            $query->where(function ($q) use ($searchTerm) {
                $q->where('first_name', 'like', $searchTerm)
                    ->orWhere('last_name', 'like', $searchTerm)
                    ->orWhere('email', 'like', $searchTerm);
            });
        }

        // Filter by department_id
        if ($request->has('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Sorting
        if ($request->has('sort_by') && $request->has('sort_direction')) {
            $query->orderBy($request->sort_by, $request->sort_direction);
        } else {
            $query->orderBy('last_name')->orderBy('first_name');
        }

        return $query->paginate($request->get('per_page', 15));
    }

    public function store(Request $r)
    {
        // Basic validation, more robust validation should be in a FormRequest
        $validatedData = $r->validate([
            'employee_code' => 'required|unique:employees,employee_code|max:255',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:employees,email|max:255',
            'department_id' => 'nullable|exists:departments,id',
            'joining_date' => 'required|date',
            'status' => 'required|in:active,inactive,on_leave,terminated',
        ]);

        return Employee::create($validatedData);
    }

    public function show($id)
    {
        return Employee::with(['department', 'attendances', 'leaveRequests', 'documents'])->findOrFail($id);
    }

    public function update(Request $r, $id)
    {
        $employee = Employee::findOrFail($id);

        // Basic validation, more robust validation should be in a FormRequest
        $validatedData = $r->validate([
            'employee_code' => 'required|unique:employees,employee_code,' . $id . '|max:255',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:employees,email,' . $id . '|max:255',
            'department_id' => 'nullable|exists:departments,id',
            'joining_date' => 'required|date',
            'status' => 'required|in:active,inactive,on_leave,terminated',
        ]);

        $employee->update($validatedData);
        return $employee;
    }

    public function destroy($id)
    {
        $employee = Employee::findOrFail($id);
        if ($employee->avatar_path) {
            Storage::disk('public')->delete($employee->avatar_path);
        }
        // Note: Documents and their files will be deleted via cascade/observers if set up,
        // or would need manual deletion here.
        $employee->delete();
        return response()->json(null, 204);
    }

    public function uploadAvatar(Request $request, Employee $employee)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        // Delete old avatar if it exists
        if ($employee->avatar_path) {
            Storage::disk('public')->delete($employee->avatar_path);
        }

        $path = $request->file('avatar')->store('avatars', 'public');

        $employee->update(['avatar_path' => $path]);

        return response()->json($employee->fresh());
    }

    public function uploadDocument(Request $request, Employee $employee)
    {
        $request->validate([
            'document' => 'required|file|mimes:pdf,doc,docx,jpg,png|max:5120',
        ]);

        $file = $request->file('document');
        $path = $file->store('documents/' . $employee->id, 'public');
        $originalName = $file->getClientOriginalName();

        $document = $employee->documents()->create([
            'file_path' => $path,
            'original_name' => $originalName,
        ]);

        return response()->json($document, 201);
    }

    public function deleteDocument(Employee $employee, EmployeeDocument $document)
    {
        // Ensure the document belongs to the employee to prevent unauthorized deletion
        if ($document->employee_id !== $employee->id) {
            abort(403, 'This document does not belong to the specified employee.');
        }

        Storage::disk('public')->delete($document->file_path);
        $document->delete();

        return response()->json(null, 204);
    }
}