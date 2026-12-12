<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\IncidentReport;
use App\Models\InventoryItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncidentReportController extends ApiController
{
    /**
     * List incident reports.
     */
    public function index(): JsonResponse
    {
        $this->ensureAdmin();

        $query = IncidentReport::with(['reporter', 'inventoryItem'])->latest();

        return response()->json([
            'data' => $query->get(),
            'inventoryItems' => InventoryItem::select('id', 'item_name', 'property_no')->get(),
        ]);
    }

    /**
     * Create a new incident report.
     */
    public function store(Request $request): JsonResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'item_id' => ['nullable', 'exists:inventory_items,id'],
            'incident_type' => ['required', 'string', 'max:100'],
            'incident_description' => ['required', 'string'],
            'incident_date' => ['nullable', 'date'],
        ]);

        $incident = IncidentReport::create([
            ...$validated,
            'reported_by' => $this->user()->id,
            'status' => 'open',
        ]);

        return response()->json([
            'message' => 'Incident report submitted successfully.',
            'incident' => $incident->load(['reporter', 'inventoryItem']),
        ], 201);
    }

    /**
     * Show a single incident report.
     */
    public function show(string $id): JsonResponse
    {
        $this->ensureAdmin();

        $incident = IncidentReport::with([
            'reporter', 'inventoryItem',
        ])->findOrFail($id);

        return response()->json(['incident' => $incident]);
    }

    /**
     * Update an incident report (admin review).
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'status' => ['required', 'in:open,under_review,resolved'],
        ]);

        $incident = IncidentReport::findOrFail($id);
        $incident->update(['status' => $validated['status']]);

        return response()->json([
            'message' => 'Incident updated successfully.',
            'incident' => $incident->load(['reporter', 'inventoryItem']),
        ]);
    }
}
