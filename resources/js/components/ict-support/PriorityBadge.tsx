import { Badge } from '@/components/ui/badge';

type Props = {
    priority: string | null | undefined;
    prefix?: string;
    className?: string;
};

const priorityClasses: Record<string, string> = {
    urgent: 'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-500/40 dark:bg-rose-950/60 dark:text-rose-300',
    high: 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-500/40 dark:bg-amber-950/60 dark:text-amber-300',
    medium: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/40 dark:bg-sky-950/60 dark:text-sky-300',
    low: 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300',
};

export function PriorityBadge({ priority, prefix, className }: Props) {
    if (!priority) {
        return (
            <Badge
                variant="outline"
                className={`rounded-full border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-medium text-slate-500 ${className ?? ''}`}
            >
                {prefix ? `${prefix}: ` : ''}Pending Eval
            </Badge>
        );
    }

    const normalized = priority.toLowerCase();
    const label = normalized.charAt(0).toUpperCase() + normalized.slice(1);
    const style =
        priorityClasses[normalized] ??
        'border-slate-200 bg-slate-50 text-slate-700';

    return (
        <Badge
            variant="outline"
            className={`rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${style} ${className ?? ''}`}
        >
            {prefix ? `${prefix}: ` : ''}
            {label}
        </Badge>
    );
}
