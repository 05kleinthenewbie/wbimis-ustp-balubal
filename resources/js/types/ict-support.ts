export type JobRequestStatus =
    | 'incoming'
    | 'needs_info'
    | 'evaluated'
    | 'assigned'
    | 'in_progress'
    | 'completed'
    | 'pending_verification'
    | 'reopened'
    | 'verified'
    | 'report_pending'
    | 'repair_approved'
    | 'closed'
    | 'rejected';

export type JobRequestPriority = 'urgent' | 'high' | 'medium' | 'low';

export type RequestChannel = 'portal' | 'phone' | 'email' | 'walk_in';

export type IctServiceTypeOption = {
    id: number;
    category_id: number;
    name: string;
    default_action: string | null;
    requires_repair_report: boolean;
    student_eligible: boolean;
};

export type IctServiceCategoryOption = {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    service_types?: IctServiceTypeOption[];
};

export type CampusOption = {
    id: number;
    code: string;
    name: string;
    is_default: boolean;
};

export type DepartmentOption = {
    id: number;
    name: string;
};

export type InventoryAssetOption = {
    id: number;
    property_no: string;
    item_name: string;
    brand: string | null;
    model: string | null;
    serial_no: string | null;
    condition: string;
    status: string;
    campus_id: number | null;
};

export type DpmFormMetadata = {
    doc_code: string;
    revision_no: string;
    effective_date: string;
};

export type SlaReferenceConfig = {
    response_hours: number;
    work_start_hour: number;
    work_end_hour: number;
    working_days: number[];
    replacement_threshold_days: number;
    resolution_hours: Record<string, number>;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type PaginatedResponse<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: PaginationLink[];
};

export type JobRequestServiceLine = {
    id: number;
    category_id?: number | null;
    category_name: string | null;
    service_type_name: string | null;
    action_requested: string | null;
    quantity: number;
    other_specification?: string | null;
    requires_repair_report?: boolean;
};

export type JobRequestSummary = {
    id: number;
    form_number: string;
    status: JobRequestStatus | string;
    priority_level: JobRequestPriority | string | null;
    suggested_priority: JobRequestPriority | string | null;
    is_urgent: boolean;
    affects_entire_department: boolean;
    is_repair_request: boolean;
    problem_description: string;
    location: string | null;
    request_channel: RequestChannel | string;
    requested_at: string | null;
    response_due_at: string | null;
    responded_at: string | null;
    is_response_overdue: boolean;
    is_resolution_overdue: boolean;
    requester: {
        id: number;
        name: string;
    } | null;
    department: {
        id: number;
        name: string;
    } | null;
    campus: {
        id: number;
        name: string;
    } | null;
    assigned_staff: {
        id: number;
        name: string;
        expertise: string | null;
    } | null;
    services: JobRequestServiceLine[];
    can: {
        view: boolean;
        resubmit: boolean;
        cancel: boolean;
    };
};

export type JobRequestAttachmentEntry = {
    id: number;
    original_name: string;
    mime_type: string | null;
    file_size: number;
    uploaded_by_name?: string | null;
    created_at?: string | null;
    download_url: string;
};

export type JobRequestLogEntry = {
    id: number;
    log_type: string;
    from_status: string | null;
    to_status: string | null;
    remarks: string;
    remote_tool_used: string | null;
    actor_name: string;
    created_at: string | null;
};

export type JobRequestLinkedItemEntry = {
    id: number;
    inventory_item_id: number;
    reported_issue: string | null;
    inventory_item: {
        id: number;
        property_no: string;
        item_name: string;
        brand?: string | null;
        model?: string | null;
        serial_no?: string | null;
        condition: string;
    } | null;
};

export type TechnicalReportSummary = {
    id: number;
    report_number: string;
    repair_outcome: string;
    approval_status: string;
    diagnostic_summary: string;
    recommendation: string;
    approver_remarks: string | null;
    submitted_by_name: string | null;
    approver_name: string | null;
    submitted_at: string | null;
    reviewed_at: string | null;
};

