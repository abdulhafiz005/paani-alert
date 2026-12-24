import { Head, Link } from '@inertiajs/react';
import LeakMap from '@/components/leak-map';
import LeakPhoto from '@/components/leak-photo';
import PaaniLayout, { useLocale } from '@/layouts/paani-layout';
import { LEAK_STATUS_META, formatRelativeTime } from '@/lib/paani';
import { index as leaksIndex } from '@/routes/leaks';
import type { LeakTicket } from '@/types/paani';

interface LeakShowProps {
    ticket: LeakTicket;
}

function LeakShowContent({ ticket }: LeakShowProps) {
    const { locale } = useLocale();
    const meta = LEAK_STATUS_META[ticket.status];
    const reports = ticket.reports ?? [];

    return (
        <div className="space-y-5">
            <Link
                href={leaksIndex.url()}
                className="inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"
            >
                {locale === 'ur'
                    ? '→ تمام لیکجز پر واپس'
                    : '← Back to leak map'}
            </Link>

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div className="space-y-1">
                    <div className="flex items-center gap-2.5">
                        <h1 className="text-2xl font-semibold text-slate-900 dark:text-white">
                            {locale === 'ur'
                                ? `لیکج ٹکٹ #${ticket.id}`
                                : `Leak ticket #${ticket.id}`}
                        </h1>
                        <span
                            className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${meta.badgeClass}`}
                        >
                            {meta.label[locale]}
                        </span>
                    </div>
                    <p className="text-sm text-slate-500 dark:text-slate-400">
                        <span dir="ltr">
                            {ticket.lat.toFixed(5)}, {ticket.lng.toFixed(5)}
                        </span>{' '}
                        ·{' '}
                        {formatRelativeTime(ticket.first_seen_at, locale)}
                    </p>
                </div>

                <div className="rounded-xl bg-slate-100 px-4 py-2 text-center dark:bg-slate-800">
                    <div className="text-xl font-semibold text-slate-900 dark:text-white">
                        {ticket.report_count}
                    </div>
                    <div className="text-xs text-slate-500 dark:text-slate-400">
                        {ticket.report_count === 1
                            ? locale === 'ur'
                                ? 'رپورٹ'
                                : 'report'
                            : locale === 'ur'
                              ? 'رپورٹس'
                              : 'reports'}
                    </div>
                </div>
            </div>

            <div className="grid gap-5 lg:grid-cols-12">
                <div className="lg:col-span-5">
                    <LeakMap
                        tickets={[ticket]}
                        locale={locale}
                        center={[ticket.lat, ticket.lng]}
                        zoom={15}
                        heightClass="h-[280px] lg:h-[400px]"
                    />
                </div>

                <div className="space-y-3.5 lg:col-span-7">
                    <h2 className="text-base font-semibold text-slate-900 dark:text-white">
                        {locale === 'ur'
                            ? 'جمع کرائی گئی رپورٹس'
                            : 'Submitted reports'}
                    </h2>

                    {reports.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">
                            {locale === 'ur'
                                ? 'کوئی تصویر موجود نہیں۔'
                                : 'No photo reports attached yet.'}
                        </div>
                    ) : (
                        reports.map((report) => (
                            <article
                                key={report.id}
                                className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900"
                            >
                                <LeakPhoto
                                    src={report.photo_url}
                                    alt={
                                        locale === 'ur'
                                            ? `رپورٹ #${report.id}`
                                            : `Report #${report.id}`
                                    }
                                    locale={locale}
                                    className="h-60 w-full"
                                />
                                <div className="space-y-1 p-4">
                                    <p
                                        dir="auto"
                                        className="text-start text-sm text-slate-800 dark:text-slate-200"
                                    >
                                        {report.note ??
                                            (locale === 'ur'
                                                ? 'کوئی نوٹ نہیں لکھا گیا۔'
                                                : 'No note provided.')}
                                    </p>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        {formatRelativeTime(
                                            report.created_at,
                                            locale,
                                        )}
                                    </p>
                                </div>
                            </article>
                        ))
                    )}
                </div>
            </div>
        </div>
    );
}

export default function LeakShow(props: LeakShowProps) {
    return (
        <PaaniLayout activeTab="leaks">
            <Head title={`Leak #${props.ticket.id}`} />
            <LeakShowContent {...props} />
        </PaaniLayout>
    );
}
