export type SupplyStatus = 'came' | 'none';

export type SupplySignal = 'flowing' | 'dry' | 'mixed' | 'not_enough_reports';

export type LeakTicketStatus = 'open' | 'in_progress' | 'resolved';

export type EstimateStatus = 'insufficient_events' | 'estimated' | 'overdue';

export type EstimateConfidence = 'high' | 'medium' | 'low';

export type Locale = 'en' | 'ur';

export interface AreaSummary {
    came_count: number;
    none_count: number;
    total_count: number;
    effective_came_count: number;
    effective_none_count: number;
    distinct_device_count: number;
    has_demo_reports: boolean;
    signal: SupplySignal;
    latest_status: SupplyStatus | null;
    latest_reported_at: string | null;
}

export interface SupplyEstimate {
    status: EstimateStatus;
    confidence: EstimateConfidence | null;
    event_count: number;
    min_events: number;
    median_gap_hours: number | null;
    variability: number | null;
    latest_event_at: string | null;
    latest_event_local: string | null;
    window_start_at: string | null;
    window_end_at: string | null;
    window_start_local: string | null;
    window_end_local: string | null;
    display_range: string | null;
    display_range_ur: string | null;
    timezone: string;
    is_overdue: boolean;
    uses_demo_data: boolean;
}

export interface SupplyHistoryEvent {
    started_at: string;
    ended_at: string;
    started_at_local: string;
    display_date: string;
    display_time: string;
    device_count: number;
    has_demo_reports: boolean;
}

export interface Area {
    id: number;
    name: string;
    name_ur: string;
    lat: number;
    lng: number;
    summary: AreaSummary;
    estimate: SupplyEstimate | null;
    history_14d: SupplyHistoryEvent[];
}

export interface SupplyReport {
    id: number;
    area_id: number;
    status: SupplyStatus;
    reported_at: string;
    is_demo: boolean;
}

export interface LeakReport {
    id: number;
    leak_ticket_id: number;
    photo_url: string;
    note: string | null;
    lat: number;
    lng: number;
    created_at: string | null;
}

export interface LeakTicket {
    id: number;
    lat: number;
    lng: number;
    status: LeakTicketStatus;
    report_count: number;
    first_seen_at: string;
    reports?: LeakReport[];
}

export interface LeakSubmissionResponse {
    data: {
        clustered: boolean;
        ticket: LeakTicket;
        report: LeakReport;
    };
}

export interface LeakPriorityBreakdown {
    score: number;
    distinct_devices: number;
    device_weight: number;
    device_points: number;
    days_open: number;
    day_weight: number;
    day_points: number;
}

export interface LeakStatusChange {
    from_status: LeakTicketStatus;
    to_status: LeakTicketStatus;
    changed_at: string;
    changed_by: string | null;
}

export interface AdminLeakTicket extends LeakTicket {
    is_demo: boolean;
    last_status_change: LeakStatusChange | null;
}

export interface RankedLeakTicket extends AdminLeakTicket {
    rank: number;
    priority: LeakPriorityBreakdown;
}

export interface LeakPriorityWeights {
    device_weight: number;
    day_weight: number;
    max_devices_per_ip: number;
}
