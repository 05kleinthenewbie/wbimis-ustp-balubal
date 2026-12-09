import { Badge } from '@/components/ui/badge';
import { formatStatusLabel } from '@/lib/ict-support';

type Props = {
    status: string;
    className?: string;
};

const statusClasses: Record<string, string> = {
    incoming:
        'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/30 dark:bg-amber-950/50 dark:text-amber-300',
    needs_info:
        'border-orange-200 bg-orange-50 text-orange-800 dark:border-orange-500/30 dark:bg-orange-950/50 dark:text-orange-300',
    evaluated:
        'border-indigo-200 bg-indigo-50 text-indigo-800 dark:border-indigo-500/30 dark:bg-indigo-950/50 dark:text-indigo-300',
    assigned:
        'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-500/30 dark:bg-sky-950/50 dark:text-sky-300',
    in_progress:
        'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-500/30 dark:bg-blue-950/50 dark:text-blue-300',
    completed:
        'border-teal-200 bg-teal-50 text-teal-800 dark:border-teal-500/30 dark:bg-teal-950/50 dark:text-teal-300',
    pending_verification:
        'border-purple-200 bg-purple-50 text-purple-800 dark:border-purple-500/30 dark:bg-purple-950/50 dark:text-purple-300',
    reopened:
        'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/30 dark:bg-rose-950/50 dark:text-rose-300',
    verified:
        'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-950/50 dark:text-emerald-300',
    report_pending:
        'border-yellow-300 bg-yellow-50 text-yellow-800 dark:border-yellow-500/30 dark:bg-yellow-950/50 dark:text-yellow-300',
    repair_approved:
        'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-950/50 dark:text-emerald-300',
    closed:
        'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300',
    rejected:
        'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-500/30 dark:bg-rose-950/50 dark:text-rose-300',
};

const statusDotClasses: Record<string, string> = {
    incoming: 'bg-amber-500',
    needs_info: 'bg-orange-500',
    evaluated: 'bg-indigo-500',
    assigned: 'bg-sky-500',
    in_progress: 'bg-blue-500',
    completed: 'bg-teal-500',
    pending_verification: 'bg-purple-500',
    reopened: 'bg-rose-500',
    verified: 'bg-emerald-500',
    report_pending: 'bg-yellow-500',
    repair_approved: 'bg-emerald-600',
    closed: 'bg-slate-500',
    rejected: 'bg-rose-600',
};

export function WorkflowStatusBadge({ status, className }: Props) {
    const style =
        statusClasses[status] ??
        'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300';
    const dot = statusDotClasses[status] ?? 'bg-slate-400';

    return (
        <Badge
            variant="outline"
            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${style} ${className ?? ''}`}
        >
            <span className={`size-1.5 rounded-full ${dot}`} />
            {formatStatusLabel(status)}
        </Badge>
    );
}
