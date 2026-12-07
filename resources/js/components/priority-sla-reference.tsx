import { Clock3 } from 'lucide-react';

export type SlaReference = {
    response_hours: number;
    work_start_hour: number;
    work_end_hour: number;
    working_days: number[];
    resolution_hours: {
        urgent: number;
        high: number;
        medium: number;
        low: number;
    };
    replacement_threshold_days: number;
};

const DAY_NAMES: Record<number, string> = {
    1: 'Mon',
    2: 'Tue',
    3: 'Wed',
    4: 'Thu',
    5: 'Fri',
    6: 'Sat',
    7: 'Sun',
};

function formatHour(hour: number): string {
    const normalized = ((hour % 24) + 24) % 24;
    const suffix = normalized >= 12 ? 'PM' : 'AM';
    const hour12 = normalized % 12 === 0 ? 12 : normalized % 12;

    return `${hour12}:00 ${suffix}`;
}

function formatWorkingDays(days: number[]): string {
    if (days.length === 0) {
        return 'Mon-Fri';
    }

    const sorted = [...days].sort((a, b) => a - b);
    const isContiguous = sorted.every(
        (day, index) => index === 0 || day === sorted[index - 1] + 1,
    );

    if (isContiguous && sorted.length >= 2) {
        return `${DAY_NAMES[sorted[0]]}-${DAY_NAMES[sorted[sorted.length - 1]]}`;
    }

    return sorted.map((day) => DAY_NAMES[day] ?? String(day)).join(', ');
}

export function PrioritySlaReference({
    slaReference,
    showClassificationRules = false,
}: {
    slaReference?: SlaReference;
    showClassificationRules?: boolean;
}) {
    const ref: SlaReference = slaReference ?? {
        response_hours: 24,
        work_start_hour: 8,
        work_end_hour: 17,
        working_days: [1, 2, 3, 4, 5],
        resolution_hours: { urgent: 24, high: 48, medium: 72, low: 120 },
        replacement_threshold_days: 5,
    };

    const scheduleLabel = `${formatWorkingDays(ref.working_days)}, ${formatHour(ref.work_start_hour)}-${formatHour(ref.work_end_hour)}`;

    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:px-5">
            <div className="flex items-start gap-3">
                <div className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-ustp-navy/5 text-ustp-navy">
                    <Clock3 className="size-4" />
                </div>
                <div className="min-w-0 flex-1 space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-xs font-semibold text-ustp-navy">
                            Priority &amp; SLA Reference
                        </p>
                        <span className="text-[11px] text-slate-500">
                            Initial response: {ref.response_hours} working hrs (
                            {scheduleLabel})
                        </span>
                    </div>

                    <div className="flex flex-wrap gap-1.5 text-[11px]">
                        <span className="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 font-medium text-slate-600">
                            Low: {ref.resolution_hours.low}h
                        </span>
                        <span className="rounded-md border border-blue-200 bg-blue-50 px-2 py-0.5 font-medium text-blue-700">
                            Medium: {ref.resolution_hours.medium}h
                        </span>
                        <span className="rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 font-medium text-amber-700">
                            High: {ref.resolution_hours.high}h
                        </span>
                        <span className="rounded-md border border-red-200 bg-red-50 px-2 py-0.5 font-medium text-red-700">
                            Urgent: {ref.resolution_hours.urgent}h
                        </span>
                        <span className="rounded-md border border-slate-200 bg-white px-2 py-0.5 text-slate-500">
                            Temp. replacement after &gt;
                            {ref.replacement_threshold_days} days
                        </span>
                    </div>

                    {showClassificationRules && (
                        <p className="text-[11px] leading-5 text-slate-500">
                            Auto-classification: <strong>High</strong> for
                            viruses, department-wide outages, or non-operational
                            hardware; <strong>Medium</strong> for intermittent
                            or slow issues and general faults;{' '}
                            <strong>Low</strong> for routine E-mail/Microsoft
                            365 requests, standard software installs, and minor
                            inquiries. The ICT Administrator can adjust priority
                            or set <strong>Urgent</strong> upon review.
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
}
