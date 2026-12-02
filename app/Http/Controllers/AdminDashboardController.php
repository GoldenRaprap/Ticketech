<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\User;
use App\Services\SystemOperationsHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function __invoke(SystemOperationsHealth $operationsHealth): View
    {
        $openStatuses = ['New', 'Assigned', 'In Progress', 'Waiting for User', 'On Hold'];

        return view('admin.dashboard', [
            'ticketCount' => Ticket::query()->count(),
            'openTicketCount' => Ticket::query()->whereIn('status', $openStatuses)->count(),
            'staffCount' => User::query()->where('role', 'staff')->where('employment_status', 'active')->count(),
            'requesterCount' => Ticket::query()
                ->whereNotNull('requester_email')
                ->whereRaw("TRIM(requester_email) <> ''")
                ->distinct()
                ->count(DB::raw('LOWER(TRIM(requester_email))')),
            'operationsHealth' => $operationsHealth->snapshot(),
        ]);
    }
}
