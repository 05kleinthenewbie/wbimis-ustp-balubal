import { useForm } from '@inertiajs/react';
import { Calendar, Clock, FileText, Plus, Save, Shield, X } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import FormErrorSummary from '@/components/form-error-summary';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type IctSupportSettingsPayload = {
    dpm: {
        doc_code: string;
        revision_no: string;
        effective_date: string;
        form_number_prefix: string;
    };
    sla: {
        response_hours: number;
        work_start_hour: number;
        work_end_hour: number;
        working_days: number[];
        holidays: string[];
        resolution_hours: {
            urgent: number;
            high: number;
            medium: number;
            low: number;
        };
        replacement_threshold_days: number;
    };
    priority: {
        high_virus_keywords: string;
        high_non_operational_keywords: string;
        medium_intermittent_keywords: string;
        low_routine_keywords: string;
    };
    campusOverrides: {
        has_override: boolean;
        work_start_hour: string;
        work_end_hour: string;
        working_days: number[];
        holidays: string[];
        response_hours: string;
    } | null;
};

type Props = {
    settings: IctSupportSettingsPayload;
    activeCampus: { id: number; code: string; name: string } | null;
};

const WEEKDAYS = [
    { value: 1, label: 'Mon' },
    { value: 2, label: 'Tue' },
    { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' },
    { value: 5, label: 'Fri' },
    { value: 6, label: 'Sat' },
    { value: 7, label: 'Sun' },
];

export default function IctSupportConfigTab({ settings, activeCampus }: Props) {
    const [newHolidayDate, setNewHolidayDate] = useState('');
    const [newCampusHolidayDate, setNewCampusHolidayDate] = useState('');

    const form = useForm({
        doc_code: settings.dpm.doc_code,
        revision_no: settings.dpm.revision_no,
        effective_date: settings.dpm.effective_date,
        form_number_prefix: settings.dpm.form_number_prefix,
        response_hours: String(settings.sla.response_hours),
        work_start_hour: String(settings.sla.work_start_hour),
        work_end_hour: String(settings.sla.work_end_hour),
        working_days: settings.sla.working_days,
        holidays: settings.sla.holidays,
        resolution_hours_urgent: String(settings.sla.resolution_hours.urgent),
        resolution_hours_high: String(settings.sla.resolution_hours.high),
        resolution_hours_medium: String(settings.sla.resolution_hours.medium),
        resolution_hours_low: String(settings.sla.resolution_hours.low),
        replacement_threshold_days: String(
            settings.sla.replacement_threshold_days,
        ),
        high_virus_keywords: settings.priority.high_virus_keywords,
        high_non_operational_keywords:
            settings.priority.high_non_operational_keywords,
        medium_intermittent_keywords:
            settings.priority.medium_intermittent_keywords,
        low_routine_keywords: settings.priority.low_routine_keywords,
        campus_override_enabled:
            settings.campusOverrides?.has_override ?? false,
        campus_response_hours: settings.campusOverrides?.response_hours ?? '',
        campus_work_start_hour:
            settings.campusOverrides?.work_start_hour ?? '',
        campus_work_end_hour: settings.campusOverrides?.work_end_hour ?? '',
        campus_working_days:
            settings.campusOverrides?.working_days &&
            settings.campusOverrides.working_days.length > 0
                ? settings.campusOverrides.working_days
                : settings.sla.working_days,
        campus_holidays: settings.campusOverrides?.holidays ?? [],
    });

    function toggleDay(day: number, isCampus = false) {
        const current = isCampus
            ? form.data.campus_working_days
            : form.data.working_days;
        const next = current.includes(day)
            ? current.filter((d) => d !== day)
            : [...current, day].sort((a, b) => a - b);

        form.setData(
            isCampus ? 'campus_working_days' : 'working_days',
            next.length > 0 ? next : [day],
        );
    }

    function addHoliday(isCampus = false) {
        const value = (
            isCampus ? newCampusHolidayDate : newHolidayDate
        ).trim();

        if (!value) {
            return;
        }

        const targetField = isCampus ? 'campus_holidays' : 'holidays';
        const existing = form.data[targetField];

        if (!existing.includes(value)) {
            form.setData(targetField, [...existing, value].sort());
        }

        if (isCampus) {
            setNewCampusHolidayDate('');
        } else {
            setNewHolidayDate('');
        }
    }

    function removeHoliday(date: string, isCampus = false) {
        const targetField = isCampus ? 'campus_holidays' : 'holidays';
        form.setData(
            targetField,
            form.data[targetField].filter((d) => d !== date),
        );
    }

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put('/admin/settings/ict-support', {
                    preserveScroll: true,
                    onSuccess: () => {
                        toast.success(
                            'ICT Technical Support & SLA configuration saved.',
                        );
                    },
                });
            }}
            className="space-y-6"
        >
            <FormErrorSummary
                errors={form.errors as Record<string, string | undefined>}
            />

            {/* DPM Form Control Metadata */}
            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                <div className="mb-4 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                    <div className="flex size-8 items-center justify-center rounded-lg bg-ustp-navy/5 text-ustp-navy">
                        <FileText className="size-4" />
                    </div>
                    <div>
                        <h2 className="text-sm font-semibold text-ustp-navy">
                            Form & Document Control Metadata
                        </h2>
                        <p className="text-xs text-slate-500">
                            Printed document codes, revisions, and ticket number prefixes for job request forms.
                        </p>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <Label className="text-xs text-slate-600">
                            Document Code No.
                        </Label>
                        <Input
                            value={form.data.doc_code}
                            onChange={(e) =>
                                form.setData('doc_code', e.target.value)
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Revision No.
                        </Label>
                        <Input
                            value={form.data.revision_no}
                            onChange={(e) =>
                                form.setData('revision_no', e.target.value)
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Effective Date
                        </Label>
                        <Input
                            value={form.data.effective_date}
                            onChange={(e) =>
                                form.setData('effective_date', e.target.value)
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Request No. Prefix
                        </Label>
                        <Input
                            value={form.data.form_number_prefix}
                            onChange={(e) =>
                                form.setData(
                                    'form_number_prefix',
                                    e.target.value.toUpperCase(),
                                )
                            }
                            maxLength={10}
                            required
                            className="mt-1.5 uppercase"
                        />
                    </div>
                </div>
            </section>

            {/* Working-Hours SLA & Holiday Calendar */}
            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                <div className="mb-4 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                    <div className="flex size-8 items-center justify-center rounded-lg bg-ustp-navy/5 text-ustp-navy">
                        <Clock className="size-4" />
                    </div>
                    <div>
                        <h2 className="text-sm font-semibold text-ustp-navy">
                            Working-Hours SLA & Holiday Schedule
                        </h2>
                        <p className="text-xs text-slate-500">
                            Configure official response deadlines, working hours, priority resolution targets, and non-working holidays.
                        </p>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <Label className="text-xs text-slate-600">
                            Initial Response SLA (Hours)
                        </Label>
                        <Input
                            type="number"
                            min={1}
                            max={168}
                            value={form.data.response_hours}
                            onChange={(e) =>
                                form.setData('response_hours', e.target.value)
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Workday Start Hour (0-22)
                        </Label>
                        <Input
                            type="number"
                            min={0}
                            max={22}
                            value={form.data.work_start_hour}
                            onChange={(e) =>
                                form.setData('work_start_hour', e.target.value)
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Workday End Hour (1-24)
                        </Label>
                        <Input
                            type="number"
                            min={1}
                            max={24}
                            value={form.data.work_end_hour}
                            onChange={(e) =>
                                form.setData('work_end_hour', e.target.value)
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Temp. Replacement Threshold (Days)
                        </Label>
                        <Input
                            type="number"
                            min={1}
                            max={60}
                            value={form.data.replacement_threshold_days}
                            onChange={(e) =>
                                form.setData(
                                    'replacement_threshold_days',
                                    e.target.value,
                                )
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                </div>

                <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <Label className="text-xs text-slate-600">
                            Urgent Target (Hours)
                        </Label>
                        <Input
                            type="number"
                            min={1}
                            max={720}
                            value={form.data.resolution_hours_urgent}
                            onChange={(e) =>
                                form.setData(
                                    'resolution_hours_urgent',
                                    e.target.value,
                                )
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            High Target (Hours)
                        </Label>
                        <Input
                            type="number"
                            min={1}
                            max={720}
                            value={form.data.resolution_hours_high}
                            onChange={(e) =>
                                form.setData(
                                    'resolution_hours_high',
                                    e.target.value,
                                )
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Medium Target (Hours)
                        </Label>
                        <Input
                            type="number"
                            min={1}
                            max={720}
                            value={form.data.resolution_hours_medium}
                            onChange={(e) =>
                                form.setData(
                                    'resolution_hours_medium',
                                    e.target.value,
                                )
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Low Target (Hours)
                        </Label>
                        <Input
                            type="number"
                            min={1}
                            max={720}
                            value={form.data.resolution_hours_low}
                            onChange={(e) =>
                                form.setData(
                                    'resolution_hours_low',
                                    e.target.value,
                                )
                            }
                            required
                            className="mt-1.5"
                        />
                    </div>
                </div>

                <div className="mt-5">
                    <Label className="text-xs text-slate-600">
                        Official Working Days
                    </Label>
                    <div className="mt-2 flex flex-wrap gap-3">
                        {WEEKDAYS.map((day) => (
                            <label
                                key={day.value}
                                className="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700"
                            >
                                <Checkbox
                                    checked={form.data.working_days.includes(
                                        day.value,
                                    )}
                                    onCheckedChange={() => toggleDay(day.value)}
                                />
                                {day.label}
                            </label>
                        ))}
                    </div>
                </div>

                <div className="mt-5">
                    <Label className="text-xs text-slate-600">
                        University-Wide Non-Working Holidays
                    </Label>
                    <div className="mt-2 flex flex-wrap items-center gap-2">
                        <Input
                            type="date"
                            value={newHolidayDate}
                            onChange={(e) => setNewHolidayDate(e.target.value)}
                            className="w-44 text-xs"
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => addHoliday(false)}
                        >
                            <Plus className="mr-1 size-3.5" />
                            Add Holiday
                        </Button>
                    </div>
                    {form.data.holidays.length > 0 && (
                        <div className="mt-2.5 flex flex-wrap gap-1.5">
                            {form.data.holidays.map((date) => (
                                <Badge
                                    key={date}
                                    variant="outline"
                                    className="gap-1.5 bg-slate-50 pr-1.5 text-xs"
                                >
                                    <Calendar className="size-3 text-slate-400" />
                                    {date}
                                    <button
                                        type="button"
                                        onClick={() =>
                                            removeHoliday(date, false)
                                        }
                                        className="rounded p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700"
                                        aria-label={`Remove holiday ${date}`}
                                    >
                                        <X className="size-3" />
                                    </button>
                                </Badge>
                            ))}
                        </div>
                    )}
                </div>

                {activeCampus && (
                    <div className="mt-6 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <label className="flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-ustp-navy">
                            <Checkbox
                                checked={form.data.campus_override_enabled}
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'campus_override_enabled',
                                        checked === true,
                                    )
                                }
                            />
                            Customize working hours or local holidays specifically for{' '}
                            {activeCampus.name} Campus
                        </label>
                        {form.data.campus_override_enabled && (
                            <div className="mt-4 space-y-4">
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <Label className="text-xs text-slate-600">
                                            {activeCampus.name} Response SLA (Hours)
                                        </Label>
                                        <Input
                                            type="number"
                                            min={1}
                                            max={168}
                                            placeholder="Use default"
                                            value={
                                                form.data.campus_response_hours
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'campus_response_hours',
                                                    e.target.value,
                                                )
                                            }
                                            className="mt-1 bg-white"
                                        />
                                    </div>
                                    <div>
                                        <Label className="text-xs text-slate-600">
                                            Workday Start Hour
                                        </Label>
                                        <Input
                                            type="number"
                                            min={0}
                                            max={22}
                                            placeholder="Use default"
                                            value={
                                                form.data.campus_work_start_hour
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'campus_work_start_hour',
                                                    e.target.value,
                                                )
                                            }
                                            className="mt-1 bg-white"
                                        />
                                    </div>
                                    <div>
                                        <Label className="text-xs text-slate-600">
                                            Workday End Hour
                                        </Label>
                                        <Input
                                            type="number"
                                            min={1}
                                            max={24}
                                            placeholder="Use default"
                                            value={
                                                form.data.campus_work_end_hour
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'campus_work_end_hour',
                                                    e.target.value,
                                                )
                                            }
                                            className="mt-1 bg-white"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <Label className="text-xs text-slate-600">
                                        {activeCampus.name} Working Days
                                    </Label>
                                    <div className="mt-1.5 flex flex-wrap gap-2">
                                        {WEEKDAYS.map((day) => (
                                            <label
                                                key={day.value}
                                                className="flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs"
                                            >
                                                <Checkbox
                                                    checked={form.data.campus_working_days.includes(
                                                        day.value,
                                                    )}
                                                    onCheckedChange={() =>
                                                        toggleDay(
                                                            day.value,
                                                            true,
                                                        )
                                                    }
                                                />
                                                {day.label}
                                            </label>
                                        ))}
                                    </div>
                                </div>

                                <div>
                                    <Label className="text-xs text-slate-600">
                                        {activeCampus.name} Local Holidays (e.g., Campus Charter Day)
                                    </Label>
                                    <div className="mt-1.5 flex flex-wrap items-center gap-2">
                                        <Input
                                            type="date"
                                            value={newCampusHolidayDate}
                                            onChange={(e) =>
                                                setNewCampusHolidayDate(
                                                    e.target.value,
                                                )
                                            }
                                            className="w-44 bg-white text-xs"
                                        />
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="bg-white"
                                            onClick={() => addHoliday(true)}
                                        >
                                            <Plus className="mr-1 size-3.5" />
                                            Add Campus Holiday
                                        </Button>
                                    </div>
                                    {form.data.campus_holidays.length > 0 && (
                                        <div className="mt-2 flex flex-wrap gap-1.5">
                                            {form.data.campus_holidays.map(
                                                (date) => (
                                                    <Badge
                                                        key={date}
                                                        variant="outline"
                                                        className="gap-1.5 bg-white pr-1.5 text-xs"
                                                    >
                                                        {date}
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                removeHoliday(
                                                                    date,
                                                                    true,
                                                                )
                                                            }
                                                            className="rounded p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700"
                                                            aria-label={`Remove campus holiday ${date}`}
                                                        >
                                                            <X className="size-3" />
                                                        </button>
                                                    </Badge>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                )}
            </section>

            {/* Priority Evaluation Keywords */}
            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                <div className="mb-4 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                    <div className="flex size-8 items-center justify-center rounded-lg bg-ustp-navy/5 text-ustp-navy">
                        <Shield className="size-4" />
                    </div>
                    <div>
                        <h2 className="text-sm font-semibold text-ustp-navy">
                            Auto-Priority Classification Keywords
                        </h2>
                        <p className="text-xs text-slate-500">
                            Comma-separated keywords used to suggest initial priority levels when new requests arrive.
                        </p>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <div>
                        <Label className="text-xs text-slate-600">
                            High Priority: Virus / Security Keywords
                        </Label>
                        <Textarea
                            rows={2}
                            value={form.data.high_virus_keywords}
                            onChange={(e) =>
                                form.setData(
                                    'high_virus_keywords',
                                    e.target.value,
                                )
                            }
                            className="mt-1.5 text-xs"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            High Priority: Non-Operational Keywords
                        </Label>
                        <Textarea
                            rows={2}
                            value={form.data.high_non_operational_keywords}
                            onChange={(e) =>
                                form.setData(
                                    'high_non_operational_keywords',
                                    e.target.value,
                                )
                            }
                            className="mt-1.5 text-xs"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Medium Priority: Intermittent Keywords
                        </Label>
                        <Textarea
                            rows={2}
                            value={form.data.medium_intermittent_keywords}
                            onChange={(e) =>
                                form.setData(
                                    'medium_intermittent_keywords',
                                    e.target.value,
                                )
                            }
                            className="mt-1.5 text-xs"
                        />
                    </div>
                    <div>
                        <Label className="text-xs text-slate-600">
                            Low Priority: Routine / Account Keywords
                        </Label>
                        <Textarea
                            rows={2}
                            value={form.data.low_routine_keywords}
                            onChange={(e) =>
                                form.setData(
                                    'low_routine_keywords',
                                    e.target.value,
                                )
                            }
                            className="mt-1.5 text-xs"
                        />
                    </div>
                </div>
            </section>

            <div className="flex justify-end">
                <Button
                    type="submit"
                    disabled={form.processing}
                    className="bg-ustp-gold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                >
                    <Save className="mr-1.5 size-4" />
                    Save ICT Support Configuration
                </Button>
            </div>
        </form>
    );
}
