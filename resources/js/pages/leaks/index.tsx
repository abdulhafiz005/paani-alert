import { Head, Link } from '@inertiajs/react';
import LeakMap from '@/components/leak-map';
import LeakPhoto from '@/components/leak-photo';
import PaaniLayout, { useLocale } from '@/layouts/paani-layout';
import { LEAK_STATUS_META, formatRelativeTime } from '@/lib/paani';
import {
    create as leaksCreate,
    index as leaksIndex,
    show as leaksShow,
} from '@/routes/leaks';
import type { LeakTicket, LeakTicketStatus } from '@/types/paani';

interface LeaksIndexProps {
    tickets: LeakTicket[];
    activeStatus: LeakTicketStatus | null;
}

function LeaksContent({ tickets, activeStatus }: LeaksIndexProps) {
    const { locale } = useLocale();

    const filters: Array<{
        value: LeakTicketStatus | null;
        label: string;
    }> = [
        { value: null, label: locale === 'ur' ? 'سب' : 'All' },
        { value: 'open', label: LEAK_STATUS_META.open.label[locale] },
        {
            value: 'in_progress',
            label: LEAK_STATUS_META.in_progress.label[locale],
        },
        {
            value: 'resolved',
            label: LEAK_STATUS_META.resolved.label[locale],
        },
    ];

    return (
        <div className="space-y-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                        {locale === 'ur' ? 'پانی کی لیکج کا نقشہ' : 'Leak Map'}
                    </h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">
                        {locale === 'ur'
                            ? 'قریبی لیکج رپورٹس خودکار طور پر ایک ٹکٹ میں جمع ہو جاتی ہیں۔'
                            : 'Nearby leak reports are grouped into a single ticket automatically.'}
                    </p>
                </div>
                <Link
                    href={leaksCreate.url()}
                    className="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-paani-600 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-paani-700"
                >
                    {locale === 'ur' ? '+ لیکج رپورٹ کریں' : '+ Report a leak'}
                </Link>
            </div>

            <div className="flex flex-wrap gap-2">
                {filters.map((filter) => {
                    const isActive = activeStatus === filter.value;
                    const href = filter.value
                        ? leaksIndex.url({ query: { status: filter.value } })
                        : leaksIndex.url();

                    return (
                        <Link
                            key={filter.value ?? 'all'}
                            href={href}
                            preserveScroll
                            className={`inline-flex min-h-11 items-center rounded-full px-4 text-xs font-semibold transition ${
                                isActive
                                    ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900'
                                    : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-100 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700'
                            }`}
                        >
                            {filter.label}
                        </Link>
                    );
                })}
            </div>

            <div className="grid gap-5 lg:grid-cols-12">
                <div className="lg:col-span-7">
                    <LeakMap tickets={tickets} locale={locale} />
                </div>

                <div className="space-y-3 lg:col-span-5">
                    {tickets.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                            {locale === 'ur'
                                ? 'اس حالت میں کوئی لیکج ٹکٹ نہیں ہے۔'
                                : 'No leak tickets match this filter yet.'}
                        </div>
                    ) : (
                        tickets.map((ticket) => {
                            const meta = LEAK_STATUS_META[ticket.status];
                            const preview = ticket.reports?.[0];

                            return (
                                <Link
                                    key={ticket.id}
                                    href={leaksShow.url(ticket.id)}
                                    className="hover:border-paani-300 flex gap-3.5 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-xs transition hover:shadow-sm dark:border-slate-800 dark:bg-slate-900 dark:hover:border-paani-700"
                                >
                                    {preview ? (
                                        <LeakPhoto
                                            src={preview.photo_url}
                                            alt={
                                                locale === 'ur'
                                                    ? `لیکج #${ticket.id}`
                                                    : `Leak #${ticket.id}`
                                            }
                                            locale={locale}
                                            className="h-20 w-20 shrink-0 rounded-xl"
                                        />
                                    ) : (
                                        <div className="flex h-20 w-20 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-xs font-medium text-slate-400 dark:bg-slate-800">
                                            #{ticket.id}
                                        </div>
                                    )}

                                    <div className="flex min-w-0 flex-1 flex-col justify-between gap-1.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <span
                                                className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${meta.badgeClass}`}
                                            >
                                                {meta.label[locale]}
                                            </span>
                                            <span className="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                                {ticket.report_count}{' '}
                                                {ticket.report_count === 1
                                                    ? locale === 'ur'
                                                        ? 'رپورٹ'
                                                        : 'report'
                                                    : locale === 'ur'
                                                      ? 'رپورٹس'
                                                      : 'reports'}
                                            </span>
                                        </div>

                                        <p
                                            dir="auto"
                                            className="line-clamp-2 text-start text-sm text-slate-700 dark:text-slate-300"
                                        >
                                            {preview?.note ??
                                                `${ticket.lat.toFixed(4)}, ${ticket.lng.toFixed(4)}`}
                                        </p>

                                        <div className="text-xs text-slate-500 dark:text-slate-400">
                                            {formatRelativeTime(
                                                ticket.first_seen_at,
                                                locale,
                                            )}
                                        </div>
                                    </div>
                                </Link>
                            );
                        })
                    )}
                </div>
            </div>
        </div>
    );
}

export default function LeaksIndex(props: LeaksIndexProps) {
    return (
        <PaaniLayout activeTab="leaks">
            <Head title="Leak Map" />
            <LeaksContent {...props} />
        </PaaniLayout>
    );
}
