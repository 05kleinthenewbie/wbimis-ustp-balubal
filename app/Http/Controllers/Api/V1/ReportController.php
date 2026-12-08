<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Booking;
use App\Models\IncidentReport;
use App\Models\InventoryItem;
use App\Models\UserLiability;
use Illuminate\Http\JsonResponse;

class ReportController extends ApiController
{
    public function index(): JsonResponse
    {
        $this->ensureAdmin();

        return response()->json([
            'inventoryStats' => [
                'total' => InventoryItem::count(),
                'by_condition' => InventoryItem::selectRaw('`condition`, count(*) as total')
                    ->groupBy('condition')
                    ->pluck('total', 'condition'),
                'by_status' => InventoryItem::selectRaw('status, count(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status'),
                'past_service_life' => InventoryItem::whereIn('status', ['active', 'for_disposal'])
                    ->whereNotNull('expiration_date')
                    ->whereDate('expiration_date', '<', today())
                    ->count(),
                'expiring_soon' => InventoryItem::whereIn('status', ['active', 'for_disposal'])
                    ->whereNotNull('expiration_date')
                    ->whereDate('expiration_date', '>=', today())
                    ->whereDate('expiration_date', '<=', today()->addDays(30))
                    ->count(),
            ],
            'bookingStats' => [
                'total' => Booking::count(),
                'by_status' => Booking::selectRaw('booking_status, count(*) as total')
                    ->groupBy('booking_status')
                    ->pluck('total', 'booking_status'),
            ],
            'incidentStats' => [
                'total' => IncidentReport::count(),
                'by_status' => IncidentReport::selectRaw('status, count(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status'),
                'by_type' => IncidentReport::selectRaw('incident_type, count(*) as total')
                    ->groupBy('incident_type')
                    ->pluck('total', 'incident_type'),
                'liabilities_assigned' => UserLiability::count(),
                'liabilities_settled' => UserLiability::where('liability_status', 'settled')->count(),
            ],
        ]);
    }
}
