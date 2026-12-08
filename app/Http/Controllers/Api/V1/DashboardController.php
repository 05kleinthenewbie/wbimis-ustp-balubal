<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Booking;
use App\Models\IncidentReport;
use App\Models\InventoryItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->user();

        if ($user === null) {
            abort(401);
        }

        $isAdmin = $this->isAdmin();

        if ($isAdmin) {
            $payload = [
                'stats' => [
                    'pendingBookings' => Booking::where('booking_status', 'pending')->count(),
                    'openIncidents' => IncidentReport::whereIn('status', ['open', 'under_review'])->count(),
                    'inventoryTotal' => InventoryItem::count(),
                ],
                'inventorySummary' => InventoryItem::selectRaw('`condition`, count(*) as total')->groupBy('condition')->pluck('total', 'condition'),
                'recentIncidents' => IncidentReport::with('reporter')->latest()->take(5)->get(),
                'recentBookings' => Booking::with(['user', 'facility'])->latest()->take(5)->get(),
            ];
        } else {
            $payload = [
                'stats' => [
                    'myBookings' => Booking::where('user_id', $user->id)->count(),
                    'upcomingBookings' => Booking::where('user_id', $user->id)
                        ->where('booking_status', 'approved')
                        ->where('booking_date', '>=', now()->toDateString())
                        ->count(),
                ],
                'recentBookings' => Booking::with(['user', 'facility'])->where('user_id', $user->id)->latest()->take(5)->get(),
            ];
        }

        return response()->json([
            'isAdmin' => $isAdmin,
            'greeting' => $this->greeting(),
            ...$payload,
        ]);
    }

    /**
     * Generate a time-based greeting.
     */
    private function greeting(): string
    {
        return match (true) {
            (int) now()->format('H') < 12 => 'Good morning',
            (int) now()->format('H') < 17 => 'Good afternoon',
            default => 'Good evening',
        };
    }
}
