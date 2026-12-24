import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import PaaniLayout, { useLocale } from '@/layouts/paani-layout';
import { getCsrfToken } from '@/lib/device';
import {
    formatKarachiDate,
    formatKarachiTime,
    formatRelativeTime,
} from '@/lib/paani';
import { TANKER_STATUS_META } from '@/lib/tanker';
import {
    deliver as deliverRoute,
    location as locationRoute,
    start as startRoute,
    stop as stopRoute,
} from '@/routes/tanker/driver';
import type { Locale, TankerTrip } from '@/types/paani';

interface TankerDriverProps {
    token: string;
    trip: TankerTrip;
}

/**
 * Minimum gap between GPS uploads; members refresh every 10 seconds.
 */
const SEND_INTERVAL_MS = 8_000;

type Notice = { type: 'error' | 'info'; message: string } | null;

function t(locale: Locale, en: string, ur: string): string {
    return locale === 'ur' ? ur : en;
}

function TankerDriverContent({ token, trip: initialTrip }: TankerDriverProps) {
    const { locale } = useLocale();
    const [trip, setTrip] = useState(initialTrip);
    const [sharing, setSharing] = useState(false);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<Notice>(null);
    const watchIdRef = useRef<number | null>(null);
    const lastSentAtRef = useRef(0);
    const busyRef = useRef(false);

    const stopWatching = useCallback((): void => {
        if (watchIdRef.current !== null) {
            navigator.geolocation.clearWatch(watchIdRef.current);
            watchIdRef.current = null;
        }

        setSharing(false);
    }, []);

    useEffect(() => stopWatching, [stopWatching]);

    const send = useCallback(
        async (
            url: string,
            body?: Record<string, number>,
        ): Promise<boolean> => {
            const csrf = getCsrfToken();
            let response: Response;

            try {
                response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        ...(csrf ? { 'X-XSRF-TOKEN': csrf } : {}),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(body ?? {}),
                });
            } catch {
                setNotice({
                    type: 'error',
                    message: t(
                        locale,
                        'No connection. Retrying with the next GPS reading…',
                        'انٹرنیٹ نہیں۔ اگلی GPS ریڈنگ پر دوبارہ کوشش ہو گی…',
                    ),
                });

                return false;
            }

            const payload = (await response.json().catch(() => null)) as {
                data?: TankerTrip;
            } | null;

            if (payload?.data) {
                setTrip(payload.data);
            }

            if (response.status === 410) {
                stopWatching();
                setTrip((current) => ({ ...current, expired: true }));
                setNotice({
                    type: 'error',
                    message: t(
                        locale,
                        'This driver link has expired. Ask the admin for a new one.',
                        'یہ ڈرائیور لنک ختم ہو چکا ہے۔ ایڈمن سے نیا لنک لیں۔',
                    ),
                });

                return false;
            }

            if (response.status === 409) {
                stopWatching();
                setNotice({
                    type: 'info',
                    message: t(
                        locale,
                        'Location sharing is off.',
                        'لوکیشن شیئرنگ بند ہے۔',
                    ),
                });

                return false;
            }

            if (response.status === 429) {
                return false;
            }

            if (!response.ok) {
                setNotice({
                    type: 'error',
                    message: t(
                        locale,
                        'Something went wrong. Please try again.',
                        'کچھ غلط ہو گیا۔ دوبارہ کوشش کریں۔',
                    ),
                });

                return false;
            }

            return true;
        },
        [locale, stopWatching],
    );

    const runOnce = async (action: () => Promise<void>): Promise<void> => {
        if (busyRef.current) {
            return;
        }

        busyRef.current = true;
        setBusy(true);

        try {
            await action();
        } finally {
            busyRef.current = false;
            setBusy(false);
        }
    };

    const handleStart = (): Promise<void> =>
        runOnce(async () => {
            if (!('geolocation' in navigator)) {
                setNotice({
                    type: 'error',
                    message: t(
                        locale,
                        'GPS is not available on this phone.',
                        'اس فون میں GPS دستیاب نہیں۔',
                    ),
                });

                return;
            }

            setNotice(null);

            if (!(await send(startRoute.url(token)))) {
                return;
            }

            lastSentAtRef.current = 0;
            setSharing(true);

            watchIdRef.current = navigator.geolocation.watchPosition(
                (position) => {
                    const now = Date.now();

                    if (now - lastSentAtRef.current < SEND_INTERVAL_MS) {
                        return;
                    }

                    lastSentAtRef.current = now;
                    void send(locationRoute.url(token), {
                        lat: Number(position.coords.latitude.toFixed(6)),
                        lng: Number(position.coords.longitude.toFixed(6)),
                    }).then((ok) => {
                        if (ok) {
                            setNotice(null);
                        }
                    });
                },
                (error) => {
                    if (error.code === error.PERMISSION_DENIED) {
                        stopWatching();
                        void send(stopRoute.url(token));
                        setNotice({
                            type: 'error',
                            message: t(
                                locale,
                                'Location permission was denied, so sharing stopped. Allow location for this site and tap Start again.',
                                'لوکیشن کی اجازت نہیں ملی، اس لیے شیئرنگ بند ہو گئی۔ اس سائٹ کو لوکیشن کی اجازت دیں اور دوبارہ شروع کریں۔',
                            ),
                        });

                        return;
                    }

                    setNotice({
                        type: 'error',
                        message: t(
                            locale,
                            'Waiting for a GPS signal…',
                            'GPS سگنل کا انتظار…',
                        ),
                    });
                },
                {
                    enableHighAccuracy: true,
                    maximumAge: 5_000,
                    timeout: 30_000,
                },
            );
        });

    const handleStop = (): Promise<void> =>
        runOnce(async () => {
            stopWatching();
            await send(stopRoute.url(token));
        });

    const handleDelivered = (): Promise<void> =>
        runOnce(async () => {
            if (
                !window.confirm(
                    t(
                        locale,
                        'Mark this tanker as delivered? Location sharing will end.',
                        'کیا ٹینکر پہنچ گیا؟ لوکیشن شیئرنگ بند ہو جائے گی۔',
                    ),
                )
            ) {
                return;
            }

            stopWatching();
            await send(deliverRoute.url(token));
        });

    const meta = TANKER_STATUS_META[trip.status];
    const areaName = locale === 'ur' ? trip.area.name_ur : trip.area.name;

    if (trip.expired) {
        return (
            <div
                role="alert"
                className="space-y-2 rounded-2xl border border-rose-200 bg-rose-50 p-5 text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-100"
            >
                <h1 className="text-lg font-semibold">
                    {t(
                        locale,
                        'This driver link has expired',
                        'یہ ڈرائیور لنک ختم ہو چکا ہے',
                    )}
                </h1>
                <p className="text-sm">
                    {t(
                        locale,
                        'Location can no longer be shared from this link. Ask the admin for a new link.',
                        'اس لنک سے اب لوکیشن شیئر نہیں ہو سکتی۔ ایڈمن سے نیا لنک لیں۔',
                    )}
                </p>
            </div>
        );
    }

    return (
        <div className="mx-auto max-w-lg space-y-5">
            <div className="space-y-2">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                        {t(locale, 'Tanker delivery', 'ٹینکر ڈیلیوری')}
                    </h1>
                    <span
                        className={`rounded-full px-2 py-0.5 text-xs font-semibold ${meta.badgeClass}`}
                    >
                        {meta.label[locale]}
                    </span>
                    {trip.is_demo && (
                        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                            {t(locale, 'Demo', 'ڈیمو')}
                        </span>
                    )}
                </div>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    {locale === 'ur'
                        ? `${trip.driver_name ?? ''} · ${areaName} · ${trip.shares_needed} حصے`
                        : `${trip.driver_name ?? ''} · ${areaName} · ${trip.shares_needed} shares`}
                </p>
                {trip.expires_at && (
                    <p className="text-xs text-slate-500 dark:text-slate-400">
                        {t(locale, 'Link valid until ', 'لنک کی میعاد: ')}
                        {`${formatKarachiDate(trip.expires_at, locale)}، ${formatKarachiTime(trip.expires_at, locale)}`}
                    </p>
                )}
                <p className="rounded-xl bg-paani-50 px-3 py-2 text-xs text-paani-900 dark:bg-paani-900/40 dark:text-paani-100">
                    {t(
                        locale,
                        'Your location is shared with this group only after you tap Start, and stops when you tap Stop or Delivered. Keep this page open while driving.',
                        'آپ کی لوکیشن صرف "شروع کریں" دبانے کے بعد اس گروپ کو دکھائی دیتی ہے، اور "روکیں" یا "پہنچ گیا" دبانے پر بند ہو جاتی ہے۔ گاڑی چلاتے وقت یہ صفحہ کھلا رکھیں۔',
                    )}
                </p>
            </div>

            {trip.status === 'delivered' ? (
                <p
                    role="status"
                    className="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-sm font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100"
                >
                    {t(
                        locale,
                        'Delivered. Thank you! Location sharing has ended.',
                        'ٹینکر پہنچ گیا۔ شکریہ! لوکیشن شیئرنگ بند ہو گئی۔',
                    )}
                </p>
            ) : (
                <div className="space-y-3">
                    <div
                        role="status"
                        aria-live="polite"
                        className="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm dark:border-slate-800 dark:bg-slate-900"
                    >
                        <span
                            className={`h-2.5 w-2.5 shrink-0 rounded-full ${sharing ? 'animate-pulse bg-emerald-500' : 'bg-slate-400'}`}
                        />
                        <span>
                            {sharing
                                ? trip.last_location_at
                                    ? `${t(locale, 'Sharing location · last sent ', 'لوکیشن شیئر ہو رہی ہے · آخری بار ')}${formatRelativeTime(trip.last_location_at, locale)}`
                                    : t(
                                          locale,
                                          'Sharing location · waiting for GPS…',
                                          'لوکیشن شیئر ہو رہی ہے · GPS کا انتظار…',
                                      )
                                : t(
                                      locale,
                                      'Location is not being shared.',
                                      'لوکیشن شیئر نہیں ہو رہی۔',
                                  )}
                        </span>
                    </div>

                    {notice && (
                        <p
                            role={notice.type === 'error' ? 'alert' : 'status'}
                            className={`rounded-xl px-4 py-3 text-sm ${notice.type === 'error' ? 'bg-rose-50 text-rose-900 dark:bg-rose-950/40 dark:text-rose-100' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'}`}
                        >
                            {notice.message}
                        </p>
                    )}

                    {sharing ? (
                        <button
                            type="button"
                            onClick={() => void handleStop()}
                            disabled={busy}
                            className="min-h-14 w-full rounded-xl border-2 border-slate-300 bg-white text-base font-semibold text-slate-800 hover:bg-slate-50 disabled:opacity-60 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"
                        >
                            {t(locale, 'Stop sharing', 'شیئرنگ روکیں')}
                        </button>
                    ) : (
                        <button
                            type="button"
                            onClick={() => void handleStart()}
                            disabled={busy}
                            className="min-h-14 w-full rounded-xl bg-paani-600 text-base font-semibold text-white hover:bg-paani-700 disabled:opacity-60"
                        >
                            {trip.status === 'on_the_way'
                                ? t(
                                      locale,
                                      'Resume sharing location',
                                      'لوکیشن دوبارہ شیئر کریں',
                                  )
                                : t(
                                      locale,
                                      'Start (share location)',
                                      'شروع کریں (لوکیشن شیئر کریں)',
                                  )}
                        </button>
                    )}

                    <button
                        type="button"
                        onClick={() => void handleDelivered()}
                        disabled={busy}
                        className="min-h-14 w-full rounded-xl bg-emerald-600 text-base font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                    >
                        {t(locale, 'Delivered', 'پہنچ گیا')}
                    </button>
                </div>
            )}
        </div>
    );
}

export default function TankerDriver(props: TankerDriverProps) {
    return (
        <PaaniLayout>
            <Head title="Tanker delivery">
                <meta name="referrer" content="no-referrer" />
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <TankerDriverContent {...props} />
        </PaaniLayout>
    );
}