export type JobRequestDetail = {
    id: number;
    form_number: string;
    doc_code: string;
    revision_no: string;
    effective_date: string;
    status: JobRequestStatus | string;
    request_channel: RequestChannel | string;
    location: string | null;
    problem_description: string;
    affects_entire_department: boolean;
    is_repair_request: boolean;
    is_urgent: boolean;
    suggested_priority: string | null;
    priority_level: string | null;
    priority_basis: string | null;
    info_requested_note: string | null;
    rejection_reason: string | null;
    requested_at: string | null;
    response_due_at: string | null;
    responded_at: string | null;
    evaluated_at: string | null;
    assigned_at: string | null;
    resolution_due_at: string | null;
    out_of_commission_since: string | null;
    needs_temp_replacement: boolean;
    replacement_issued_at: string | null;
    remote_support_requested: boolean;
    remote_support_permitted: boolean;
    remote_support_permitted_at: string | null;
    staff_findings: string | null;
    recommendation: string | null;
    completed_at: string | null;
    requester_verified: boolean | null;
    verification_remarks: string | null;
    verified_at: string | null;
    rating: number | null;
    feedback_comment: string | null;
    closed_at: string | null;
    is_response_overdue: boolean;
    is_resolution_overdue: boolean;
    qualifies_for_temp_replacement: boolean;
    requester: {
        id: number;
        name: string;
        email: string | null;
        contact: string | null;
        role_label: string;
        program_or_department: string | null;
    } | null;
    campus: {
        id: number;
        name: string;
    } | null;
    department: {
        id: number;
        name: string;
    } | null;
    received_by: { name: string } | null;
    evaluated_by: { name: string } | null;
    assigned_staff: {
        id: number;
        name: string;
        expertise: string | null;
    } | null;
    closed_by: { name: string } | null;
    replacement_item: {
        id: number;
        property_no: string;
        item_name: string;
    } | null;
    services: JobRequestServiceLine[];
    items: JobRequestLinkedItemEntry[];
    attachments: JobRequestAttachmentEntry[];
    logs: JobRequestLogEntry[];
    technical_reports: TechnicalReportSummary[];
};

export type IncomingJobRequestItem = {
    id: number;
    form_number: string;
    status: JobRequestStatus | string;
    suggested_priority: string | null;
    priority_level: string | null;
    priority_basis: string | null;
    is_urgent: boolean;
    affects_entire_department: boolean;
    is_repair_request: boolean;
    request_channel: string;
    problem_description: string;
    location: string | null;
    info_requested_note: string | null;
    requested_at: string | null;
    response_due_at: string | null;
    responded_at: string | null;
    is_response_overdue: boolean;
    requester: {
        id: number;
        name: string;
        email: string;
    } | null;
    department: {
        id: number;
        name: string;
    } | null;
    campus: {
        id: number;
        name: string;
    } | null;
    received_by: { name: string } | null;
    services: JobRequestServiceLine[];
    can: {
        acknowledge: boolean;
        requestInfo: boolean;
        evaluatePriority: boolean;
        reject: boolean;
    };
};

export type EvaluationQueueItem = {
    id: number;
    queue_position: number;
    form_number: string;
    status: JobRequestStatus | string;
    suggested_priority: string;
    suggested_basis: string;
    priority_level: string | null;
    priority_basis: string | null;
    is_urgent: boolean;
    affects_entire_department: boolean;
    is_repair_request: boolean;
    problem_description: string;
    location: string | null;
    request_channel: string;
    requested_at: string | null;
    response_due_at: string | null;
    responded_at: string | null;
    evaluated_at: string | null;
    out_of_commission_since: string | null;
    needs_temp_replacement: boolean;
    is_response_overdue: boolean;
    qualifies_for_temp_replacement: boolean;
    requester: {
        id: number;
        name: string;
        email: string;
        contact: string | null;
    } | null;
    department: { name: string } | null;
    campus: { name: string } | null;
    evaluated_by: { name: string } | null;
    services: JobRequestServiceLine[];
    items: JobRequestLinkedItemEntry[];
    attachments: JobRequestAttachmentEntry[];
    can: {
        evaluatePriority: boolean;
        reject: boolean;
    };
};

export type TechnicalStaffOption = {
    id: number;
    name: string;
    email: string;
    expertise: string | null;
    department: string | null;
    campus_name?: string | null;
    role_label: string;
    active_tasks_count: number;
};

export type StaffAssignmentQueueItem = {
    id: number;
    form_number: string;
    status: string;
    priority_level: string | null;
    priority_basis: string | null;
    is_urgent: boolean;
    affects_entire_department: boolean;
    is_repair_request: boolean;
    problem_description: string;
    location: string | null;
    requested_at: string | null;
    resolution_due_at: string | null;
    is_resolution_overdue: boolean;
    assigned_staff_id: number | null;
    requester: { id: number; name: string } | null;
    department: { name: string } | null;
    campus: { name: string } | null;
    assigned_staff: {
        id: number;
        name: string;
        expertise: string | null;
    } | null;
    services: JobRequestServiceLine[];
};

export type TechnicalServiceQueueItem = {
    id: number;
    form_number: string;
    status: string;
    priority_level: string | null;
    is_urgent: boolean;
    affects_entire_department: boolean;
    is_repair_request: boolean;
    problem_description: string;
    location: string | null;
    assigned_at: string | null;
    resolution_due_at: string | null;
    is_resolution_overdue: boolean;
    needs_temp_replacement: boolean;
    requester: { id: number; name: string } | null;
    department: { name: string } | null;
    campus: { name: string } | null;
    assigned_staff: {
        id: number;
        name: string;
        expertise: string | null;
    } | null;
    services: JobRequestServiceLine[];
    items_count: number;
};

