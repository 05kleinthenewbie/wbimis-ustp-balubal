import { useForm } from '@inertiajs/react';
import { FileUp, Send, Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import FormErrorSummary from '@/components/form-error-summary';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatFileSize, formatStatusLabel } from '@/lib/ict-support';

export type TechnicalReportItemChoice = {
    inventory_item_id: number;
    property_no: string | null;
    item_name: string | null;
    condition: string | null;
};

type Props = {
    jobRequestId: number;
    formNumber: string;
    items: TechnicalReportItemChoice[];
    repairOutcomes: string[];
    previousReportId?: number | null;
    defaultValues?: {
        inventory_item_id?: number | null;
        service_dates?: string | null;
        diagnostic_summary?: string | null;
        work_performed?: string | null;
        parts_used?: string | null;
        equipment_condition?: string | null;
        recommendation?: string | null;
        repair_outcome?: string | null;
    };
    onSuccess?: () => void;
    onCancel?: () => void;
};

const NONE_VALUE = '__none__';

export function TechnicalReportForm({
    jobRequestId,
    formNumber,
    items,
    repairOutcomes,
    previousReportId = null,
    defaultValues,
    onSuccess,
    onCancel,
}: Props) {
    const { data, setData, post, processing, errors, transform } = useForm({
        inventory_item_id: defaultValues?.inventory_item_id
            ? String(defaultValues.inventory_item_id)
            : items[0]
              ? String(items[0].inventory_item_id)
              : '',
        service_dates: defaultValues?.service_dates ?? '',
        diagnostic_summary: defaultValues?.diagnostic_summary ?? '',
        work_performed: defaultValues?.work_performed ?? '',
        parts_used: defaultValues?.parts_used ?? '',
        equipment_condition: defaultValues?.equipment_condition ?? '',
        recommendation: defaultValues?.recommendation ?? '',
        repair_outcome: defaultValues?.repair_outcome ?? repairOutcomes[0] ?? 'repaired',
        previous_report_id: previousReportId ? String(previousReportId) : '',
        attachments: [] as File[],
    });

    function handleAttachmentChange(files: FileList | null) {
        if (!files || files.length === 0) {
            return;
        }

        const next = [...data.attachments, ...Array.from(files)].slice(0, 5);
        setData('attachments', next);
    }

    function removeAttachment(index: number) {
        setData(
            'attachments',
            data.attachments.filter((_, idx) => idx !== index),
        );
    }

    function handleSubmit(event: React.FormEvent) {
        event.preventDefault();

        transform((formData) => ({
            ...formData,
            inventory_item_id: formData.inventory_item_id
                ? Number(formData.inventory_item_id)
                : null,
            previous_report_id: formData.previous_report_id
                ? Number(formData.previous_report_id)
                : null,
            equipment_condition: formData.equipment_condition || null,
        }));

        post(`/ict-support/requests/${jobRequestId}/technical-reports`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`Technical Report submitted for ${formNumber}.`);
                onSuccess?.();
            },
            onError: () => {
                toast.error('Please review the highlighted Technical Report fields.');
            },
        });
    }

    return (
        <form onSubmit={handleSubmit} className="space-y-4">
            <FormErrorSummary
                errors={errors as Record<string, string | undefined>}
                labels={{
                    diagnostic_summary: 'Diagnosis Summary',
                    recommendation: 'Recommendation',
                    repair_outcome: 'Service / Repair Result',
                }}
            />

            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <Label
                        htmlFor="tr_inventory_item_id"
                        className="text-xs font-medium text-slate-700"
                    >
                        Linked Inventory Equipment
                    </Label>
                    <Select
                        value={data.inventory_item_id || NONE_VALUE}
                        onValueChange={(val) =>
                            setData(
                                'inventory_item_id',
                                val === NONE_VALUE ? '' : val,
                            )
                        }
                    >
                        <SelectTrigger
                            id="tr_inventory_item_id"
                            className="mt-1.5 border-slate-300 text-xs"
                        >
                            <SelectValue placeholder="Optional equipment unit" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NONE_VALUE}>
                                None / General Repair
                            </SelectItem>
                            {items.map((item) => (
                                <SelectItem
                                    key={item.inventory_item_id}
                                    value={String(item.inventory_item_id)}
                                >
                                    {item.item_name ?? 'Item'} (
                                    {item.property_no ??
                                        item.inventory_item_id}
                                    )
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError
                        message={errors.inventory_item_id}
                        className="mt-1"
                    />
                </div>

                <div>
                    <Label
                        htmlFor="tr_service_dates"
                        className="text-xs font-medium text-slate-700"
                    >
                        Service Dates
                    </Label>
                    <Input
                        id="tr_service_dates"
                        value={data.service_dates}
                        onChange={(e) =>
                            setData('service_dates', e.target.value)
                        }
                        placeholder="e.g. Dec 8 - Dec 9, 2026"
                        className="mt-1.5 border-slate-300 text-xs"
                    />
                    <InputError
                        message={errors.service_dates}
                        className="mt-1"
                    />
                </div>

                <div>
                    <Label
                        htmlFor="tr_repair_outcome"
                        className="text-xs font-medium text-slate-700"
                    >
                        Service / Repair Result{' '}
                        <span className="text-rose-500">*</span>
                    </Label>
                    <Select
                        value={data.repair_outcome}
                        onValueChange={(val) => setData('repair_outcome', val)}
                    >
                        <SelectTrigger
                            id="tr_repair_outcome"
                            className="mt-1.5 border-slate-300 text-xs"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {repairOutcomes.map((outcome) => (
                                <SelectItem key={outcome} value={outcome}>
                                    {formatStatusLabel(outcome)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError
                        message={errors.repair_outcome}
                        className="mt-1"
                    />
                </div>

                <div>
                    <Label
                        htmlFor="tr_equipment_condition"
                        className="text-xs font-medium text-slate-700"
                    >
                        Equipment Condition
                    </Label>
                    <Select
                        value={data.equipment_condition || NONE_VALUE}
                        onValueChange={(val) =>
                            setData(
                                'equipment_condition',
                                val === NONE_VALUE ? '' : val,
                            )
                        }
                    >
                        <SelectTrigger
                            id="tr_equipment_condition"
                            className="mt-1.5 border-slate-300 text-xs"
                        >
                            <SelectValue placeholder="Select condition" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NONE_VALUE}>
                                Not Specified
                            </SelectItem>
                            <SelectItem value="working">Working</SelectItem>
                            <SelectItem value="under_repair">
                                Under Repair
                            </SelectItem>
                            <SelectItem value="defective">Defective</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError
                        message={errors.equipment_condition}
                        className="mt-1"
                    />
                </div>
            </div>

            <div>
                <Label
                    htmlFor="tr_diagnostic_summary"
                    className="text-xs font-medium text-slate-700"
                >
                    Problem Diagnosis Summary{' '}
                    <span className="text-rose-500">*</span>
                </Label>
                <Textarea
                    id="tr_diagnostic_summary"
                    rows={3}
                    value={data.diagnostic_summary}
                    onChange={(e) =>
                        setData('diagnostic_summary', e.target.value)
                    }
                    placeholder="Root cause, hardware fault diagnosis, and test results..."
                    className="mt-1.5 border-slate-300 text-xs"
                />
                <InputError
                    message={errors.diagnostic_summary}
                    className="mt-1"
                />
            </div>

            <div>
                <Label
                    htmlFor="tr_work_performed"
                    className="text-xs font-medium text-slate-700"
                >
                    Work Performed
                </Label>
                <Textarea
                    id="tr_work_performed"
                    rows={3}
                    value={data.work_performed}
                    onChange={(e) => setData('work_performed', e.target.value)}
                    placeholder="Detailed corrective actions and repair procedures performed..."
                    className="mt-1.5 border-slate-300 text-xs"
                />
                <InputError message={errors.work_performed} className="mt-1" />
            </div>

            <div>
                <Label
                    htmlFor="tr_parts_used"
                    className="text-xs font-medium text-slate-700"
                >
                    Parts or Materials Used (Descriptive)
                </Label>
                <Input
                    id="tr_parts_used"
                    value={data.parts_used}
                    onChange={(e) => setData('parts_used', e.target.value)}
                    placeholder="e.g. Thermal paste, CMOS CR2032 battery, replacement PSU cable"
                    className="mt-1.5 border-slate-300 text-xs"
                />
                <InputError message={errors.parts_used} className="mt-1" />
            </div>

            <div>
                <Label
                    htmlFor="tr_recommendation"
                    className="text-xs font-medium text-slate-700"
                >
                    Recommendation for ICT Director / Coordinator{' '}
                    <span className="text-rose-500">*</span>
                </Label>
                <Textarea
                    id="tr_recommendation"
                    rows={3}
                    value={data.recommendation}
                    onChange={(e) => setData('recommendation', e.target.value)}
                    placeholder="Recommended action for approval (e.g. approve completed repair, procure replacement parts, or mark for disposal)..."
                    className="mt-1.5 border-slate-300 text-xs"
                />
                <InputError message={errors.recommendation} className="mt-1" />
            </div>

            <div>
                <Label
                    htmlFor="tr_attachments"
                    className="flex items-center gap-1.5 text-xs font-medium text-slate-700"
                >
                    <FileUp className="size-3.5 text-ustp-navy" />
                    Supporting Report Attachments (Optional)
                </Label>
                <Input
                    id="tr_attachments"
                    type="file"
                    multiple
                    accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt,.log"
                    onChange={(e) => {
                        handleAttachmentChange(e.target.files);
                        e.target.value = '';
                    }}
                    className="mt-1.5 border-slate-300 text-xs"
                />
                <InputError message={errors.attachments} className="mt-1" />
                {data.attachments.length > 0 && (
                    <ul className="mt-2 space-y-1.5">
                        {data.attachments.map((file, idx) => (
                            <li
                                key={`${file.name}-${idx}`}
                                className="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs"
                            >
                                <span className="truncate">
                                    {file.name} ({formatFileSize(file.size)})
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => removeAttachment(idx)}
                                    className="h-6 px-2 text-rose-600"
                                >
                                    <Trash2 className="size-3.5" />
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <div className="flex flex-wrap justify-end gap-2 pt-2">
                {onCancel && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onCancel}
                        className="border-slate-200 text-xs"
                    >
                        Cancel
                    </Button>
                )}
                <Button
                    type="submit"
                    disabled={processing}
                    className="h-9 bg-ustp-gold px-4 text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                >
                    {processing ? (
                        <>
                            <Spinner className="mr-1.5 size-3.5" />
                            Submitting Report...
                        </>
                    ) : (
                        <>
                            <Send className="mr-1.5 size-3.5" />
                            {previousReportId
                                ? 'Submit New Report Revision'
                                : 'Submit Technical Report'}
                        </>
                    )}
                </Button>
            </div>
        </form>
    );
}
