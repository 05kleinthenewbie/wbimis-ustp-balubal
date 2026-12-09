import { CheckCircle2, XCircle } from 'lucide-react';

type Props = {
    status: string;
    requiresRepairReport?: boolean;
};

type StepDef = {
    key: string;
    note: string;
    title: string;
};

function resolveActiveStep(status: string, requiresRepairReport: boolean): number {
    switch (status) {
        case 'incoming':
        case 'needs_info':
            return 0;
        case 'evaluated':
            return 1;
        case 'assigned':
        case 'in_progress':
        case 'reopened':
            return 2;
        case 'completed':
        case 'pending_verification':
            return 3;
        case 'verified':
            return requiresRepairReport ? 4 : 4;
        case 'report_pending':
        case 'repair_approved':
            return 4;
        case 'closed':
            return requiresRepairReport ? 5 : 4;
        default:
            return 0;
    }
}

export function WorkflowStepper({ status, requiresRepairReport = false }: Props) {
    if (status === 'rejected') {
        return (
            <div className="flex items-center gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-rose-800 dark:border-rose-500/30 dark:bg-rose-950/40 dark:text-rose-200">
                <XCircle className="size-5 shrink-0" />
                <div>
                    <p className="text-sm font-semibold">Request Rejected</p>
                    <p className="text-xs opacity-85">
                        This job request was closed prior to dispatch under DPM Note 1/Note 2 review.
                    </p>
                </div>
            </div>
        );
    }

    const steps: StepDef[] = [
        { key: 'intake', note: 'Note 1', title: 'Request Received' },
        { key: 'evaluate', note: 'Note 2', title: 'Priority Evaluated' },
        { key: 'service', note: 'Note 3', title: 'Dispatched & Serviced' },
        { key: 'verify', note: 'Note 3.2 / 4', title: 'Requester Verified' },
        ...(requiresRepairReport
            ? [{ key: 'repair', note: 'Note 4.3', title: 'Repair Report & Closure' }]
            : [{ key: 'close', note: 'Note 4.4', title: 'Closed' }]),
    ];

    const currentStep = resolveActiveStep(status, requiresRepairReport);
    const isCompletedAll = status === 'closed';

    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                {steps.map((step, index) => {
                    const done = isCompletedAll || index < currentStep;
                    const active = !isCompletedAll && index === currentStep;

                    return (
                        <div
                            key={step.key}
                            className={`flex items-start gap-2.5 rounded-xl border px-3 py-2.5 transition-colors ${
                                done
                                    ? 'border-emerald-200 bg-emerald-50/60 text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-950/30 dark:text-emerald-200'
                                    : active
                                      ? 'border-ustp-navy/40 bg-ustp-navy/5 text-ustp-navy ring-1 ring-ustp-navy/20'
                                      : 'border-slate-200 bg-slate-50/70 text-slate-400'
                            }`}
                        >
                            <div
                                className={`mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ${
                                    done
                                        ? 'bg-emerald-600 text-white'
                                        : active
                                          ? 'bg-ustp-navy text-ustp-gold'
                                          : 'bg-slate-200 text-slate-600'
                                }`}
                            >
                                {done ? (
                                    <CheckCircle2 className="size-3.5" />
                                ) : (
                                    index + 1
                                )}
                            </div>
                            <div className="min-w-0">
                                <p className="text-[10px] font-semibold tracking-wider uppercase opacity-75">
                                    {step.note}
                                </p>
                                <p className="truncate text-xs font-semibold">
                                    {step.title}
                                </p>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
