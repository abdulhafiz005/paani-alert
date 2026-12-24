export type SupplyStatus = 'came' | 'none';

export type SupplySignal = 'flowing' | 'dry' | 'mixed' | 'not_enough_reports';

export type LeakTicketStatus = 'open' | 'in_progress' | 'resolved';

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

export interface Area {
    id: number;
    name: string;
    name_ur: string;
    lat: number;
    lng: number;
    summary: AreaSummary;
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