export type DefectiveRecordSummary = {
    id: number;
    damage_description: string;
    repair_status: string;
    date_reported: string | null;
};

export type WorkspaceLinkedItem = {
    id: number;
    inventory_item_id: number;
    reported_issue: string | null;
    allowed_transitions: string[];
    inventory_item: {
        id: number;
        property_no: string;
        item_name: string;
        brand: string | null;
        model: string | null;
        serial_no: string | null;
        condition: string;
        status: string;
    } | null;
    defective_records: DefectiveRecordSummary[];
};

export type TechnicalServiceLogItem = {
    id: number;
    log_type: string;
    from_status: string | null;
    to_status: string | null;
    remarks: string;
    remote_tool_used: string | null;
    service_performed_at: string | null;
    diagnosis: string | null;
    troubleshooting_steps: string | null;
    actions_taken: string | null;
    parts_used: string | null;
    condition_before: string | null;
    condition_after: string | null;
    service_outcome: string | null;
    recommendations: string | null;
    actor_name: string;
    inventory_item: {
        id: number;
        property_no: string;
        item_name: string;
    } | null;
    attachments: JobRequestAttachmentEntry[];
    created_at: string | null;
};

export type TechnicalReportSummaryItem = {
    id: number;
    report_number: string;
    revision_no: number;
    repair_outcome: string;
    approval_status: string;
    diagnostic_summary: string;
    recommendation: string;
    submitted_at: string | null;
    reviewed_at: string | null;
    job_request: {
        id: number;
        form_number: string;
        status: string;
        requester_name: string | null;
    } | null;
    submitted_by: { id: number; name: string } | null;
    inventory_item: {
        id: number;
        property_no: string;
        item_name: string;
        condition: string;
    } | null;
    approver: { name: string } | null;
};

export type EligibleRepairRequestOption = {
    id: number;
    form_number: string;
    status: string;
    requester_name: string;
    problem_description: string;
    items: {
        inventory_item_id: number;
        property_no: string | null;
        item_name: string | null;
        condition: string | null;
    }[];
};

export type TechnicalReportDetail = {
    id: number;
    report_number: string;
    revision_no: number;
    service_dates: string | null;
    diagnostic_summary: string;
    work_performed: string | null;
    parts_used: string | null;
    equipment_condition: string | null;
    recommendation: string;
    repair_outcome: string;
    approval_status: string;
    approver_remarks: string | null;
    submitted_at: string | null;
    reviewed_at: string | null;
    is_finalized: boolean;
    submitted_by: {
        id: number;
        name: string;
        expertise: string | null;
    } | null;
    approver: { name: string } | null;
    inventory_item: {
        id: number;
        property_no: string;
        item_name: string;
        brand: string | null;
        model: string | null;
        serial_no: string | null;
        condition: string;
    } | null;
    previous_report: {
        id: number;
        report_number: string;
        revision_no: number;
        approval_status: string;
    } | null;
    revisions: {
        id: number;
        report_number: string;
        revision_no: number;
        approval_status: string;
        submitted_by_name: string;
        submitted_at: string | null;
    }[];
    attachments: JobRequestAttachmentEntry[];
    audit_logs: {
        id: number;
        action_taken: string;
        details: string | null;
        actor_name: string;
        action_date: string | null;
    }[];
};

export type IctDashboardKpis = {
    total_requests: number;
    pending_requests: number;
    awaiting_evaluation: number;
    awaiting_assignment: number;
    in_progress: number;
    awaiting_verification: number;
    completed_requests: number;
    closed_requests: number;
    repair_approval_pending: number;
    overdue_requests: number;
    approaching_sla: number;
    equipment_under_repair: number;
    defective_linked_equipment: number;
};

export type IctDashboardWatchlistItem = {
    id: number;
    form_number: string;
    status: string;
    priority_level: string | null;
    requester_name: string;
    department_name: string | null;
    sla_status: string;
    elapsed_working_hours: number;
    remaining_working_hours: number;
    is_overdue: boolean;
    is_approaching: boolean;
    needs_temp_replacement: boolean;
    due_at: string | null;
};

