<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BookIssue;
use App\Models\Branch;
use App\Models\Certificate;
use App\Models\Employee;
use App\Models\FeeInvoice;
use App\Models\InstitutionNotice;
use App\Models\InventoryItem;
use App\Models\LibraryBook;
use App\Models\Student;
use App\Models\TransportRoute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExtendedOperationsController extends Controller
{
    public function overview(): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        return response()->json([
            'data' => [
                'books' => LibraryBook::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->latest()->get(),
                'issues' => BookIssue::latest()->limit(20)->get(),
                'inventory' => InventoryItem::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->latest()->get(),
                'routes' => TransportRoute::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->latest()->get(),
                'certificates' => Certificate::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->latest()->get(),
                'notices' => InstitutionNotice::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->latest()->get(),
            ],
        ]);
    }

    public function storeBook(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'total_copies' => ['required', 'integer', 'min:1'],
        ]);

        $book = LibraryBook::create([
            ...$validated,
            'branch_id' => $branchId,
            'available_copies' => $validated['total_copies'],
        ]);

        return response()->json(['message' => 'Book added to library.', 'data' => $book], 201);
    }

    public function storeInventory(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:80'],
            'quantity' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['integer', 'min:0'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
        ]);

        $item = InventoryItem::create([...$validated, 'branch_id' => $branchId]);
        return response()->json(['message' => 'Inventory item saved.', 'data' => $item], 201);
    }

    public function storeTransport(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'route_name' => ['required', 'string', 'max:150'],
            'vehicle_no' => ['required', 'string', 'max:60'],
            'driver_name' => ['required', 'string', 'max:120'],
            'driver_phone' => ['required', 'string', 'max:40'],
            'monthly_fee_pkr' => ['required', 'numeric', 'min:0'],
        ]);

        $route = TransportRoute::create([...$validated, 'branch_id' => $branchId]);
        return response()->json(['message' => 'Transport route created.', 'data' => $route], 201);
    }

    public function issueCertificate(Request $request): JsonResponse
    {
        $branchId = (int) ($request->input('branch_id') ?? app('current_branch_id') ?? Branch::where('is_main', true)->value('id'));
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'certificate_type' => ['required', 'in:character,leaving,merit,custom'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $cert = Certificate::create([
            ...$validated,
            'branch_id' => $branchId,
            'certificate_no' => 'CERT-'.date('Y').'-'.random_int(1000, 9999),
            'issued_date' => date('Y-m-d'),
        ]);

        return response()->json(['message' => 'Certificate issued.', 'data' => $cert], 201);
    }

    public function storeNotice(Request $request): JsonResponse
    {
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string'],
            'audience' => ['required', 'in:all,staff,parents,students'],
        ]);

        $notice = InstitutionNotice::create([...$validated, 'branch_id' => $branchId]);
        return response()->json(['message' => 'Notice published.', 'data' => $notice], 201);
    }

    public function reportsSummary(): JsonResponse
    {
        $institution = app('current_institution');
        $branchId = app()->bound('current_branch_id') ? app('current_branch_id') : null;

        return response()->json([
            'data' => [
                'students_total' => Student::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->count(),
                'employees_total' => Employee::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->count(),
                'fees_collected_pkr' => (float) FeeInvoice::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->sum('paid_amount'),
                'fees_outstanding_pkr' => (float) FeeInvoice::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->sum('balance_due'),
                'recent_audit_logs' => AuditLog::where('institution_id', $institution->id)->latest()->limit(20)->get(),
            ],
        ]);
    }
}
