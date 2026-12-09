import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { PaginatedResponse } from '@/types';

type Props<T> = {
    paginator: PaginatedResponse<T>;
    itemLabel?: string;
};

export function PaginationBar<T>({
    paginator,
    itemLabel = 'requests',
}: Props<T>) {
    if (paginator.last_page <= 1 && paginator.total === 0) {
        return null;
    }

    function navigate(url: string | null) {
        if (!url) {
            return;
        }

        router.visit(url, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    return (
        <div className="flex flex-col items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600 shadow-sm sm:flex-row">
            <p>
                Showing{' '}
                <span className="font-semibold text-slate-800">
                    {paginator.from ?? 0}
                </span>{' '}
                to{' '}
                <span className="font-semibold text-slate-800">
                    {paginator.to ?? 0}
                </span>{' '}
                of{' '}
                <span className="font-semibold text-slate-800">
                    {paginator.total}
                </span>{' '}
                {itemLabel}
            </p>

            {paginator.last_page > 1 && (
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={!paginator.prev_page_url}
                        onClick={() => navigate(paginator.prev_page_url)}
                        className="h-8 gap-1 border-slate-200 text-xs"
                    >
                        <ChevronLeft className="size-3.5" />
                        Previous
                    </Button>
                    <span className="px-2 font-medium text-slate-700">
                        Page {paginator.current_page} of {paginator.last_page}
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={!paginator.next_page_url}
                        onClick={() => navigate(paginator.next_page_url)}
                        className="h-8 gap-1 border-slate-200 text-xs"
                    >
                        Next
                        <ChevronRight className="size-3.5" />
                    </Button>
                </div>
            )}
        </div>
    );
}
