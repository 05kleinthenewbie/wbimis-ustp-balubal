import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    Download,
    FileText,
    History,
    Inbox,
    Laptop,
    Paperclip,
    Printer,
    ShieldCheck,
    SlidersHorizontal,
    Star,
    UserCheck,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { BackButton } from '@/components/back-button';
import { useConfirm } from '@/components/confirm-provider';
import FormErrorSummary from '@/components/form-error-summary';
import { PriorityBadge } from '@/components/ict-support/PriorityBadge';
import { WorkflowStatusBadge } from '@/components/ict-support/WorkflowStatusBadge';
import { WorkflowStepper } from '@/components/ict-support/WorkflowStepper';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import StatusAlert from '@/components/status-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    formatChannelLabel,
    formatDateTime,
    formatFileSize,
    formatStatusLabel,
} from '@/lib/ict-support';
import type { JobRequestDetail } from '@/types';

type Props = {
    jobRequest: JobRequestDetail;
    can: {
        acknowledge: boolean;
        requestInfo: boolean;
        resubmit: boolean;
        evaluatePriority: boolean;
        assignStaff: boolean;
        grantRemoteSupport: boolean;
        reject: boolean;
        cancel: boolean;
    };
    visibility: {
        internalEvaluation: boolean;
        officialPriority: boolean;
        assignment: boolean;
    };
};

type FlashProps = {
    flash?: {
        status?: string | null;
        error?: string | null;
    };
};

