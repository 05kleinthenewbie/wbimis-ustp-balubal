import { Package, Plus, Search, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { InventoryAssetOption } from '@/types';

export type SelectedInventoryItem = {
    inventory_item_id: number;
    reported_issue: string;
};

type Props = {
    inventoryItems: InventoryAssetOption[];
    value: SelectedInventoryItem[];
    onChange: (next: SelectedInventoryItem[]) => void;
};

export function InventoryAssetPicker({
    inventoryItems,
    value,
    onChange,
}: Props) {
    const [query, setQuery] = useState('');

    const selectedIds = useMemo(
        () => new Set(value.map((entry) => entry.inventory_item_id)),
        [value],
    );

    const itemMap = useMemo(() => {
        const map = new Map<number, InventoryAssetOption>();

        for (const item of inventoryItems) {
            map.set(item.id, item);
        }

        return map;
    }, [inventoryItems]);

    const suggestions = useMemo(() => {
        const trimmed = query.trim().toLowerCase();
        const available = inventoryItems.filter(
            (item) => !selectedIds.has(item.id),
        );

        if (!trimmed) {
            return available.slice(0, 6);
        }

        return available
            .filter(
                (item) =>
                    item.item_name.toLowerCase().includes(trimmed) ||
                    item.property_no.toLowerCase().includes(trimmed) ||
                    (item.serial_no?.toLowerCase().includes(trimmed) ?? false) ||
                    (item.brand?.toLowerCase().includes(trimmed) ?? false) ||
                    (item.model?.toLowerCase().includes(trimmed) ?? false),
            )
            .slice(0, 8);
    }, [inventoryItems, query, selectedIds]);

    function addItem(itemId: number) {
        if (selectedIds.has(itemId)) {
            return;
        }

        onChange([...value, { inventory_item_id: itemId, reported_issue: '' }]);
        setQuery('');
    }

    function removeItem(itemId: number) {
        onChange(value.filter((entry) => entry.inventory_item_id !== itemId));
    }

    function updateIssue(itemId: number, issue: string) {
        onChange(
            value.map((entry) =>
                entry.inventory_item_id === itemId
                    ? { ...entry, reported_issue: issue }
                    : entry,
            ),
        );
    }

    return (
        <div className="space-y-4">
            <div className="relative">
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                <Input
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Search inventory by asset name, property no., brand, or serial no..."
                    aria-label="Search affected ICT equipment"
                    className="border-slate-300 bg-white pl-9 text-slate-800 placeholder:text-slate-400 focus-visible:border-ustp-gold/40 focus-visible:ring-1 focus-visible:ring-ustp-gold/20"
                />
            </div>

            {suggestions.length > 0 && (
                <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-2">
                    <p className="px-2 pb-1.5 text-[11px] font-medium text-slate-500">
                        Available Active Inventory Equipment (Click to link)
                    </p>
                    <div className="grid gap-1.5 sm:grid-cols-2">
                        {suggestions.map((item) => (
                            <button
                                key={item.id}
                                type="button"
                                onClick={() => addItem(item.id)}
                                className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-left text-xs transition-colors hover:border-ustp-navy/40 hover:bg-ustp-navy/5"
                            >
                                <div className="min-w-0">
                                    <p className="truncate font-semibold text-slate-800">
                                        {item.item_name}
                                    </p>
                                    <p className="truncate text-[11px] text-slate-500">
                                        {item.property_no}
                                        {item.serial_no
                                            ? ` | SN: ${item.serial_no}`
                                            : ''}
                                    </p>
                                </div>
                                <Plus className="size-4 shrink-0 text-ustp-navy" />
                            </button>
                        ))}
                    </div>
                </div>
            )}

            {inventoryItems.length === 0 && (
                <p className="rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-500">
                    No active inventory equipment records are available for selection. Describe affected equipment in the problem description instead.
                </p>
            )}

            {value.length > 0 && (
                <div className="space-y-2.5">
                    <p className="text-xs font-semibold text-slate-700">
                        Selected Affected Equipment ({value.length})
                    </p>
                    {value.map((entry) => {
                        const item = itemMap.get(entry.inventory_item_id);

                        return (
                            <div
                                key={entry.inventory_item_id}
                                className="flex flex-col gap-2.5 rounded-xl border border-slate-200 bg-white p-3 sm:flex-row sm:items-center"
                            >
                                <div className="flex min-w-0 flex-1 items-start gap-2.5">
                                    <div className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-ustp-navy/5 text-ustp-navy">
                                        <Package className="size-4" />
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="text-xs font-semibold text-slate-800">
                                                {item?.item_name ??
                                                    `Inventory #${entry.inventory_item_id}`}
                                            </p>
                                            {item && (
                                                <Badge
                                                    variant="outline"
                                                    className="border-slate-200 bg-slate-50 text-[10px] text-slate-600"
                                                >
                                                    {item.property_no}
                                                </Badge>
                                            )}
                                            {item && (
                                                <Badge
                                                    variant="outline"
                                                    className="border-slate-200 bg-slate-50 text-[10px] capitalize text-slate-600"
                                                >
                                                    {item.condition.replace(
                                                        '_',
                                                        ' ',
                                                    )}
                                                </Badge>
                                            )}
                                        </div>
                                        <Input
                                            type="text"
                                            value={entry.reported_issue}
                                            onChange={(event) =>
                                                updateIssue(
                                                    entry.inventory_item_id,
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Optional equipment-specific issue note (e.g., No power / Paper jam)"
                                            className="mt-2 h-8 border-slate-200 text-xs"
                                        />
                                    </div>
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        removeItem(entry.inventory_item_id)
                                    }
                                    aria-label={`Remove ${item?.item_name ?? 'item'}`}
                                    className="self-end text-rose-600 hover:bg-rose-50 hover:text-rose-700 sm:self-center"
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