export type IctDashboardProps = {
    roleScope: 'admin' | 'technician' | 'requester';
    campusName?: string | null;
    kpis: IctDashboardKpis;
    charts: {
        byStatus: { status: string; count: number }[];
        byCategory: { name: string; count: number }[];
        byDepartment: { name: string; count: number }[];
        monthlyTrends: {
            month: string;
            submitted: number;
            completed: number;
            closed: number;
        }[];
        technicianWorkload: {
            id: number;
            name: string;
            expertise: string | null;
            active: number;
            completed: number;
        }[];
    };
    slaWatchlist: IctDashboardWatchlistItem[];
    can: {
        viewIncoming: boolean;
        evaluatePriority: boolean;
        assignStaff: boolean;
        approveRepairs: boolean;
        viewTechnicalServices: boolean;
        viewReports: boolean;
    };
};

export type RepairApprovalItem = {
    id: number;
    report_number: string;
    revision_no: number;
    service_dates: string | null;
    diagnostic_summary: string;
    work_performed: string | null;
    parts_used: string | null;
    equipment_condition: string | null;
    recommendation: string;
    repair_outcome: string;
    approval_status: string;
    approver_remarks: string | null;
    is_finalized: boolean;
    submitted_at: string | null;
    reviewed_at: string | null;
    submitted_by: {
        id: number;
        name: string;
        expertise: string | null;
    } | null;
    approver: { name: string } | null;
    previous_report: {
        id: number;
        report_number: string;
        revision_no: number;
        approval_status: string;
    } | null;
    inventory_item: {
        id: number;
        property_no: string;
        item_name: string;
        brand: string | null;
        model: string | null;
        serial_no: string | null;
        condition: string;
    } | null;
    job_request: {
        id: number;
        form_number: string;
        status: string;
        requester_name: string | null;
        department_name: string | null;
        defective_records: {
            id: number;
            damage_description: string;
            repair_status: string;
        }[];
    } | null;
    attachments: JobRequestAttachmentEntry[];
    can: {
        approve: boolean;
    };
};

export type VerificationFeedbackItem = {
    id: number;
    form_number: string;
    status: string;
    is_repair_request: boolean;
    has_approved_report: boolean;
    problem_description: string;
    staff_findings: string | null;
    recommendation: string | null;
    completed_at: string | null;
    requester_verified: boolean | null;
    verified_at: string | null;
    verification_remarks: string | null;
    rating: number | null;
    feedback_comment: string | null;
    closed_at: string | null;
    requester: { id: number; name: string } | null;
    department: { name: string } | null;
    assigned_staff: {
        id: number;
        name: string;
        expertise: string | null;
    } | null;
    closed_by: { name: string } | null;
    verification_history: {
        id: number;
        log_type: string;
        from_status: string | null;
        to_status: string | null;
        remarks: string | null;
        actor_name: string;
        created_at: string | null;
    }[];
    can: {
        verifyAndRate: boolean;
        close: boolean;
    };
};

export type ClosedRequestItem = {
    id: number;
    form_number: string;
    status: string;
    priority_level: string | null;
    problem_description: string;
    rating: number | null;
    feedback_comment: string | null;
    requested_at: string | null;
    closed_at: string | null;
    requester: { name: string } | null;
    department: { name: string } | null;
    assigned_staff: { name: string } | null;
    closed_by: { name: string } | null;
    services: {
        id: number;
        service_type_name: string | null;
    }[];
};

export type IctSupportReportData = {
    generatedAt: string;
    campusScopeName?: string | null;
    filters: {
        date_from: string;
        date_to: string;
        category_id: string;
        department_id: string;
        status: string;
    };
    summary: {
        total_requests: number;
        closed_requests: number;
        repair_requests: number;
        sla_compliance_rate: number;
        sla_within: number;
        sla_overdue: number;
        sla_approaching: number;
        avg_response_working_hours: number;
        average_rating: number | null;
        rated_count: number;
        temp_replacements: number;
    };
    breakdowns: {
        byStatus: { label: string; count: number }[];
        byDepartment: { label: string; count: number }[];
        byCategory: { label: string; count: number }[];
    };
    technicianWorkload: {
        name: string;
        assigned: number;
        active: number;
        completed: number;
    }[];
    defectiveSummary: {
        id: number;
        form_number: string | null;
        property_no: string | null;
        item_name: string | null;
        condition: string | null;
        repair_status: string;
        damage_description: string;
        date_reported: string | null;
    }[];
    repairApprovalHistory: {
        id: number;
        report_number: string;
        revision_no: number;
        form_number: string | null;
        equipment: string;
        repair_outcome: string;
        approval_status: string;
        submitted_by: string;
        approver: string | null;
        submitted_at: string | null;
        reviewed_at: string | null;
    }[];
    monthlyStats: {
        period: string;
        submitted: number;
        completed: number;
        closed: number;
    }[];
    annualStats: {
        year: string;
        submitted: number;
        completed: number;
        closed: number;
    }[];
    isAdmin: boolean;
};
