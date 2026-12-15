import { Head } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import ustpLogo from '@/assets/ustp-logo.png';

type PrintServiceLine = {
    id: number;
    category_name: string | null;
    service_name: string | null;
    action_requested: string | null;
    quantity: number | null;
    other_specification: string | null;
};

type PrintProps = {
    jobRequest: {
        id: number;
        form_number: string;
        doc_code: string;
        revision_no: string;
        effective_date: string;
        requested_at: string | null;
        responded_at: string | null;
        resolved_at: string | null;
        office_division: string;
        problem_description: string;
        staff_findings: string | null;
        recommendation: string | null;
        remote_support_requested: boolean;
        remote_support_permitted: boolean;
        requester: {
            name: string;
            designation: string;
            contact: string;
        } | null;
        assigned_staff: {
            name: string;
            designation: string;
        } | null;
        services: PrintServiceLine[];
    };
    hasAttachment: boolean;
    supervisor: {
        name: string;
        designation: string;
    } | null;
    checkedAt: string | null;
    finalRemark: string | null;
    campuses?: string[];
    dpmMetadata?: {
        doc_code: string;
        revision_no: string;
        effective_date: string;
    };
};

const DEFAULT_CAMPUSES = [
    'Alubijid',
    'Balubal',
    'Cagayan de Oro',
    'Claveria',
    'Jasaan',
    'Oroquieta',
    'Panaon',
    'Villanueva',
];

const DEFAULT_DOC_CODE = 'FM-USTP-ICT-001';
const DEFAULT_REV_NO = '00';
const DEFAULT_EFFECTIVE_DATE = '03.17.25';

const CATEGORY_CONFIG: {
    title: string;
    actions: string[];
    rows: string[];
    actionAliases?: Record<string, string[]>;
}[] = [
    {
        title: 'Network Services',
        actions: ['New Connection', 'Troubleshoot'],
        rows: [
            'Network Connection',
            'Internet Connection',
            'Printer Connection',
            'Phone Connection',
            'Others',
        ],
    },
    {
        title: 'Hardware Services',
        actions: ['Repair', 'Installation', 'Troubleshoot'],
        rows: [
            'Computer/Laptop',
            'Printer/Scanner',
            'Tablet/Mobile Phone',
            'Others',
        ],
        actionAliases: {
            Repair: ['Update', 'Repair'],
        },
    },
    {
        title: 'Software Services',
        actions: ['Installation', 'Troubleshoot', 'Configuration'],
        rows: [
            'Operating System',
            'Office Suites',
            'Anti-Virus',
            'Device Drivers',
            'Others',
        ],
        actionAliases: {
            Configuration: ['Update', 'Configuration'],
        },
    },
    {
        title: 'Information System Services',
        actions: ['Account Creation', 'Troubleshoot', 'Configuration'],
        rows: ['E-mail', 'Microsoft 365', 'Others'],
        actionAliases: {
            'Account Creation': ['Create New', 'Account Creation'],
            Configuration: ['Update', 'Configuration'],
        },
    },
];

const FINAL_REMARKS: { key: string; label: string }[] = [
    { key: 'outsource_repair', label: 'For Outsource Repair' },
    { key: 'replacement', label: 'For Replacement' },
    { key: 'disposal', label: 'For Disposal' },
    { key: 'task_completed', label: 'Task Completed' },
];

