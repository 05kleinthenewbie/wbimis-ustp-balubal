<?php

namespace App\Services;

use App\Models\JobOrder;
use App\Models\ServiceRequest;
use App\Models\SystemSetting;

class PrioritizationService
{
    /**
     * Priority weight used for queue ordering (1 = highest).
     */
    public static function priorityRankExpression(string $column = 'priority_level'): string
    {
        return "CASE COALESCE({$column}, 'medium') WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 WHEN 'low' THEN 4 ELSE 5 END";
    }

    /**
     * Determine priority based on DPM-USTP-ICT-001 NOTE 2 rules and admin settings.
     *
     * Rules:
     * 1. Computer viruses / malware = high
     * 2. Department-wide or multi-user outages = high
     * 3. Non-operational equipment = high
     * 4. Intermittent or degraded-performance issues = medium
     * 5. Routine single-user E-mail / Microsoft 365 requests, standard non-outage software/driver installs, or minor inquiries = low
     * 6. Unclassified faults default to medium
     */
    public static function determinePriority(ServiceRequest $request): string
    {
        $request->loadMissing('requestServices.serviceType.category');

        $description = strtolower((string) $request->problem_description);
        $serviceNames = $request->requestServices
            ->pluck('serviceType.service_name')
            ->filter()
            ->map(fn ($name) => strtolower((string) $name))
            ->values()
            ->all();

        $virusKeywords = SystemSetting::getKeywords('priority.high_virus_keywords');
        if ($virusKeywords === []) {
            $virusKeywords = ['virus', 'malware', 'ransomware', 'trojan', 'infected', 'infection'];
        }
        foreach ($virusKeywords as $keyword) {
            if (str_contains($description, $keyword) || in_array($keyword, $serviceNames, true)) {
                return 'high';
            }
        }

        $impactPatterns = [
            '/\b(entire|whole|all)\s+(department|office|unit|laboratory|lab|computers|users)\b/',
            '/\b(multiple|many|several)\s+(users|computers|devices|staff|students)\b/',
            '/\b(department[- ]wide|office[- ]wide|campus[- ]wide)\b/',
            '/\b(affecting|affects)\s+(the\s+)?(entire|whole|multiple)\b/',
        ];
        foreach ($impactPatterns as $pattern) {
            if (preg_match($pattern, $description) === 1) {
                return 'high';
            }
        }

        $nonOperationalKeywords = SystemSetting::getKeywords('priority.high_non_operational_keywords');
        if ($nonOperationalKeywords === []) {
            $nonOperationalKeywords = ['not working', 'dead', 'broken', "won't turn on", 'will not turn on', 'no power', 'black screen', 'blue screen'];
        }
        foreach ($nonOperationalKeywords as $keyword) {
            if (str_contains($description, $keyword)) {
                return 'high';
            }
        }

        $intermittentKeywords = SystemSetting::getKeywords('priority.medium_intermittent_keywords');
        if ($intermittentKeywords === []) {
            $intermittentKeywords = ['intermittent', 'sometimes', 'occasional', 'slow', 'freezing', 'lagging'];
        }
        foreach ($intermittentKeywords as $keyword) {
            if (str_contains($description, $keyword)) {
                return 'medium';
            }
        }

        if (self::matchesLowPriorityRules($request, $description, $serviceNames)) {
            return 'low';
        }

        return 'medium';
    }

    /**
     * Evaluate whether the request qualifies as routine Low priority.
     *
     * @param  list<string>  $serviceNames
     */
    private static function matchesLowPriorityRules(ServiceRequest $request, string $description, array $serviceNames): bool
    {
        $disruptionKeywords = [
            'outage',
            'offline',
            'down',
            'crash',
            'crashing',
            'locked out',
            'hacked',
            'compromised',
            'corrupted',
            'cannot access',
            'unable to access',
            'cannot sign in',
            "can't sign in",
            'unable to login',
            'unable to log in',
            'cannot log in',
            'bouncing',
            'error',
            'failed',
            'failing',
            'urgent',
        ];
        foreach ($disruptionKeywords as $keyword) {
            if (str_contains($description, $keyword)) {
                return false;
            }
        }

        $lowKeywords = SystemSetting::getKeywords('priority.low_routine_keywords');
        if ($lowKeywords === []) {
            $lowKeywords = ['password reset', 'new account', 'email setup', 'access request', 'signature', 'license', 'inquiry', 'orientation', 'assistance', 'profile update'];
        }
        foreach ($lowKeywords as $keyword) {
            if (str_contains($description, $keyword)) {
                return true;
            }
        }

        if ($serviceNames !== [] && collect($serviceNames)->every(fn (string $name) => in_array($name, ['e-mail', 'microsoft 365'], true))) {
            return true;
        }

        $services = $request->requestServices;
        if ($services->isNotEmpty() && $services->every(function ($line): bool {
            $category = strtolower((string) $line->serviceType?->category?->category_name);
            $action = strtolower((string) $line->action_type);

            return $category === 'software services' && in_array($action, ['installation', 'update'], true);
        })) {
            return true;
        }

        return false;
    }

    /**
     * Check if replacement should be provided (> configurable days threshold, default 5).
     */
    public static function shouldProvideReplacement(JobOrder $jobOrder): bool
    {
        if ($jobOrder->date_assigned === null) {
            return false;
        }

        $thresholdDays = max(1, SystemSetting::getInt('sla.replacement_threshold_days', 5));
        $daysSinceAssignment = $jobOrder->date_assigned->diffInDays(now());

        return $daysSinceAssignment > $thresholdDays && ! $jobOrder->replacement_provided;
    }

    /**
     * Propagate priority from service request to job order.
     */
    public static function propagatePriority(JobOrder $jobOrder): void
    {
        if ($jobOrder->priority_level === null && $jobOrder->serviceRequest->priority_level !== null) {
            $jobOrder->update(['priority_level' => $jobOrder->serviceRequest->priority_level]);
        }
    }
}
