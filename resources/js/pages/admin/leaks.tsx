import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import LeakMap from '@/components/leak-map';
import { LEAK_STATUS_META, formatRelativeTime } from '@/lib/paani';
import { home, logout } from '@/routes';
import { update as updateStatus } from '@/routes/admin/leaks/status';
import { show as leaksShow } from '@/routes/leaks';
import type {
    AdminLeakTicket,
    LeakPriorityWeights,
    LeakTicketStatus,
    RankedLeakTicket,
} from '@/types/paani';

interface AdminLeaksProps {
    tickets: RankedLeakTicket[];
    recentlyResolved: AdminLeakTicket[];
    weights: LeakPriorityWeights;
}

const STATUSES: LeakTicketStatus[] = ['open', 'in_progress', 'resolved'];

function formatNumber(value: number): string {
    return Number.isInteger(value) ? String(value) : value.toFixed(2);
}

function formatDateTime(isoString: string): string {
    return new Date(isoString).toLocaleString('en-PK', {
        timeZone: 'Asia/Karachi',
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function DemoBadge() {
    return (
        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
            Demo
        </span>
    );
}

function StatusBadge({ status }: { status: LeakTicketStatus }) {
    return (
        <span
            className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${LEAK_STATUS_META[status].badgeClass}`}
        >
            {LEAK_STATUS_META[status].label.en}
        </span>
    );
}

function LastChange({ ticket }: { ticket: AdminLeakTicket }) {
    const change = ticket.last_status_change;

    if (change === null) {
        return (
            <p className="text-xs text-slate-500 dark:text-slate-400">
                Status not changed yet
            </p>
        );
    }

    return (
        <p className="text-xs text-slate-500 dark:text-slate-400">
            {LEAK_STATUS_META[change.from_status].label.en} →{' '}
            {LEAK_STATUS_META[change.to_status].label.en} by{' '}
            <span className="font-medium text-slate-700 dark:text-slate-200">
                {change.changed_by ?? 'deleted user'}
            </span>{' '}
            · {formatDateTime(change.changed_at)} PKT
        </p>
    );
}

function StatusControls({
    ticket,
    pendingTicketId,
    onChange,
}: {
    ticket: AdminLeakTicket;
    pendingTicketId: number | null;
    onChange: (ticket: AdminLeakTicket, status: LeakTicketStatus) => void;
}) {
    return (
        <div
            className="flex flex-wrap gap-1.5"
            role="group"
            aria-label={`Change status of ticket #${ticket.id}`}
        >
            {STATUSES.map((status) => {
                const isCurrent = ticket.status === status;

                return (
                    <button
                        key={status}
                        type="button"
                        disabled={isCurrent || pendingTicketId !== null}
                        aria-pressed={isCurrent}
                        onClick={() => onChange(ticket, status)}
                        className={`min-h-11 rounded-lg px-3 text-xs font-semibold transition disabled:cursor-not-allowed ${
                            isCurrent
                                ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900'
                                : 'border border-slate-300 text-slate-700 hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800'
                        }`}
                    >
                        {LEAK_STATUS_META[status].label.en}
                    </button>
                );
            })}
        </div>
    );
}

export default function AdminLeaks({
    tickets,
    recentlyResolved,
    weights,
}: AdminLeaksProps) {
    const { auth } = usePage().props;
    const [pendingTicketId, setPendingTicketId] = useState<number | null>(
        null,
    );

    const changeStatus = (
        ticket: AdminLeakTicket,
        status: LeakTicketStatus,
    ): void => {
        setPendingTicketId(ticket.id);
        router.patch(
            updateStatus.url(ticket.id),
            { status },
            {
                preserveScroll: true,
                onFinish: () => setPendingTicketId(null),
            },
        );
    };

    return (
        <div className="min-h-dvh bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
            <Head title="Leak dashboard" />

            <header className="sticky top-0 z-[1100] border-b border-slate-200/80 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
                <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-3 px-4">
                    <div className="min-w-0 leading-tight">
                        <Link
                            href={home.url()}
                            className="text-base font-semibold tracking-tight text-slate-900 dark:text-white"
                        >
                            Paani Alert
                        </Link>
                        <div className="truncate text-xs font-medium text-slate-500 dark:text-slate-400">
                            Leak dashboard · {auth.user?.name}
                        </div>
                    </div>
                    <Link
                        href={logout.url()}
                        method="post"
                        as="button"
                        className="min-h-11 shrink-0 rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Log out
                    </Link>
                </div>
            </header>

            <main className="mx-auto max-w-6xl space-y-5 px-4 py-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                        Active leak tickets
                    </h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">
                        Ranked by priority = distinct reporting devices ×{' '}
                        {formatNumber(weights.device_weight)} + whole days open
                        × {formatNumber(weights.day_weight)}. At most{' '}
                        {weights.max_devices_per_ip} devices per network count.
                    </p>
                </div>

                <div className="grid gap-5 lg:grid-cols-5">
                    <section
                        className="space-y-3 lg:col-span-3"
                        aria-label="Ranked tickets"
                    >
                        {tickets.length === 0 && (
                            <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                                No open or in-progress tickets.
                            </div>
                        )}

                        <ol className="space-y-3">
                            {tickets.map((ticket) => (
                                <li
                                    key={ticket.id}
                                    className="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="flex min-w-0 items-start gap-3">
                                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-sm font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                                #{ticket.rank}
                                            </span>
                                            <div className="min-w-0 space-y-1">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <Link
                                                        href={leaksShow.url(
                                                            ticket.id,
                                                        )}
                                                        className="inline-flex min-h-11 items-center font-semibold text-slate-900 hover:underline dark:text-white"
                                                    >
                                                        Ticket #{ticket.id}
                                                    </Link>
                                                    <StatusBadge
                                                        status={ticket.status}
                                                    />
                                                    {ticket.is_demo && (
                                                        <DemoBadge />
                                                    )}
                                                </div>
                                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                                    {ticket.report_count}{' '}
                                                    {ticket.report_count === 1
                                                        ? 'report'
                                                        : 'reports'}{' '}
                                                    · first seen{' '}
                                                    {formatRelativeTime(
                                                        ticket.first_seen_at,
                                                        'en',
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="shrink-0 text-right">
                                            <div className="text-2xl font-bold text-paani-700 tabular-nums dark:text-paani-200">
                                                {formatNumber(
                                                    ticket.priority.score,
                                                )}
                                            </div>
                                            <div className="text-[11px] font-medium text-slate-500 uppercase dark:text-slate-400">
                                                Priority
                                            </div>
                                        </div>
                                    </div>

                                    <dl className="grid grid-cols-2 gap-2 text-xs">
                                        <div className="rounded-lg bg-slate-50 px-2.5 py-2 dark:bg-slate-800/60">
                                            <dt className="text-slate-500 dark:text-slate-400">
                                                Devices
                                            </dt>
                                            <dd className="font-semibold text-slate-800 tabular-nums dark:text-slate-100">
                                                {
                                                    ticket.priority
                                                        .distinct_devices
                                                }{' '}
                                                ×{' '}
                                                {formatNumber(
                                                    ticket.priority
                                                        .device_weight,
                                                )}{' '}
                                                ={' '}
                                                {formatNumber(
                                                    ticket.priority
                                                        .device_points,
                                                )}
                                            </dd>
                                        </div>
                                        <div className="rounded-lg bg-slate-50 px-2.5 py-2 dark:bg-slate-800/60">
                                            <dt className="text-slate-500 dark:text-slate-400">
                                                Days open
                                            </dt>
                                            <dd className="font-semibold text-slate-800 tabular-nums dark:text-slate-100">
                                                {ticket.priority.days_open} ×{' '}
                                                {formatNumber(
                                                    ticket.priority.day_weight,
                                                )}{' '}
                                                ={' '}
                                                {formatNumber(
                                                    ticket.priority.day_points,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>

                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                        <StatusControls
                                            ticket={ticket}
                                            pendingTicketId={pendingTicketId}
                                            onChange={changeStatus}
                                        />
                                        <LastChange ticket={ticket} />
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </section>

                    <section
                        className="lg:col-span-2"
                        aria-label="Ticket map"
                    >
                        <div className="lg:sticky lg:top-20">
                            <LeakMap
                                tickets={tickets}
                                locale="en"
                                heightClass="h-[320px] lg:h-[calc(100dvh-7rem)]"
                            />
                        </div>
                    </section>
                </div>

                {recentlyResolved.length > 0 && (
                    <section className="space-y-3" aria-label="Recently resolved">
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                            Recently resolved
                        </h2>
                        <ul className="space-y-2">
                            {recentlyResolved.map((ticket) => (
                                <li
                                    key={ticket.id}
                                    className="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white p-3 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:bg-slate-900"
                                >
                                    <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <Link
                                                href={leaksShow.url(ticket.id)}
                                                className="inline-flex min-h-11 items-center text-sm font-semibold text-slate-900 hover:underline dark:text-white"
                                            >
                                                Ticket #{ticket.id}
                                            </Link>
                                            <StatusBadge
                                                status={ticket.status}
                                            />
                                            {ticket.is_demo && <DemoBadge />}
                                        </div>
                                        <LastChange ticket={ticket} />
                                    </div>
                                    <StatusControls
                                        ticket={ticket}
                                        pendingTicketId={pendingTicketId}
                                        onChange={changeStatus}
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </main>
        </div>
    );
}
