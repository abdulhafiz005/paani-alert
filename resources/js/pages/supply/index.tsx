import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { store as supplyReportsStore } from '@/actions/App/Http/Controllers/Api/SupplyReportController';
import AreaSupplyMap from '@/components/area-supply-map';
import FreeTextReport from '@/components/free-text-report';
import PaaniLayout, { useLocale } from '@/layouts/paani-layout';
import { getCsrfToken, getDeviceId } from '@/lib/device';
import {
    CONFIDENCE_META,
    SIGNAL_META,
    formatKarachiDate,
    formatKarachiRange,
    formatKarachiTime,
    formatRelativeTime,
} from '@/lib/paani';
import { home } from '@/routes';
import { area as tankerArea } from '@/routes/tanker';
import type { Area, SupplyStatus } from '@/types/paani';

interface SupplyIndexProps {
    areas: Area[];
    includeDemo: boolean;
    windowHours: number;
    cooldownMinutes: number;
    minDistinctDevices: number;
}

interface AreaFeedback {
    type: 'success' | 'error';
    message: string;
}

function SupplyContent({
    areas,
    includeDemo,
    windowHours,
    cooldownMinutes,
    minDistinctDevices,
}: SupplyIndexProps) {
    const { locale } = useLocale();
    const [search, setSearch] = useState('');
    const [selectedAreaId, setSelectedAreaId] = useState<number | null>(null);
    const [submittingKey, setSubmittingKey] = useState<string | null>(null);
    const [feedbackByArea, setFeedbackByArea] = useState<
        Record<number, AreaFeedback>
    >({});
    const inFlightAreaIds = useRef(new Set<number>());
    const selectedPanelRef = useRef<HTMLDivElement>(null);
    const [scrollToPanelToken, setScrollToPanelToken] = useState(0);

    useEffect(() => {
        if (scrollToPanelToken > 0) {
            selectedPanelRef.current?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            });
        }
    }, [scrollToPanelToken]);

    const openAreaDetails = (areaId: number): void => {
        setSelectedAreaId(areaId);
        setScrollToPanelToken((token) => token + 1);
    };

    const normalizedSearch = search.trim().toLowerCase();
    const filteredAreas = areas.filter(
        (area) =>
            normalizedSearch === '' ||
            area.name.toLowerCase().includes(normalizedSearch) ||
            area.name_ur.includes(search.trim()),
    );

    const selectedArea =
        selectedAreaId !== null
            ? (areas.find((area) => area.id === selectedAreaId) ?? null)
            : null;

    const hasDemoReports =
        includeDemo && areas.some((area) => area.summary.has_demo_reports);

    const totals = areas.reduce(
        (acc, area) => {
            acc[area.summary.signal] += 1;
            return acc;
        },
        { flowing: 0, dry: 0, mixed: 0, not_enough_reports: 0 },
    );

    const handleToggleDemo = (): void => {
        router.get(
            home.url({ query: { include_demo: includeDemo ? 0 : 1 } }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    };

    /**
     * Submit a report through the normal endpoint (cooldown and IP limits apply).
     * Returns the feedback shown, or null if a report for this area is already in flight.
     */
    const handleReport = async (
        area: Area,
        status: SupplyStatus,
    ): Promise<AreaFeedback | null> => {
        // A ref blocks repeat taps before React re-renders the disabled buttons.
        if (inFlightAreaIds.current.has(area.id)) {
            return null;
        }

        inFlightAreaIds.current.add(area.id);
        const key = `${area.id}:${status}`;
        setSubmittingKey(key);
        setFeedbackByArea((prev) => {
            const next = { ...prev };
            delete next[area.id];
            return next;
        });

        try {
            const csrfToken = getCsrfToken();
            const response = await fetch(supplyReportsStore.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Device-Id': getDeviceId(),
                    ...(csrfToken ? { 'X-XSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({
                    area_id: area.id,
                    status,
                }),
            });

            const payload = (await response.json().catch(() => null)) as {
                message?: string;
                errors?: { area_id?: string[]; status?: string[] };
            } | null;

            if (!response.ok) {
                let errorMessage: string;

                if (response.status === 429) {
                    errorMessage =
                        locale === 'ur'
                            ? 'بہت زیادہ رپورٹس۔ ایک منٹ بعد دوبارہ کوشش کریں۔'
                            : 'Too many reports. Please try again in a minute.';
                } else if (payload?.errors?.area_id && locale === 'ur') {
                    errorMessage = `آپ اس علاقے کی رپورٹ پہلے ہی دے چکے ہیں۔ دوبارہ رپورٹ کرنے کے لیے ${cooldownMinutes} منٹ انتظار کریں۔`;
                } else if (locale === 'ur') {
                    errorMessage = 'رپورٹ محفوظ نہیں ہو سکی۔ دوبارہ کوشش کریں۔';
                } else {
                    errorMessage =
                        payload?.errors?.area_id?.[0] ??
                        payload?.errors?.status?.[0] ??
                        payload?.message ??
                        'Could not save report. Please try again.';
                }

                const failure: AreaFeedback = {
                    type: 'error',
                    message: errorMessage,
                };
                setFeedbackByArea((prev) => ({ ...prev, [area.id]: failure }));
                return failure;
            }

            const success: AreaFeedback = {
                type: 'success',
                message:
                    locale === 'ur'
                        ? status === 'came'
                            ? 'شکریہ! پانی آنے کی رپورٹ درج ہو گئی۔'
                            : 'شکریہ! پانی نہ آنے کی رپورٹ درج ہو گئی۔'
                        : status === 'came'
                          ? 'Thanks! Recorded that water came.'
                          : 'Thanks! Recorded that there is no water.',
            };
            setFeedbackByArea((prev) => ({ ...prev, [area.id]: success }));

            router.reload({ only: ['areas'] });

            return success;
        } catch {
            const failure: AreaFeedback = {
                type: 'error',
                message:
                    locale === 'ur'
                        ? 'انٹرنیٹ کنکشن چیک کریں۔'
                        : 'Network error. Please check your connection.',
            };
            setFeedbackByArea((prev) => ({ ...prev, [area.id]: failure }));

            return failure;
        } finally {
            inFlightAreaIds.current.delete(area.id);
            setSubmittingKey(null);
        }
    };

    const renderReportButtons = (area: Area) => {
        const feedback = feedbackByArea[area.id];
        const isBusy =
            submittingKey === `${area.id}:came` ||
            submittingKey === `${area.id}:none`;

        return (
            <div className="space-y-2">
                <div className="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        disabled={isBusy}
                        onClick={() => void handleReport(area, 'came')}
                        className="min-h-11 rounded-xl bg-emerald-600 px-3 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700 active:scale-[0.98] disabled:opacity-60"
                    >
                        {submittingKey === `${area.id}:came`
                            ? '...'
                            : locale === 'ur'
                              ? 'پانی آیا'
                              : 'Water came'}
                    </button>
                    <button
                        type="button"
                        disabled={isBusy}
                        onClick={() => void handleReport(area, 'none')}
                        className="min-h-11 rounded-xl bg-rose-600 px-3 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-700 active:scale-[0.98] disabled:opacity-60"
                    >
                        {submittingKey === `${area.id}:none`
                            ? '...'
                            : locale === 'ur'
                              ? 'نہیں آیا'
                              : 'No water'}
                    </button>
                </div>
                {feedback && (
                    <p
                        role={feedback.type === 'error' ? 'alert' : 'status'}
                        className={`rounded-lg px-2.5 py-1.5 text-xs font-medium ${
                            feedback.type === 'success'
                                ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200'
                                : 'bg-rose-50 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200'
                        }`}
                    >
                        {feedback.message}
                    </p>
                )}
            </div>
        );
    };

    return (
        <div className="space-y-5">
            <section className="rounded-2xl bg-gradient-to-br from-paani-700 to-paani-900 p-5 text-white shadow-sm">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {locale === 'ur'
                                    ? 'آج آپ کے علاقے میں پانی آیا؟'
                                    : 'Is water flowing in your area?'}
                            </h1>
                            {hasDemoReports && (
                                <span
                                    data-testid="demo-data-badge"
                                    className="inline-flex items-center gap-1.5 rounded-full bg-amber-400 px-2.5 py-0.5 text-xs font-bold text-slate-950 shadow-xs"
                                >
                                    <span className="h-1.5 w-1.5 rounded-full bg-slate-950" />
                                    {locale === 'ur'
                                        ? 'ڈیمو ڈیٹا'
                                        : 'Demo data'}
                                </span>
                            )}
                        </div>
                        <p className="max-w-xl text-sm text-paani-100">
                            {locale === 'ur'
                                ? `پچھلے ${windowHours} گھنٹوں کی رپورٹس۔ کم از کم ${minDistinctDevices} مختلف ڈیوائسز درکار ہیں۔`
                                : `Rolling ${windowHours}-hour pulse · ${minDistinctDevices}+ devices needed for a status · ${cooldownMinutes}-minute cooldown per area.`}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={handleToggleDemo}
                        className="inline-flex min-h-11 shrink-0 items-center gap-2 self-start rounded-full bg-white/15 px-3.5 py-1.5 text-xs font-semibold text-white ring-1 ring-white/25 transition hover:bg-white/25 sm:self-auto"
                    >
                        <span
                            className={`h-2 w-2 rounded-full ${
                                includeDemo ? 'bg-amber-300' : 'bg-emerald-300'
                            }`}
                        />
                        {includeDemo
                            ? locale === 'ur'
                                ? 'ڈیمو ڈیٹا شامل ہے'
                                : 'Include demo reports'
                            : locale === 'ur'
                              ? 'صرف لائیو ڈیٹا'
                              : 'Live reports only'}
                    </button>
                </div>

                <div className="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    <div className="rounded-xl bg-white/10 px-3 py-2.5">
                        <div className="text-xs text-paani-100">
                            {locale === 'ur' ? 'پانی آ رہا ہے' : 'Flowing'}
                        </div>
                        <div className="text-xl font-semibold">
                            {totals.flowing}
                        </div>
                    </div>
                    <div className="rounded-xl bg-white/10 px-3 py-2.5">
                        <div className="text-xs text-paani-100">
                            {locale === 'ur' ? 'پانی نہیں' : 'No water'}
                        </div>
                        <div className="text-xl font-semibold">
                            {totals.dry}
                        </div>
                    </div>
                    <div className="rounded-xl bg-white/10 px-3 py-2.5">
                        <div className="text-xs text-paani-100">
                            {locale === 'ur' ? 'ملی جلی' : 'Mixed'}
                        </div>
                        <div className="text-xl font-semibold">
                            {totals.mixed}
                        </div>
                    </div>
                    <div className="rounded-xl bg-white/10 px-3 py-2.5">
                        <div className="text-xs text-paani-100">
                            {locale === 'ur' ? 'ناکافی رپورٹس' : 'Not enough'}
                        </div>
                        <div className="text-xl font-semibold">
                            {totals.not_enough_reports}
                        </div>
                    </div>
                </div>
            </section>

            <FreeTextReport areas={areas} onConfirm={handleReport} />

            <section className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-base font-semibold text-slate-900 dark:text-white">
                        {locale === 'ur'
                            ? 'کراچی علاقہ جاتی نقشہ'
                            : 'Karachi area map'}
                    </h2>
                    <span className="text-xs text-slate-500 dark:text-slate-400">
                        {locale === 'ur'
                            ? 'رپورٹ کرنے کے لیے کسی بھی علاقے کے نشان پر ٹیپ کریں'
                            : 'Tap any area marker to open its report buttons'}
                    </span>
                </div>

                <AreaSupplyMap
                    areas={areas}
                    locale={locale}
                    selectedAreaId={selectedAreaId}
                    onSelectArea={(area) => setSelectedAreaId(area.id)}
                />

                {selectedArea && (
                    <div
                        ref={selectedPanelRef}
                        data-testid="selected-area-panel"
                        className="dark:border-paani-800 scroll-mt-20 rounded-2xl border border-paani-200 bg-white p-4 shadow-sm dark:bg-slate-900"
                    >
                        <div className="mb-3 flex items-start justify-between gap-3">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="text-base font-semibold text-slate-900 dark:text-white">
                                        {locale === 'ur'
                                            ? selectedArea.name_ur
                                            : selectedArea.name}
                                    </h3>
                                    <span
                                        className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ${SIGNAL_META[selectedArea.summary.signal].badgeClass}`}
                                    >
                                        <span
                                            className={`h-1.5 w-1.5 rounded-full ${SIGNAL_META[selectedArea.summary.signal].dotClass}`}
                                        />
                                        {
                                            SIGNAL_META[
                                                selectedArea.summary.signal
                                            ].label[locale]
                                        }
                                    </span>
                                    {selectedArea.summary.has_demo_reports && (
                                        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                                            {locale === 'ur'
                                                ? 'ڈیمو ڈیٹا'
                                                : 'Demo data'}
                                        </span>
                                    )}
                                </div>
                                <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                    {selectedArea.summary.distinct_device_count}{' '}
                                    {locale === 'ur' ? 'ڈیوائسز' : 'devices'} ·{' '}
                                    {formatRelativeTime(
                                        selectedArea.summary.latest_reported_at,
                                        locale,
                                    )}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setSelectedAreaId(null)}
                                className="min-h-11 shrink-0 rounded-lg px-3 text-xs font-medium text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                            >
                                {locale === 'ur' ? 'بند کریں' : 'Close'}
                            </button>
                        </div>
                        {renderReportButtons(selectedArea)}
                        <Link
                            href={tankerArea.url(selectedArea.id)}
                            className="dark:border-paani-800 flex min-h-11 items-center justify-center rounded-lg border border-paani-200 px-3 text-sm font-semibold text-paani-700 hover:bg-paani-50 dark:text-paani-200 dark:hover:bg-paani-900/40"
                        >
                            {locale === 'ur'
                                ? 'سانجھا ٹینکر گروپ دیکھیں یا شروع کریں'
                                : 'View or start a Saanjha Tanker group'}
                        </Link>

                        {selectedArea.estimate && (
                            <div
                                data-testid="selected-area-estimate"
                                className="mt-4 space-y-3 border-t border-slate-100 pt-4 dark:border-slate-800"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h4 className="text-sm font-semibold text-slate-900 dark:text-white">
                                        {locale === 'ur'
                                            ? 'اگلی متوقع پانی کی فراہمی'
                                            : 'Next supply estimate'}
                                    </h4>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {selectedArea.estimate
                                            .uses_demo_data && (
                                            <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                                                {locale === 'ur'
                                                    ? 'ڈیمو ڈیٹا'
                                                    : 'Demo data'}
                                            </span>
                                        )}
                                        {!selectedArea.estimate.is_overdue &&
                                            selectedArea.estimate
                                                .confidence && (
                                                <span
                                                    className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${CONFIDENCE_META[selectedArea.estimate.confidence].badgeClass}`}
                                                >
                                                    {
                                                        CONFIDENCE_META[
                                                            selectedArea
                                                                .estimate
                                                                .confidence
                                                        ].label[locale]
                                                    }
                                                </span>
                                            )}
                                        {selectedArea.estimate.is_overdue && (
                                            <span className="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-bold text-rose-800 dark:bg-rose-950/70 dark:text-rose-200">
                                                {locale === 'ur'
                                                    ? 'تاخیر کا شکار'
                                                    : 'Overdue'}
                                            </span>
                                        )}
                                    </div>
                                </div>

                                {selectedArea.estimate.status ===
                                'insufficient_events' ? (
                                    <p className="rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600 dark:bg-slate-800/70 dark:text-slate-300">
                                        {locale === 'ur'
                                            ? `اندازے کے لیے کم از کم ${selectedArea.estimate.min_events} تصدیق شدہ پانی کی رپورٹس درکار ہیں (موجود: ${selectedArea.estimate.event_count})۔`
                                            : `Not enough history yet for an estimate (${selectedArea.estimate.event_count}/${selectedArea.estimate.min_events} confirmed supply events in the last 30 days).`}
                                    </p>
                                ) : (
                                    <div
                                        className={`rounded-xl px-3.5 py-3 text-sm ${
                                            selectedArea.estimate.is_overdue
                                                ? 'bg-rose-50 text-rose-900 ring-1 ring-rose-200 dark:bg-rose-950/40 dark:text-rose-100 dark:ring-rose-800'
                                                : 'bg-paani-50 text-paani-900 ring-1 ring-paani-200 dark:bg-paani-900/40 dark:text-paani-100 dark:ring-paani-700'
                                        }`}
                                    >
                                        <div className="font-semibold">
                                            {locale === 'ur' &&
                                            selectedArea.estimate
                                                .window_start_at &&
                                            selectedArea.estimate.window_end_at
                                                ? `${formatKarachiRange(
                                                      selectedArea.estimate
                                                          .window_start_at,
                                                      selectedArea.estimate
                                                          .window_end_at,
                                                      'ur',
                                                  )} (پاکستان وقت)`
                                                : selectedArea.estimate
                                                      .display_range}
                                        </div>
                                        <div className="mt-1 text-xs opacity-80">
                                            {selectedArea.estimate.is_overdue
                                                ? locale === 'ur'
                                                    ? `متوقع وقت گزر چکا اور نئی سپلائی کی رپورٹ نہیں ملی۔ اوسط وقفہ: ${selectedArea.estimate.median_gap_hours} گھنٹے (${selectedArea.estimate.event_count} واقعات)۔`
                                                    : `Expected window has passed with no new supply confirmed. Median gap: ${selectedArea.estimate.median_gap_hours}h across ${selectedArea.estimate.event_count} events (${selectedArea.estimate.timezone}).`
                                                : locale === 'ur'
                                                  ? `اوسط وقفہ: ${selectedArea.estimate.median_gap_hours} گھنٹے (${selectedArea.estimate.event_count} واقعات · پاکستان وقت)۔`
                                                  : `Based on median gap of ${selectedArea.estimate.median_gap_hours}h across ${selectedArea.estimate.event_count} events (${selectedArea.estimate.timezone}).`}
                                        </div>
                                    </div>
                                )}

                                <div className="space-y-2">
                                    <h5 className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                        {locale === 'ur'
                                            ? 'پچھلے 14 دن کی فراہمی کی تاریخ'
                                            : '14-day supply history'}
                                    </h5>

                                    {selectedArea.history_14d.length === 0 ? (
                                        <p className="text-xs text-slate-500 dark:text-slate-400">
                                            {locale === 'ur'
                                                ? 'پچھلے 14 دنوں میں کوئی تصدیق شدہ سپلائی نہیں ملی۔'
                                                : 'No confirmed supply events in the last 14 days.'}
                                        </p>
                                    ) : (
                                        <ul className="max-h-48 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-100 dark:divide-slate-800 dark:border-slate-800">
                                            {selectedArea.history_14d.map(
                                                (event) => (
                                                    <li
                                                        key={event.started_at}
                                                        className="flex items-center justify-between gap-2 px-3 py-2 text-xs"
                                                    >
                                                        <div className="flex items-center gap-2">
                                                            <span className="h-2 w-2 rounded-full bg-emerald-500" />
                                                            <span className="font-medium text-slate-800 dark:text-slate-200">
                                                                {locale === 'ur'
                                                                    ? `${formatKarachiDate(event.started_at, 'ur')} · ${formatKarachiTime(event.started_at, 'ur')}`
                                                                    : `${event.display_date} · ${event.display_time}`}
                                                            </span>
                                                        </div>
                                                        <div className="flex items-center gap-1.5">
                                                            {event.has_demo_reports && (
                                                                <span className="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                                                                    {locale ===
                                                                    'ur'
                                                                        ? 'ڈیمو'
                                                                        : 'Demo'}
                                                                </span>
                                                            )}
                                                            <span className="text-slate-500 dark:text-slate-400">
                                                                {
                                                                    event.device_count
                                                                }{' '}
                                                                {locale === 'ur'
                                                                    ? 'ڈیوائسز'
                                                                    : 'devices'}
                                                            </span>
                                                        </div>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                )}
            </section>

            <div className="flex items-center gap-3">
                <input
                    type="search"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder={
                        locale === 'ur'
                            ? 'علاقہ تلاش کریں (مثلاً کلفٹن، صدر)...'
                            : 'Search area (e.g. Clifton, Gulshan, Saddar)...'
                    }
                    className="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 focus:border-paani-500 focus:ring-2 focus:ring-paani-500/20 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                />
            </div>

            {filteredAreas.length === 0 ? (
                <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                    {locale === 'ur'
                        ? 'اس نام سے کوئی علاقہ نہیں ملا۔'
                        : 'No matching Karachi area found.'}
                </div>
            ) : (
                <div className="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                    {filteredAreas.map((area) => {
                        const signalMeta = SIGNAL_META[area.summary.signal];
                        const camePct =
                            area.summary.total_count > 0
                                ? Math.round(
                                      (area.summary.came_count /
                                          area.summary.total_count) *
                                          100,
                                  )
                                : 0;

                        return (
                            <article
                                key={area.id}
                                className={`flex flex-col justify-between gap-3.5 rounded-2xl border bg-white p-4 shadow-xs transition dark:bg-slate-900 ${
                                    area.id === selectedAreaId
                                        ? 'border-paani-500 ring-2 ring-paani-500/20'
                                        : 'border-slate-200 dark:border-slate-800'
                                }`}
                            >
                                <div className="space-y-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <h2 className="text-base font-semibold text-slate-900 dark:text-white">
                                                    {locale === 'ur'
                                                        ? area.name_ur
                                                        : area.name}
                                                </h2>
                                                {area.summary
                                                    .has_demo_reports && (
                                                    <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                                                        {locale === 'ur'
                                                            ? 'ڈیمو ڈیٹا'
                                                            : 'Demo data'}
                                                    </span>
                                                )}
                                            </div>
                                            <p
                                                lang={
                                                    locale === 'ur'
                                                        ? 'en'
                                                        : 'ur'
                                                }
                                                className="text-sm text-slate-500 dark:text-slate-400"
                                            >
                                                {locale === 'ur'
                                                    ? area.name
                                                    : area.name_ur}
                                            </p>
                                        </div>
                                        <span
                                            className={`inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ${signalMeta.badgeClass}`}
                                        >
                                            <span
                                                className={`h-1.5 w-1.5 rounded-full ${signalMeta.dotClass}`}
                                            />
                                            {signalMeta.label[locale]}
                                        </span>
                                    </div>

                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                                            <span>
                                                {locale === 'ur'
                                                    ? `${area.summary.came_count} ہاں · ${area.summary.none_count} نہیں (${area.summary.distinct_device_count} ڈیوائسز)`
                                                    : `${area.summary.came_count} came · ${area.summary.none_count} none (${area.summary.distinct_device_count} devices)`}
                                            </span>
                                            <span>
                                                {formatRelativeTime(
                                                    area.summary
                                                        .latest_reported_at,
                                                    locale,
                                                )}
                                            </span>
                                        </div>
                                        <div className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                            {area.summary.total_count > 0 && (
                                                <div
                                                    className="h-full rounded-full bg-emerald-500 transition-all"
                                                    style={{
                                                        width: `${camePct}%`,
                                                    }}
                                                />
                                            )}
                                        </div>
                                    </div>
                                </div>

                                {renderReportButtons(area)}

                                <button
                                    type="button"
                                    onClick={() => openAreaDetails(area.id)}
                                    className="min-h-11 w-full rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                >
                                    {locale === 'ur'
                                        ? 'متوقع وقت اور 14 دن کی تاریخ دیکھیں'
                                        : 'Estimate & 14-day history'}
                                </button>

                                <Link
                                    href={tankerArea.url(area.id)}
                                    className="dark:border-paani-800 flex min-h-11 w-full items-center justify-center rounded-lg border border-paani-200 px-3 py-1.5 text-xs font-semibold text-paani-700 transition hover:bg-paani-50 dark:text-paani-200 dark:hover:bg-paani-900/40"
                                >
                                    {locale === 'ur'
                                        ? 'سانجھا ٹینکر: پڑوسیوں کے ساتھ ٹینکر منگوائیں'
                                        : 'Saanjha Tanker: share a tanker with neighbours'}
                                </Link>
                            </article>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

export default function SupplyIndex(props: SupplyIndexProps) {
    return (
        <PaaniLayout activeTab="supply">
            <Head title="Supply Pulse" />
            <SupplyContent {...props} />
        </PaaniLayout>
    );
}