export default function JobRequestShow({ jobRequest, can, visibility }: Props) {
    const { flash } = usePage<FlashProps>().props;
    const confirm = useConfirm();
    const [togglingRemote, setTogglingRemote] = useState(false);

    const resubmitForm = useForm({
        problem_description: jobRequest.problem_description,
        location: jobRequest.location ?? '',
        requester_contact: jobRequest.requester?.contact ?? '',
    });

    async function handleRemoteConsentToggle(nextPermitted: boolean) {
        const accepted = await confirm({
            title: nextPermitted
                ? 'Grant remote support access?'
                : 'Revoke remote support access?',
            description: nextPermitted
                ? 'Under DPM Note 3.5, granting permission allows assigned ICT staff to troubleshoot using authorized remote control tools.'
                : 'Assigned ICT staff will no longer be permitted to initiate remote control support for this request.',
            confirmLabel: nextPermitted ? 'Grant Permission' : 'Revoke',
            destructive: !nextPermitted,
        });

        if (!accepted) {
            return;
        }

        router.patch(
            `/ict-support/requests/${jobRequest.id}/remote-permission`,
            { remote_support_permitted: nextPermitted },
            {
                preserveScroll: true,
                onStart: () => setTogglingRemote(true),
                onFinish: () => setTogglingRemote(false),
                onSuccess: () => {
                    toast.success(
                        nextPermitted
                            ? 'Remote support access enabled.'
                            : 'Remote support access revoked.',
                    );
                },
            },
        );
    }

    function handleResubmit(e: React.FormEvent) {
        e.preventDefault();

        resubmitForm.post(`/ict-support/requests/${jobRequest.id}/resubmit`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Updated job request resubmitted.');
            },
        });
    }

    return (
        <>
            <Head title={jobRequest.form_number} />

            <div className="min-h-full flex-1 bg-slate-50 px-4 py-6 text-slate-800 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-6xl space-y-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <BackButton href="/ict-support/requests" />
                        <div className="flex flex-wrap items-center gap-2 text-xs">
                            <Badge
                                variant="outline"
                                className="border-ustp-navy/20 bg-white font-semibold text-ustp-navy"
                            >
                                {jobRequest.doc_code} Rev. {jobRequest.revision_no}
                            </Badge>
                            <WorkflowStatusBadge status={jobRequest.status} />
                            {visibility.officialPriority && (
                                <PriorityBadge
                                    priority={jobRequest.priority_level}
                                />
                            )}
                        </div>
                    </div>

                    <PageHeader
                        title={jobRequest.form_number}
                        description={`Submitted ${formatDateTime(jobRequest.requested_at)} via ${formatChannelLabel(jobRequest.request_channel)}.`}
                        icon={FileText}
                        actions={
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="border-slate-200 bg-white text-xs"
                                >
                                    <a
                                        href={`/ict-support/requests/${jobRequest.id}/print`}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <Printer className="mr-1.5 size-3.5" />
                                        Print Form
                                    </a>
                                </Button>
                                {can.acknowledge &&
                                    ['incoming', 'needs_info'].includes(
                                        jobRequest.status,
                                    ) && (
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="border-slate-200 bg-white text-xs"
                                        >
                                            <Link href="/ict-support/incoming">
                                                <Inbox className="mr-1.5 size-3.5" />
                                                Incoming Queue
                                            </Link>
                                        </Button>
                                    )}
                                {can.evaluatePriority && (
                                    <Button
                                        asChild
                                        size="sm"
                                        className="bg-ustp-gold text-xs font-semibold text-ustp-navy hover:bg-ustp-gold-dark hover:text-white"
                                    >
                                        <Link
                                            href={`/ict-support/priority-evaluation?request=${jobRequest.id}&status=all`}
                                        >
                                            <SlidersHorizontal className="mr-1.5 size-3.5" />
                                            Evaluate Priority
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        }
                    />

                    {flash?.status && <StatusAlert message={flash.status} />}
                    {flash?.error && (
                        <StatusAlert message={flash.error} variant="error" />
                    )}

                    {/* Workflow Stepper */}
                    <WorkflowStepper
                        status={jobRequest.status}
                        requiresRepairReport={jobRequest.is_repair_request}
                    />

                    {/* Missing Info Revision Prompt */}
                    {jobRequest.status === 'needs_info' && (
                        <div className="rounded-2xl border border-orange-200 bg-orange-50/90 p-5 shadow-xs dark:border-orange-500/30 dark:bg-orange-950/30">
                            <div className="flex items-start gap-3">
                                <AlertTriangle className="mt-0.5 size-5 shrink-0 text-orange-600" />
                                <div className="min-w-0 flex-1">
                                    <h2 className="text-sm font-semibold text-orange-900 dark:text-orange-200">
                                        Additional Information Requested by ICT Personnel
                                    </h2>
                                    <p className="mt-1 text-xs leading-5 text-orange-800 dark:text-orange-300">
                                        {jobRequest.info_requested_note}
                                    </p>

                                    {can.resubmit && (
                                        <form
                                            onSubmit={handleResubmit}
                                            className="mt-4 space-y-3 rounded-xl border border-orange-200 bg-white p-4"
                                        >
                                            <FormErrorSummary
                                                errors={
                                                    resubmitForm.errors as Record<
                                                        string,
                                                        string | undefined
                                                    >
                                                }
                                            />
                                            <div>
                                                <Label
                                                    htmlFor="resubmit_problem_description"
                                                    className="text-xs font-medium text-slate-700"
                                                >
                                                    Updated Problem Description
                                                </Label>
                                                <Textarea
                                                    id="resubmit_problem_description"
                                                    rows={3}
                                                    value={
                                                        resubmitForm.data
                                                            .problem_description
                                                    }
                                                    onChange={(e) =>
                                                        resubmitForm.setData(
                                                            'problem_description',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="mt-1 border-slate-200 text-xs"
                                                />
                                                <InputError
                                                    message={
                                                        resubmitForm.errors
                                                            .problem_description
                                                    }
                                                    className="mt-1"
                                                />
                                            </div>
                                            <div className="grid gap-3 sm:grid-cols-2">
                                                <div>
                                                    <Label
                                                        htmlFor="resubmit_location"
                                                        className="text-xs font-medium text-slate-700"
                                                    >
                                                        Location
                                                    </Label>
                                                    <Input
                                                        id="resubmit_location"
                                                        value={
                                                            resubmitForm.data
                                                                .location
                                                        }
                                                        onChange={(e) =>
                                                            resubmitForm.setData(
                                                                'location',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="mt-1 border-slate-200 text-xs"
                                                    />
                                                </div>
                                                <div>
                                                    <Label
                                                        htmlFor="resubmit_contact"
                                                        className="text-xs font-medium text-slate-700"
                                                    >
                                                        Contact Number
                                                    </Label>
                                                    <Input
                                                        id="resubmit_contact"
                                                        value={
                                                            resubmitForm.data
                                                                .requester_contact
                                                        }
                                                        onChange={(e) =>
                                                            resubmitForm.setData(
                                                                'requester_contact',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="mt-1 border-slate-200 text-xs"
                                                    />
                                                </div>
                                            </div>
                                            <div className="flex justify-end">
                                                <Button
                                                    type="submit"
                                                    disabled={
                                                        resubmitForm.processing
                                                    }
                                                    className="h-9 bg-ustp-navy px-4 text-xs font-semibold text-white hover:bg-ustp-navy-light"
                                                >
                                                    {resubmitForm.processing
                                                        ? 'Resubmitting...'
                                                        : 'Save & Resubmit Request'}
                                                </Button>
                                            </div>
                                        </form>
                                    )}
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Rejection Reason Banner */}
                    {jobRequest.status === 'rejected' &&
                        jobRequest.rejection_reason && (
                            <div className="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-xs text-rose-800">
                                <p className="font-semibold">
                                    Rejection Reason
                                </p>
                                <p className="mt-1 leading-5">
                                    {jobRequest.rejection_reason}
                                </p>
                            </div>
                        )}

                    <div className="grid gap-6 lg:grid-cols-3">
                        {/* Left 2 Columns */}
                        <div className="space-y-6 lg:col-span-2">
                            {/* Problem Description & Services */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Request Details
                                    </h2>
                                    <div className="flex flex-wrap gap-1.5">
                                        {jobRequest.affects_entire_department && (
                                            <Badge
                                                variant="outline"
                                                className="border-amber-300 bg-amber-50 text-[10px] font-semibold text-amber-800"
                                            >
                                                Department-Wide Impact
                                            </Badge>
                                        )}
                                        {jobRequest.is_urgent && (
                                            <Badge
                                                variant="outline"
                                                className="border-rose-300 bg-rose-50 text-[10px] font-semibold text-rose-700"
                                            >
                                                Flagged Urgent
                                            </Badge>
                                        )}
                                        {jobRequest.is_repair_request && (
                                            <Badge
                                                variant="outline"
                                                className="border-slate-200 bg-slate-50 text-[10px] text-slate-600"
                                            >
                                                Repair Request (Note 4.3)
                                            </Badge>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-4 space-y-4">
                                    <div>
                                        <p className="text-[11px] font-semibold tracking-wider text-slate-400 uppercase">
                                            Problem Description
                                        </p>
                                        <p className="mt-1.5 rounded-xl border border-slate-100 bg-slate-50/70 p-3.5 text-sm leading-6 whitespace-pre-wrap text-slate-800">
                                            {jobRequest.problem_description}
                                        </p>
                                    </div>

                                    <div>
                                        <p className="mb-2 text-[11px] font-semibold tracking-wider text-slate-400 uppercase">
                                            Requested ICT Services
                                        </p>
                                        <div className="overflow-x-auto rounded-xl border border-slate-200">
                                            <table className="w-full text-xs">
                                                <thead className="border-b border-slate-200 bg-slate-50">
                                                    <tr>
                                                        <th className="px-3 py-2 text-left font-semibold text-slate-500">
                                                            Category
                                                        </th>
                                                        <th className="px-3 py-2 text-left font-semibold text-slate-500">
                                                            Service Type
                                                        </th>
                                                        <th className="px-3 py-2 text-left font-semibold text-slate-500">
                                                            Action
                                                        </th>
                                                        <th className="px-3 py-2 text-right font-semibold text-slate-500">
                                                            Qty
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100">
                                                    {jobRequest.services.map(
                                                        (svc) => (
                                                            <tr key={svc.id}>
                                                                <td className="px-3 py-2.5 text-slate-600">
                                                                    {svc.category_name ??
                                                                        'N/A'}
                                                                </td>
                                                                <td className="px-3 py-2.5 font-medium text-slate-800">
                                                                    {svc.service_type_name ??
                                                                        'N/A'}
                                                                    {svc.other_specification && (
                                                                        <p className="text-[11px] font-normal text-slate-500">
                                                                            Spec:{' '}
                                                                            {
                                                                                svc.other_specification
                                                                            }
                                                                        </p>
                                                                    )}
                                                                </td>
                                                                <td className="px-3 py-2.5 text-slate-600">
                                                                    {svc.action_requested ??
                                                                        'Standard'}
                                                                </td>
                                                                <td className="px-3 py-2.5 text-right font-semibold text-slate-800">
                                                                    {
                                                                        svc.quantity
                                                                    }
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            {/* Affected Equipment */}
                            {jobRequest.items.length > 0 && (
                                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                    <div className="mb-3 flex items-center gap-2">
                                        <Laptop className="size-4 text-ustp-navy" />
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Affected Equipment (Inventory)
                                        </h2>
                                    </div>
                                    <div className="space-y-2.5">
                                        {jobRequest.items.map((itemRow) => (
                                            <div
                                                key={itemRow.id}
                                                className="flex flex-wrap items-start justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/60 px-4 py-3 text-xs"
                                            >
                                                <div>
                                                    <p className="font-semibold text-slate-800">
                                                        {itemRow.inventory_item
                                                            ?.item_name ??
                                                            `Item #${itemRow.inventory_item_id}`}
                                                    </p>
                                                    <p className="mt-0.5 text-[11px] text-slate-500">
                                                        Property No:{' '}
                                                        {itemRow.inventory_item
                                                            ?.property_no ??
                                                            'N/A'}
                                                        {itemRow.inventory_item
                                                            ?.serial_no
                                                            ? ` | SN: ${itemRow.inventory_item.serial_no}`
                                                            : ''}
                                                    </p>
                                                    {itemRow.reported_issue && (
                                                        <p className="mt-1 text-slate-600">
                                                            Reported issue:{' '}
                                                            {
                                                                itemRow.reported_issue
                                                            }
                                                        </p>
                                                    )}
                                                </div>
                                                {itemRow.inventory_item && (
                                                    <Badge
                                                        variant="outline"
                                                        className="border-slate-200 bg-white text-[10px] capitalize"
                                                    >
                                                        {itemRow.inventory_item.condition.replace(
                                                            '_',
                                                            ' ',
                                                        )}
                                                    </Badge>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            )}

                            {/* Attachments */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <div className="mb-3 flex items-center gap-2">
                                    <Paperclip className="size-4 text-ustp-navy" />
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Attachments
                                    </h2>
                                </div>

                                {jobRequest.attachments.length === 0 ? (
                                    <p className="text-xs text-slate-500">
                                        No files were attached to this request.
                                    </p>
                                ) : (
                                    <ul className="space-y-2">
                                        {jobRequest.attachments.map((att) => (
                                            <li
                                                key={att.id}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 text-xs"
                                            >
                                                <div className="min-w-0">
                                                    <p className="truncate font-medium text-slate-800">
                                                        {att.original_name}
                                                    </p>
                                                    <p className="text-[11px] text-slate-500">
                                                        {formatFileSize(
                                                            att.file_size,
                                                        )}{' '}
                                                        - Uploaded{' '}
                                                        {formatDateTime(
                                                            att.created_at,
                                                        )}
                                                    </p>
                                                </div>
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                    className="h-8 border-slate-200 bg-white text-xs"
                                                >
                                                    <a href={att.download_url}>
                                                        <Download className="mr-1.5 size-3.5" />
                                                        Download
                                                    </a>
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>

                            {/* Technical Updates, Findings & Verification */}
                            {(jobRequest.staff_findings ||
                                jobRequest.recommendation ||
                                jobRequest.requester_verified !== null) && (
                                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                    <div className="mb-3 flex items-center gap-2">
                                        <Wrench className="size-4 text-ustp-navy" />
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Technical Findings & Verification
                                        </h2>
                                    </div>
                                    <div className="space-y-3 text-xs">
                                        {jobRequest.staff_findings && (
                                            <div className="rounded-xl border border-slate-100 bg-slate-50 p-3.5">
                                                <p className="font-semibold text-slate-700">
                                                    Technical Staff Findings (DPM Note 3.1)
                                                </p>
                                                <p className="mt-1 leading-5 whitespace-pre-wrap text-slate-700">
                                                    {jobRequest.staff_findings}
                                                </p>
                                            </div>
                                        )}
                                        {jobRequest.recommendation && (
                                            <div className="rounded-xl border border-slate-100 bg-slate-50 p-3.5">
                                                <p className="font-semibold text-slate-700">
                                                    Recommendation
                                                </p>
                                                <p className="mt-1 leading-5 whitespace-pre-wrap text-slate-700">
                                                    {jobRequest.recommendation}
                                                </p>
                                            </div>
                                        )}
                                        {jobRequest.requester_verified !==
                                            null && (
                                            <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 text-emerald-900">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="flex items-center gap-1.5 font-semibold">
                                                        <CheckCircle2 className="size-4" />
                                                        Requester Verification
                                                    </span>
                                                    {jobRequest.rating !==
                                                        null && (
                                                        <span className="inline-flex items-center gap-1 font-semibold">
                                                            <Star className="size-3.5 fill-amber-400 text-amber-500" />
                                                            {jobRequest.rating} /
                                                            5
                                                        </span>
                                                    )}
                                                </div>
                                                {jobRequest.feedback_comment && (
                                                    <p className="mt-1 text-xs">
                                                        {
                                                            jobRequest.feedback_comment
                                                        }
                                                    </p>
                                                )}
                                                {jobRequest.verification_remarks && (
                                                    <p className="mt-1 text-xs">
                                                        Remarks:{' '}
                                                        {
                                                            jobRequest.verification_remarks
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </section>
                            )}

                            {/* Status History / Activity Timeline */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                                <div className="mb-4 flex items-center gap-2">
                                    <History className="size-4 text-ustp-navy" />
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Status History & Activity Timeline
                                    </h2>
                                </div>

                                {jobRequest.logs.length === 0 ? (
                                    <p className="text-xs text-slate-500">
                                        No activity logs recorded yet.
                                    </p>
                                ) : (
                                    <ol className="space-y-3">
                                        {jobRequest.logs.map((log) => (
                                            <li
                                                key={log.id}
                                                className="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 text-xs"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-semibold text-slate-800">
                                                            {log.actor_name}
                                                        </span>
                                                        <Badge
                                                            variant="outline"
                                                            className="border-slate-200 bg-white text-[10px] uppercase"
                                                        >
                                                            {formatStatusLabel(
                                                                log.log_type,
                                                            )}
                                                        </Badge>
                                                        {log.to_status && (
                                                            <span className="text-[11px] text-slate-500">
                                                                {log.from_status
                                                                    ? `${formatStatusLabel(log.from_status)} -> ${formatStatusLabel(log.to_status)}`
                                                                    : formatStatusLabel(
                                                                          log.to_status,
                                                                      )}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <span className="text-[11px] text-slate-400">
                                                        {formatDateTime(
                                                            log.created_at,
                                                        )}
                                                    </span>
                                                </div>
                                                <p className="mt-1.5 leading-5 text-slate-700">
                                                    {log.remarks}
                                                </p>
                                                {log.remote_tool_used && (
                                                    <p className="mt-1 text-[11px] font-medium text-ustp-navy">
                                                        Remote tool used:{' '}
                                                        {log.remote_tool_used}
                                                    </p>
                                                )}
                                            </li>
                                        ))}
                                    </ol>
                                )}
                            </section>
                        </div>

                        {/* Right Column: Authorization-aware Side Panels */}
                        <div className="space-y-6">
                            {/* Requestor & Office */}
                            {jobRequest.requester && (
                                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Requestor & Campus
                                    </h2>
                                    <dl className="mt-3 space-y-2.5 text-xs">
                                        <div>
                                            <dt className="text-slate-400">
                                                Requestor
                                            </dt>
                                            <dd className="font-semibold text-slate-800">
                                                {jobRequest.requester.name}
                                            </dd>
                                            <dd className="text-[11px] text-slate-500">
                                                {
                                                    jobRequest.requester
                                                        .role_label
                                                }
                                            </dd>
                                        </div>
                                        {jobRequest.requester.email && (
                                            <div>
                                                <dt className="text-slate-400">
                                                    Email
                                                </dt>
                                                <dd className="text-slate-700">
                                                    {jobRequest.requester.email}
                                                </dd>
                                            </div>
                                        )}
                                        {jobRequest.requester.contact && (
                                            <div>
                                                <dt className="text-slate-400">
                                                    Contact
                                                </dt>
                                                <dd className="text-slate-700">
                                                    {
                                                        jobRequest.requester
                                                            .contact
                                                    }
                                                </dd>
                                            </div>
                                        )}
                                        <div>
                                            <dt className="text-slate-400">
                                                Department / Program
                                            </dt>
                                            <dd className="text-slate-700">
                                                {jobRequest.requester
                                                    .program_or_department ??
                                                    jobRequest.department
                                                        ?.name ??
                                                    'Not specified'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-slate-400">
                                                Campus / Location
                                            </dt>
                                            <dd className="text-slate-700">
                                                {jobRequest.campus?.name ??
                                                    'Unspecified Campus'}
                                                {jobRequest.location
                                                    ? ` - ${jobRequest.location}`
                                                    : ''}
                                            </dd>
                                        </div>
                                    </dl>
                                </section>
                            )}

                            {/* Priority & SLA */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div className="flex items-center gap-2">
                                    <Clock className="size-4 text-ustp-navy" />
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Priority & SLA Tracking
                                    </h2>
                                </div>

                                <dl className="mt-3 space-y-2.5 text-xs">
                                    <div>
                                        <dt className="text-slate-400">
                                            Official Priority
                                        </dt>
                                        <dd className="mt-1">
                                            {visibility.officialPriority ? (
                                                <PriorityBadge
                                                    priority={
                                                        jobRequest.priority_level
                                                    }
                                                />
                                            ) : (
                                                <span className="text-slate-500">
                                                    Awaiting ICT Coordinator evaluation
                                                </span>
                                            )}
                                        </dd>
                                    </div>

                                    {visibility.internalEvaluation &&
                                        jobRequest.suggested_priority && (
                                            <div>
                                                <dt className="text-slate-400">
                                                    Backend Auto-Suggestion
                                                </dt>
                                                <dd className="mt-1">
                                                    <PriorityBadge
                                                        priority={
                                                            jobRequest.suggested_priority
                                                        }
                                                    />
                                                </dd>
                                            </div>
                                        )}

                                    {visibility.officialPriority &&
                                        jobRequest.priority_basis && (
                                            <div>
                                                <dt className="text-slate-400">
                                                    Evaluation Justification
                                                </dt>
                                                <dd className="mt-0.5 text-slate-700">
                                                    {jobRequest.priority_basis}
                                                </dd>
                                            </div>
                                        )}

                                    {jobRequest.evaluated_by && (
                                        <div>
                                            <dt className="text-slate-400">
                                                Evaluated By
                                            </dt>
                                            <dd className="text-slate-700">
                                                {jobRequest.evaluated_by.name} (
                                                {formatDateTime(
                                                    jobRequest.evaluated_at,
                                                )}
                                                )
                                            </dd>
                                        </div>
                                    )}

                                    <div>
                                        <dt className="text-slate-400">
                                            24h Response SLA Due
                                        </dt>
                                        <dd
                                            className={`font-medium ${
                                                jobRequest.is_response_overdue
                                                    ? 'text-rose-600'
                                                    : 'text-slate-700'
                                            }`}
                                        >
                                            {formatDateTime(
                                                jobRequest.response_due_at,
                                            )}
                                            {jobRequest.is_response_overdue
                                                ? ' (Overdue)'
                                                : ''}
                                        </dd>
                                    </div>

                                    {jobRequest.resolution_due_at && (
                                        <div>
                                            <dt className="text-slate-400">
                                                Resolution SLA Target
                                            </dt>
                                            <dd
                                                className={`font-medium ${
                                                    jobRequest.is_resolution_overdue
                                                        ? 'text-rose-600'
                                                        : 'text-slate-700'
                                                }`}
                                            >
                                                {formatDateTime(
                                                    jobRequest.resolution_due_at,
                                                )}
                                            </dd>
                                        </div>
                                    )}

                                    {jobRequest.needs_temp_replacement && (
                                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-900">
                                            <p className="font-semibold">
                                                Temporary Replacement Flagged (DPM Note 2.1.e)
                                            </p>
                                            <p className="mt-0.5 text-[11px]">
                                                {jobRequest.replacement_item
                                                    ? `Issued: ${jobRequest.replacement_item.property_no} (${jobRequest.replacement_item.item_name})`
                                                    : 'Pending replacement issuance subject to inventory availability.'}
                                            </p>
                                        </div>
                                    )}
                                </dl>
                            </section>

                            {/* Assignment Details */}
                            {visibility.assignment && (
                                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                    <div className="flex items-center gap-2">
                                        <UserCheck className="size-4 text-ustp-navy" />
                                        <h2 className="text-sm font-semibold text-ustp-navy">
                                            Technical Staff Assignment
                                        </h2>
                                    </div>
                                    <div className="mt-3 text-xs">
                                        {jobRequest.assigned_staff ? (
                                            <div className="space-y-1">
                                                <p className="font-semibold text-slate-800">
                                                    {
                                                        jobRequest.assigned_staff
                                                            .name
                                                    }
                                                </p>
                                                {jobRequest.assigned_staff
                                                    .expertise && (
                                                    <p className="text-slate-500">
                                                        Expertise:{' '}
                                                        {
                                                            jobRequest
                                                                .assigned_staff
                                                                .expertise
                                                        }
                                                    </p>
                                                )}
                                                <p className="text-[11px] text-slate-400">
                                                    Assigned{' '}
                                                    {formatDateTime(
                                                        jobRequest.assigned_at,
                                                    )}
                                                </p>
                                            </div>
                                        ) : (
                                            <p className="text-slate-500">
                                                No technical staff assigned yet.
                                            </p>
                                        )}
                                    </div>
                                </section>
                            )}

                            {/* Remote Support Permission (Requester Consent) */}
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div className="flex items-center gap-2">
                                    <ShieldCheck className="size-4 text-ustp-navy" />
                                    <h2 className="text-sm font-semibold text-ustp-navy">
                                        Remote Support Consent (Note 3.5)
                                    </h2>
                                </div>
                                <p className="mt-2 text-xs leading-5 text-slate-600">
                                    Status:{' '}
                                    <span className="font-semibold text-slate-800">
                                        {jobRequest.remote_support_permitted
                                            ? 'Permission Granted'
                                            : 'Not Permitted'}
                                    </span>
                                </p>
                                {jobRequest.remote_support_permitted_at && (
                                    <p className="mt-0.5 text-[11px] text-slate-400">
                                        Granted{' '}
                                        {formatDateTime(
                                            jobRequest.remote_support_permitted_at,
                                        )}
                                    </p>
                                )}

                                {can.grantRemoteSupport && (
                                    <Button
                                        type="button"
                                        variant={
                                            jobRequest.remote_support_permitted
                                                ? 'outline'
                                                : 'default'
                                        }
                                        size="sm"
                                        disabled={togglingRemote}
                                        onClick={() =>
                                            handleRemoteConsentToggle(
                                                !jobRequest.remote_support_permitted,
                                            )
                                        }
                                        className={`mt-3 w-full text-xs ${
                                            jobRequest.remote_support_permitted
                                                ? 'border-rose-200 text-rose-700 hover:bg-rose-50'
                                                : 'bg-ustp-navy text-white hover:bg-ustp-navy-light'
                                        }`}
                                    >
                                        {togglingRemote && (
                                            <Spinner className="mr-1.5 size-3.5" />
                                        )}
                                        {jobRequest.remote_support_permitted
                                            ? 'Revoke Remote Access Consent'
                                            : 'Grant Remote Access Consent'}
                                    </Button>
                                )}
                            </section>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
