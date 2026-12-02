<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Department;
use App\Services\AuditActivityLogger;
use App\Services\SlaSettings;
use App\Services\TicketCategoryRecommendations;
use App\Services\TicketNewCategoryRecommendations;
use App\Services\TicketPriorityClassifier;
use App\Services\TicketPriorityRecommendations;
use App\Services\TicketResolutionSla;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminSlaSettingsController extends Controller
{
    public function index(
        SlaSettings $slaSettings,
        TicketPriorityClassifier $priorityClassifier,
        TicketPriorityRecommendations $priorityRecommendations,
        TicketCategoryRecommendations $categoryRecommendations,
        TicketNewCategoryRecommendations $newCategoryRecommendations,
    ): View {
        $priorityKeywords = $priorityClassifier->keywords();

        return view('staff.sla-settings', [
            'targets' => $slaSettings->targets(),
            'rescuePolicy' => $slaSettings->rescuePolicy(),
            'priorityKeywords' => $priorityKeywords,
            'priorityRecommendations' => $priorityRecommendations->recommendations($priorityKeywords),
            'categoryRecommendations' => $categoryRecommendations->recommendations(),
            'newCategorySuggestions' => $newCategoryRecommendations->suggestions(),
            'departments' => Department::query()->orderByDesc('is_active')->orderBy('name')->get(),
            'categories' => Category::query()
                ->with('department:id,name,is_active')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function update(
        Request $request,
        SlaSettings $slaSettings,
        TicketResolutionSla $resolutionSla,
        AuditActivityLogger $auditLogger,
    ): RedirectResponse {
        $rules = [
            'targets' => ['required', 'array:urgent,high,medium,low'],
        ];

        foreach (['urgent', 'high', 'medium', 'low'] as $priority) {
            foreach (['first_response', 'resolution'] as $target) {
                $rules["targets.{$priority}.{$target}.value"] = ['required', 'integer', 'between:1,999'];
                $rules["targets.{$priority}.{$target}.unit"] = ['required', 'in:business_hour,business_day'];
            }
        }

        $validated = $request->validate($rules);
        $slaSettings->update($validated['targets']);
        $resolutionSla->refreshOpenTickets();

        $auditLogger->record(
            $request,
            'service_targets_updated',
            'Updated service level targets.',
            properties: [
                'targets' => $validated['targets'],
            ],
        );

        return to_route('admin.sla-settings')->with('status', 'Service targets updated.');
    }

    public function updateRescuePolicy(
        Request $request,
        SlaSettings $slaSettings,
        AuditActivityLogger $auditLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'minimum_risk_score' => ['required', 'integer', 'between:1,100'],
            'deadline_window_minutes' => ['required', 'integer', 'between:1,10080'],
            'staff_inactivity_minutes' => ['required', 'integer', 'between:1,10080'],
            'high_workload_ticket_count' => ['required', 'integer', 'between:1,100'],
            'escalation_minutes' => ['required', 'integer', 'between:1,10080'],
        ]);

        $policy = array_map('intval', $validated);
        $slaSettings->updateRescuePolicy($policy);
        $auditLogger->record(
            $request,
            'sla_rescue_policy_updated',
            'Updated SLA rescue and escalation rules.',
            properties: ['rescue_policy' => $policy],
        );

        return to_route('admin.sla-settings')->with('status', 'SLA rescue policy updated.');
    }

    public function updatePriorityKeywords(
        Request $request,
        TicketPriorityClassifier $priorityClassifier,
        AuditActivityLogger $auditLogger,
    ): RedirectResponse {
        $rules = [
            'priority_keywords' => ['required', 'array:urgent,high,medium,low'],
        ];

        foreach (['urgent', 'high', 'medium', 'low'] as $priority) {
            $rules["priority_keywords.{$priority}"] = ['present', 'nullable', 'string', 'max:2000'];
        }

        $validated = $request->validate($rules);
        $priorityClassifier->update($validated['priority_keywords']);

        $auditLogger->record(
            $request,
            'ticket_priority_rules_updated',
            'Updated automatic ticket priority keyword rules.',
            properties: ['priority_keywords' => $validated['priority_keywords']],
        );

        return to_route('admin.sla-settings')->with('status', 'Priority keyword rules updated.');
    }
}