function formatDateTime(value?: string | null): string {
    if (!value) {
        return '';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleString('en-US', {
        month: '2-digit',
        day: '2-digit',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

function joinValues(values: (string | number | null | undefined)[]): string {
    return values
        .map((value) => String(value ?? '').trim())
        .filter(Boolean)
        .join('; ');
}

function Checkbox({ checked }: { checked: boolean }) {
    return (
        <span className="inline-flex size-3 shrink-0 items-center justify-center border border-black text-[8px] leading-none font-bold text-black">
            {checked ? '✓' : ''}
        </span>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="border-[1.5px] border-black">
            <div className="bg-black px-2 py-0.5 text-[9.5px] font-bold tracking-wide text-white uppercase sm:text-[10px]">
                {title}
            </div>
            {children}
        </section>
    );
}

function Field({ label, value }: { label: string; value: string }) {
    return (
        <div className="p-1">
            <p className="text-[9.5px] font-semibold">{label}</p>
            <div className="mt-1 min-h-3.5 border-b border-dotted border-gray-400 px-0.5 text-[10px] text-black">
                {value || '\u00A0'}
            </div>
        </div>
    );
}

function ServiceCategory({
    title,
    actions,
    rows,
    actionAliases,
    services,
}: {
    title: string;
    actions: string[];
    rows: string[];
    actionAliases?: Record<string, string[]>;
    services: PrintServiceLine[];
}) {
    const normalize = (value?: string | null) =>
        (value ?? '').trim().toLowerCase();

    const rowServices = (name: string) => {
        const targetName = normalize(name);

        return services.filter(
            (service) =>
                normalize(service.category_name) === normalize(title) &&
                normalize(service.service_name) === targetName,
        );
    };

    return (
        <div>
            <div className="border-b border-black bg-gray-100 px-2 py-0.5 text-[9.5px] font-bold uppercase">
                {title}
            </div>

            <table
                className="w-full border-collapse text-[9.5px]"
                style={{ tableLayout: 'fixed' }}
            >
                <tbody>
                    {rows.map((name) => {
                        const matched = rowServices(name);
                        const checked = matched.length > 0;
                        const specification = joinValues(
                            matched.map(
                                (service) => service.other_specification,
                            ),
                        );
                        const quantity = joinValues(
                            matched.map((service) => service.quantity),
                        );

                        return (
                            <tr key={name}>
                                <td
                                    className="border-r border-b border-black px-1.5 py-1 align-middle"
                                    style={{ width: '25%' }}
                                >
                                    <div className="flex items-center gap-1.5">
                                        <Checkbox checked={checked} />
                                        <span className="font-semibold">
                                            {name}
                                        </span>
                                    </div>
                                </td>
                                <td
                                    className="border-r border-b border-black px-1.5 py-1"
                                    style={{ width: '25%' }}
                                >
                                    <div className="flex items-center gap-1">
                                        <span className="shrink-0 text-[8.5px] whitespace-nowrap">
                                            Specify:
                                        </span>
                                        <span className="min-w-0 flex-1 border-b border-dotted border-gray-400 text-[9.5px] wrap-break-word">
                                            {specification || '\u00A0'}
                                        </span>
                                    </div>
                                </td>
                                <td
                                    className="border-r border-b border-black px-1.5 py-1"
                                    style={{ width: '17%' }}
                                >
                                    <div className="flex items-center gap-1">
                                        <span className="shrink-0 text-[8.5px] whitespace-nowrap">
                                            Qty:
                                        </span>
                                        <span className="min-w-0 flex-1 border-b border-dotted border-gray-400 text-center text-[9.5px]">
                                            {quantity || '\u00A0'}
                                        </span>
                                    </div>
                                </td>
                                <td
                                    className="border-b border-black px-1.5 py-1"
                                    style={{ width: '33%' }}
                                >
                                    <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                        {actions.map((action) => {
                                            const acceptedActions = [
                                                action,
                                                ...(actionAliases?.[action] ??
                                                    []),
                                            ].map(normalize);

                                            return (
                                                <span
                                                    key={action}
                                                    className="flex items-center gap-1 text-[8.5px] whitespace-nowrap"
                                                >
                                                    <Checkbox
                                                        checked={matched.some(
                                                            (service) =>
                                                                acceptedActions.includes(
                                                                    normalize(
                                                                        service.action_requested,
                                                                    ),
                                                                ),
                                                        )}
                                                    />
                                                    {action}
                                                </span>
                                            );
                                        })}
                                    </div>
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

export default function PrintJobRequestForm({
    jobRequest,
    hasAttachment,
    supervisor,
    checkedAt,
    finalRemark,
    campuses,
    dpmMetadata,
}: PrintProps) {
    const campusList =
        campuses && campuses.length > 0 ? campuses : DEFAULT_CAMPUSES;
    const docCode =
        jobRequest.doc_code || dpmMetadata?.doc_code || DEFAULT_DOC_CODE;
    const revNo =
        jobRequest.revision_no || dpmMetadata?.revision_no || DEFAULT_REV_NO;
    const effectiveDate =
        jobRequest.effective_date ||
        dpmMetadata?.effective_date ||
        DEFAULT_EFFECTIVE_DATE;

    const knownRowNames = CATEGORY_CONFIG.flatMap((config) =>
        config.rows.map((row) => row.trim().toLowerCase()),
    );
    const unmatchedServices = jobRequest.services.filter(
        (service) =>
            !service.service_name ||
            !knownRowNames.includes(service.service_name.trim().toLowerCase()),
    );

    const reportText = joinValues([
        jobRequest.staff_findings,
        jobRequest.recommendation
            ? `Recommendation: ${jobRequest.recommendation}`
            : null,
    ]);

    return (
        <>
            <Head title={`ICT Job Request Form - ${jobRequest.form_number}`} />

            <style>{`
                @page {
                    size: letter portrait;
                    margin: 0.2in 0.25in 0.25in;
                }

                @media print {
                    html,
                    body {
                        background-color: #ffffff !important;
                        height: auto !important;
                        padding: 0 !important;
                        margin: 0 !important;
                        -webkit-print-color-adjust: exact;
                        print-color-adjust: exact;
                    }

                    .no-print {
                        display: none !important;
                    }

                    .min-h-screen,
                    .min-h-svh {
                        min-height: 0 !important;
                    }

                    body * {
                        visibility: hidden !important;
                    }

                    .page-container,
                    .page-container * {
                        visibility: visible !important;
                    }

                    .page-container {
                        box-sizing: border-box;
                        border: none !important;
                        box-shadow: none !important;
                        padding: 0 0.05in !important;
                        width: 8in !important;
                        max-width: 8in !important;
                        margin: 0 !important;
                        transform: none !important;
                        break-inside: avoid !important;
                        page-break-inside: avoid !important;
                    }

                    .page-container [data-purpose='header-section'] {
                        padding-top: 0 !important;
                        padding-bottom: 0.08in !important;
                    }

                    .page-container [data-purpose='title-section'] {
                        padding-top: 0.04in !important;
                        padding-bottom: 0.08in !important;
                    }

                    .page-container section > table,
                    .page-container section table {
                        font-size: 8px !important;
                    }

                    .page-container section td,
                    .page-container section th {
                        padding-top: 1px !important;
                        padding-bottom: 1px !important;
                    }

                    .page-container .border-b.border-dotted {
                        min-height: 0 !important;
                        margin-top: 1px !important;
                        padding-top: 1px !important;
                        padding-bottom: 1px !important;
                    }

                    .page-container [data-purpose='header-section'] img {
                        height: 0.72in !important;
                        width: 0.72in !important;
                    }
                }
            `}</style>

            <div className="min-h-screen bg-gray-100 px-2 py-8 antialiased sm:px-4 print:bg-white print:p-0">
                {/* Action toolbar */}
                <div className="no-print mx-auto mb-3 flex max-w-215 flex-wrap items-center justify-between gap-3 print:hidden">
                    <a
                        href={`/ict-support/requests/${jobRequest.id}`}
                        className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50"
                    >
                        <ArrowLeft className="size-4" />
                        Back to Job Request
                    </a>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex items-center gap-2 rounded-lg bg-[#1a1851] px-3.5 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-[#1a1851]/90"
                    >
                        <Printer className="size-4" />
                        Print Form / Save PDF
                    </button>
                </div>

                {/* Form sheet */}
                <main className="page-container mx-auto max-w-215 border border-gray-300 bg-white p-6 text-black shadow-md sm:p-8">
                    {/* Document header */}
                    <header className="pt-1 pb-4" data-purpose="header-section">
                        <table
                            className="w-full table-fixed border-collapse"
                            style={{ width: '100%', tableLayout: 'fixed' }}
                        >
                            <tbody>
                                <tr>
                                    <td
                                        className="align-middle"
                                        style={{ width: '1.1in' }}
                                    >
                                        <img
                                            src={ustpLogo}
                                            alt="USTP Logo"
                                            className="h-20 w-auto object-contain"
                                            style={{
                                                height: '0.9in',
                                                width: '0.9in',
                                            }}
                                        />
                                    </td>
                                    <td
                                        className="px-2 text-center align-middle"
                                        style={{ width: '3.7in' }}
                                    >
                                        <h1 className="text-[13px] leading-tight font-bold tracking-tight text-black uppercase sm:text-[14px]">
                                            University of Science and Technology
                                            <br />
                                            of Southern Philippines
                                        </h1>
                                        <p className="mt-1 text-[9px] leading-tight font-normal tracking-tight text-black sm:text-[9px]">
                                            {campusList.join(' | ')}
                                        </p>
                                    </td>
                                    <td
                                        className="align-middle"
                                        style={{ width: '2.25in' }}
                                    >
                                        <table className="w-full border-collapse border border-[#002855] text-center">
                                            <tbody>
                                                <tr>
                                                    <td
                                                        colSpan={3}
                                                        className="border-b border-[#002855] bg-[#002855] px-1 py-0.5 text-[9.5px] font-semibold tracking-tight text-white"
                                                    >
                                                        Document Code no.
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td
                                                        colSpan={3}
                                                        className="border-b border-[#002855] bg-white px-1 py-0.5 text-[12px] font-bold tracking-wider text-black"
                                                    >
                                                        {docCode}
                                                    </td>
                                                </tr>
                                                <tr className="bg-[#002855] text-[8px] leading-tight font-semibold text-white">
                                                    <td
                                                        className="border-r border-[#002855] px-0.5 py-0.5"
                                                        style={{ width: '30%' }}
                                                    >
                                                        Rev. No.
                                                    </td>
                                                    <td
                                                        className="border-r border-l border-white px-0.5 py-0.5"
                                                        style={{ width: '40%' }}
                                                    >
                                                        Effective Date
                                                    </td>
                                                    <td
                                                        className="border-l border-white px-0.5 py-0.5"
                                                        style={{ width: '30%' }}
                                                    >
                                                        Page No.
                                                    </td>
                                                </tr>
                                                <tr className="border-t border-[#002855] bg-white text-[9px] leading-tight font-normal text-black">
                                                    <td className="border-r border-[#002855] py-0.5">
                                                        {revNo}
                                                    </td>
                                                    <td className="border-r border-[#002855] py-0.5">
                                                        {effectiveDate}
                                                    </td>
                                                    <td className="py-0.5">
                                                        1 of 1
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </header>

                    {/* Document title */}
                    <div
                        className="pt-2 pb-3 text-center"
                        data-purpose="title-section"
                    >
                        <h2 className="text-[14px] leading-tight font-bold tracking-wide text-black uppercase sm:text-[15px]">
                            Information and Communications Technology Services
                        </h2>
                        <h3 className="mt-1 text-[15px] leading-tight font-bold tracking-wide text-black uppercase sm:text-[16px]">
                            Job Request Form
                        </h3>
                        <p className="mt-0.5 text-[10px] font-semibold text-black">
                            Request No.: {jobRequest.form_number}
                        </p>
                    </div>

                    {/* I. Requestor information */}
                    <Section title="Requestor Information (Complete fields that marked with an asterisk (*))">
                        <table className="w-full border-collapse text-[9.5px]">
                            <tbody>
                                <tr>
                                    <td
                                        className="border-r border-b border-black align-top"
                                        style={{ width: '50%' }}
                                    >
                                        <Field
                                            label="*Requested By (Please print your name clearly):"
                                            value={
                                                jobRequest.requester?.name ?? ''
                                            }
                                        />
                                    </td>
                                    <td
                                        className="border-b border-black align-top"
                                        style={{ width: '50%' }}
                                    >
                                        <Field
                                            label="*Date / Time Requested:"
                                            value={formatDateTime(
                                                jobRequest.requested_at,
                                            )}
                                        />
                                    </td>
                                </tr>
                                <tr>
                                    <td className="border-r border-b border-black align-top">
                                        <Field
                                            label="*Designation:"
                                            value={
                                                jobRequest.requester
                                                    ?.designation ?? ''
                                            }
                                        />
                                    </td>
                                    <td className="border-b border-black align-top">
                                        <Field
                                            label="*Contact Details (Local / Email / Landline / Mobile):"
                                            value={
                                                jobRequest.requester?.contact ??
                                                ''
                                            }
                                        />
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        className="border-b border-black"
                                        colSpan={2}
                                    >
                                        <Field
                                            label="*Office / Service / Division:"
                                            value={jobRequest.office_division}
                                        />
                                    </td>
                                </tr>
                                <tr>
                                    <td
                                        className="border-b border-black"
                                        colSpan={2}
                                    >
                                        <div className="p-1">
                                            <p className="text-[9.5px] font-normal">
                                                Problem Description (Please
                                                provide relevant information):
                                            </p>
                                            <div className="mt-1 min-h-10 border-b border-dotted border-gray-400 px-0.5 text-[10px] leading-relaxed wrap-break-word text-black">
                                                {jobRequest.problem_description ||
                                                    '\u00A0'}
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td className="px-2 py-1" colSpan={2}>
                                        <div className="flex items-center gap-1.5">
                                            <Checkbox checked={hasAttachment} />
                                            <span className="text-[9px] italic">
                                                Check if with attachment (e.g.,
                                                print-outs)
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td className="px-2 py-1" colSpan={2}>
                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <span className="flex items-center gap-1.5">
                                                <Checkbox
                                                    checked={
                                                        jobRequest.remote_support_requested
                                                    }
                                                />
                                                <span className="text-[9px]">
                                                    Remote support
                                                </span>
                                            </span>
                                            {jobRequest.remote_support_requested && (
                                                <span className="flex items-center gap-1.5">
                                                    <Checkbox
                                                        checked={
                                                            jobRequest.remote_support_permitted
                                                        }
                                                    />
                                                    <span className="text-[9px]">
                                                        Requester permission
                                                        granted for remote
                                                        access
                                                    </span>
                                                </span>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </Section>

                    {/* II. ICT services */}
                    <Section title="ICT Services (Check the service(s) that has been requested)">
                        <div className="text-[9.5px]">
                            {CATEGORY_CONFIG.map((config) => (
                                <ServiceCategory
                                    key={config.title}
                                    title={config.title}
                                    actions={config.actions}
                                    rows={config.rows}
                                    actionAliases={config.actionAliases}
                                    services={jobRequest.services}
                                />
                            ))}

                            {unmatchedServices.length > 0 && (
                                <div className="flex items-center gap-2 p-1 text-[9.5px]">
                                    <span className="shrink-0 font-bold whitespace-nowrap">
                                        ADDITIONAL / OTHER SERVICES{' '}
                                        <span className="font-normal">
                                            (Please specify):
                                        </span>
                                    </span>
                                    <span className="min-w-0 flex-1 border-b border-dotted border-gray-400 px-0.5 text-[10px] wrap-break-word">
                                        {joinValues(
                                            unmatchedServices.map((service) => {
                                                const label =
                                                    service.other_specification ||
                                                    service.service_name ||
                                                    'Custom Service';
                                                const prefix =
                                                    service.category_name
                                                        ? `${service.category_name}: `
                                                        : '';
                                                const action =
                                                    service.action_requested
                                                        ? ` (${service.action_requested})`
                                                        : '';
                                                const qty =
                                                    service.quantity &&
                                                    service.quantity > 1
                                                        ? ` x${service.quantity}`
                                                        : '';

                                                return `${prefix}${label}${action}${qty}`;
                                            }),
                                        ) || '\u00A0'}
                                    </span>
                                </div>
                            )}
                        </div>
                    </Section>

                    {/* III. For ICT personnel use only */}
                    <Section title="For ICT Personnel Use Only">
                        <table className="w-full border-collapse text-[9.5px]">
                            <tbody>
                                <tr>
                                    <td
                                        className="border-r border-b border-black align-top"
                                        style={{ width: '25%' }}
                                    >
                                        <Field
                                            label="Responded by (Name and Signature):"
                                            value={
                                                jobRequest.assigned_staff
                                                    ?.name ?? ''
                                            }
                                        />
                                    </td>
                                    <td
                                        className="border-r border-b border-black align-top"
                                        style={{ width: '25%' }}
                                    >
                                        <Field label="Designation:" value="" />
                                    </td>
                                    <td
                                        className="border-r border-b border-black align-top"
                                        style={{ width: '25%' }}
                                    >
                                        <Field
                                            label="Date/Time Responded:"
                                            value={formatDateTime(
                                                jobRequest.responded_at,
                                            )}
                                        />
                                    </td>
                                    <td
                                        className="border-b border-black align-top"
                                        style={{ width: '25%' }}
                                    >
                                        <Field
                                            label="Date/Time Resolved:"
                                            value={formatDateTime(
                                                jobRequest.resolved_at,
                                            )}
                                        />
                                    </td>
                                </tr>
                                <tr>
                                    <td colSpan={4}>
                                        <div className="p-1">
                                            <p className="text-[9.5px] font-normal">
                                                Report
                                            </p>
                                            <div className="mt-1 min-h-3.5 border-b border-dotted border-gray-400 px-0.5 text-[9px] leading-tight wrap-break-word text-black">
                                                {reportText || '\u00A0'}
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </Section>

                    {/* IV. For ICT supervisor use only */}
                    <Section title="For ICT Supervisor Use Only">
                        <table className="w-full border-collapse text-[9.5px]">
                            <tbody>
                                <tr>
                                    <td
                                        className="border-r border-b border-black align-top"
                                        style={{ width: '33.33%' }}
                                    >
                                        <Field
                                            label="Checked by (Name and Signature):"
                                            value={supervisor?.name ?? ''}
                                        />
                                    </td>
                                    <td
                                        className="border-r border-b border-black align-top"
                                        style={{ width: '33.33%' }}
                                    >
                                        <Field label="Designation:" value="" />
                                    </td>
                                    <td
                                        className="border-b border-black align-top"
                                        style={{ width: '33.34%' }}
                                    >
                                        <Field
                                            label="Date and Time:"
                                            value={formatDateTime(checkedAt)}
                                        />
                                    </td>
                                </tr>
                                <tr>
                                    <td className="p-1.5" colSpan={3}>
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-[10px]">
                                            <span className="font-bold">
                                                Final Remarks
                                            </span>
                                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                                                {FINAL_REMARKS.map((remark) => (
                                                    <span
                                                        key={remark.key}
                                                        className="flex items-center gap-1.5"
                                                    >
                                                        <Checkbox
                                                            checked={
                                                                finalRemark ===
                                                                remark.key
                                                            }
                                                        />
                                                        <span
                                                            className={
                                                                remark.key ===
                                                                'task_completed'
                                                                    ? 'font-semibold'
                                                                    : undefined
                                                            }
                                                        >
                                                            {remark.label}
                                                        </span>
                                                    </span>
                                                ))}
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </Section>
                </main>
            </div>
        </>
    );
}
