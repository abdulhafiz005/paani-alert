import { Head, Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { store as leakReportsStore } from '@/actions/App/Http/Controllers/Api/LeakReportController';
import LocationPickerMap from '@/components/location-picker-map';
import PaaniLayout, { useLocale } from '@/layouts/paani-layout';
import { getCsrfToken, getDeviceId } from '@/lib/device';
import { MAX_LEAK_PHOTO_BYTES, prepareLeakPhoto } from '@/lib/photo';
import { show as leaksShow } from '@/routes/leaks';
import type { LeakSubmissionResponse } from '@/types/paani';

interface LeakReportPageProps {
    defaultCenter: {
        lat: number;
        lng: number;
    };
    clusterRadiusMeters: number;
}

function LeakReportContent({
    defaultCenter,
    clusterRadiusMeters,
}: LeakReportPageProps) {
    const { locale } = useLocale();
    const [photo, setPhoto] = useState<File | null>(null);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const [note, setNote] = useState('');
    const [lat, setLat] = useState(defaultCenter.lat);
    const [lng, setLng] = useState(defaultCenter.lng);
    const [locating, setLocating] = useState(false);
    const [locationHint, setLocationHint] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const submittingRef = useRef(false);
    const [preparingPhoto, setPreparingPhoto] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [submitted, setSubmitted] = useState<
        LeakSubmissionResponse['data'] | null
    >(null);

    useEffect(() => {
        if (!photo) {
            setPreviewUrl(null);
            return;
        }

        const objectUrl = URL.createObjectURL(photo);
        setPreviewUrl(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [photo]);

    const handleLocate = (): void => {
        if (!navigator.geolocation) {
            setLocationHint(
                locale === 'ur'
                    ? 'آپ کے براؤزر میں GPS دستیاب نہیں۔ نقشے پر ٹیپ کریں۔'
                    : 'GPS is not available on this device. Tap the map to drop a pin.',
            );
            return;
        }

        setLocating(true);
        setLocationHint(null);

        navigator.geolocation.getCurrentPosition(
            (position) => {
                setLat(Number(position.coords.latitude.toFixed(6)));
                setLng(Number(position.coords.longitude.toFixed(6)));
                setLocating(false);
                setLocationHint(
                    locale === 'ur'
                        ? 'آپ کی لوکیشن سیٹ ہو گئی ہے۔'
                        : 'Location updated from GPS.',
                );
            },
            (error) => {
                setLocating(false);
                setLocationHint(
                    error.code === error.PERMISSION_DENIED
                        ? locale === 'ur'
                            ? 'لوکیشن کی اجازت نہیں ملی۔ نقشے پر ٹیپ کر کے جگہ منتخب کریں۔'
                            : 'Location permission was denied. Tap the map to place the pin instead.'
                        : locale === 'ur'
                          ? 'لوکیشن نہیں مل سکی۔ نقشے پر ٹیپ کر کے جگہ منتخب کریں۔'
                          : 'Could not read GPS. Tap the map to place the pin manually.',
                );
            },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    };

    const handlePhotoChange = async (file: File | null): Promise<void> => {
        setErrorMessage(null);

        if (!file) {
            setPhoto(null);
            return;
        }

        setPreparingPhoto(true);

        try {
            const prepared = await prepareLeakPhoto(file);

            if (prepared.size > MAX_LEAK_PHOTO_BYTES) {
                setPhoto(null);
                setErrorMessage(
                    locale === 'ur'
                        ? 'تصویر 5 MB سے بڑی ہے۔ کم ریزولوشن والی تصویر منتخب کریں۔'
                        : 'This photo is larger than 5 MB. Please choose a smaller photo.',
                );
                return;
            }

            setPhoto(prepared);
        } finally {
            setPreparingPhoto(false);
        }
    };

    const localizedServerError = (
        status: number,
        errors: Record<string, string[]> | undefined,
        message: string | undefined,
    ): string => {
        if (status === 413) {
            return locale === 'ur'
                ? 'تصویر بہت بڑی ہے۔ کم ریزولوشن والی تصویر منتخب کریں۔'
                : 'This photo is too large to upload. Please choose a smaller photo.';
        }

        if (status === 429) {
            return locale === 'ur'
                ? 'بہت زیادہ رپورٹس۔ ایک منٹ بعد دوبارہ کوشش کریں۔'
                : 'Too many reports. Please try again in a minute.';
        }

        if (locale === 'en') {
            const firstError = errors
                ? Object.values(errors)[0]?.[0]
                : undefined;

            return firstError ?? message ?? 'Failed to submit leak report.';
        }

        if (errors?.photo) {
            return 'تصویر قبول نہیں ہوئی۔ 5 MB تک کی JPG، PNG یا WebP تصویر منتخب کریں۔';
        }

        if (errors?.lat || errors?.lng) {
            return 'مقام کراچی کے اندر ہونا چاہیے۔';
        }

        if (errors?.note) {
            return 'نوٹ 500 حروف سے زیادہ نہیں ہو سکتا۔';
        }

        return 'رپورٹ جمع نہیں ہو سکی۔';
    };

    const handleSubmit = async (event: FormEvent): Promise<void> => {
        event.preventDefault();

        // A ref blocks repeat taps before React re-renders the disabled button.
        if (submittingRef.current || preparingPhoto) {
            return;
        }

        setErrorMessage(null);

        if (!photo) {
            setErrorMessage(
                locale === 'ur'
                    ? 'براہ کرم لیکج کی تصویر منسلک کریں۔'
                    : 'Please attach a photo of the leak.',
            );
            return;
        }

        submittingRef.current = true;
        setSubmitting(true);

        try {
            const formData = new FormData();
            formData.append('photo', photo);
            formData.append('lat', String(lat));
            formData.append('lng', String(lng));
            if (note.trim() !== '') {
                formData.append('note', note.trim());
            }

            const csrfToken = getCsrfToken();
            const response = await fetch(leakReportsStore.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Device-Id': getDeviceId(),
                    ...(csrfToken ? { 'X-XSRF-TOKEN': csrfToken } : {}),
                },
                body: formData,
            });

            const payload = (await response.json().catch(() => null)) as
                | LeakSubmissionResponse
                | {
                      message?: string;
                      errors?: Record<string, string[]>;
                  }
                | null;

            if (!response.ok) {
                const validationErrors =
                    payload && 'errors' in payload ? payload.errors : undefined;
                const fallbackMessage =
                    payload && 'message' in payload
                        ? payload.message
                        : undefined;

                setErrorMessage(
                    localizedServerError(
                        response.status,
                        validationErrors,
                        fallbackMessage,
                    ),
                );
                return;
            }

            if (payload && 'data' in payload) {
                setSubmitted(payload.data);
                setPhoto(null);
                setNote('');
            }
        } catch {
            setErrorMessage(
                locale === 'ur'
                    ? 'انٹرنیٹ کنکشن چیک کریں۔'
                    : 'Network error. Please check your connection.',
            );
        } finally {
            submittingRef.current = false;
            setSubmitting(false);
        }
    };

    if (submitted) {
        return (
            <div className="mx-auto max-w-lg rounded-2xl border border-emerald-200 bg-white p-6 text-center shadow-xs dark:border-emerald-800 dark:bg-slate-900">
                <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                    <svg
                        className="h-6 w-6"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="2.5"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M20 6 9 17l-5-5" />
                    </svg>
                </div>
                <h1 className="text-xl font-semibold text-slate-900 dark:text-white">
                    {locale === 'ur'
                        ? 'لیکج رپورٹ موصول ہو گئی'
                        : 'Leak report submitted'}
                </h1>
                <p className="mt-2 text-sm text-slate-600 dark:text-slate-300">
                    {submitted.clustered
                        ? locale === 'ur'
                            ? `آپ کی رپورٹ موجودہ ٹکٹ #${submitted.ticket.id} میں شامل کر دی گئی (کل رپورٹس: ${submitted.ticket.report_count})۔`
                            : `Grouped with nearby ticket #${submitted.ticket.id} (${submitted.ticket.report_count} total reports).`
                        : locale === 'ur'
                          ? `نیا ٹکٹ #${submitted.ticket.id} بنا دیا گیا ہے۔`
                          : `Created a new leak ticket #${submitted.ticket.id}.`}
                </p>
                <div className="mt-5 flex flex-col gap-2 sm:flex-row sm:justify-center">
                    <Link
                        href={leaksShow.url(submitted.ticket.id)}
                        className="rounded-xl bg-paani-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-paani-700"
                    >
                        {locale === 'ur' ? 'ٹکٹ دیکھیں' : 'View ticket'}
                    </Link>
                    <button
                        type="button"
                        onClick={() => setSubmitted(null)}
                        className="rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200"
                    >
                        {locale === 'ur'
                            ? 'ایک اور رپورٹ کریں'
                            : 'Report another leak'}
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div className="mx-auto max-w-2xl space-y-5">
            <div>
                <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                    {locale === 'ur'
                        ? 'پانی کی لیکج رپورٹ کریں'
                        : 'Report a leak'}
                </h1>
                <p className="text-sm text-slate-500 dark:text-slate-400">
                    {locale === 'ur'
                        ? `تصویر اپ لوڈ کریں اور نقشے پر جگہ منتخب کریں۔ ${clusterRadiusMeters} میٹر کے اندر رپورٹس خودکار طور پر ایک ساتھ جمع ہوتی ہیں۔`
                        : `Upload a photo and pin the spot. Reports within ${clusterRadiusMeters} m are automatically clustered into one ticket.`}
                </p>
            </div>

            <form
                onSubmit={(event) => void handleSubmit(event)}
                className="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <div className="space-y-2">
                    <span className="block text-sm font-semibold text-slate-900 dark:text-white">
                        {locale === 'ur' ? 'لیکج کی تصویر *' : 'Leak photo *'}
                    </span>
                    <input
                        id="leak-photo"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        capture="environment"
                        onChange={(event) =>
                            void handlePhotoChange(
                                event.target.files?.[0] ?? null,
                            )
                        }
                        className="peer sr-only"
                    />
                    <label
                        htmlFor="leak-photo"
                        className="flex min-h-12 w-full cursor-pointer items-center gap-3 overflow-hidden rounded-xl border border-slate-200 bg-slate-50 text-sm text-slate-700 peer-focus-visible:ring-2 peer-focus-visible:ring-paani-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                    >
                        <span className="flex min-h-12 shrink-0 items-center bg-paani-600 px-4 font-semibold text-white">
                            {photo
                                ? locale === 'ur'
                                    ? 'تصویر بدلیں'
                                    : 'Change photo'
                                : locale === 'ur'
                                  ? 'تصویر لیں یا منتخب کریں'
                                  : 'Take or choose photo'}
                        </span>
                        <span className="truncate pe-3">
                            {preparingPhoto
                                ? locale === 'ur'
                                    ? 'تصویر تیار ہو رہی ہے...'
                                    : 'Preparing photo...'
                                : photo
                                  ? `${photo.name} · ${(photo.size / (1024 * 1024)).toFixed(1)} MB`
                                  : locale === 'ur'
                                    ? 'کوئی تصویر منتخب نہیں'
                                    : 'No photo selected'}
                        </span>
                    </label>
                    <p className="text-xs text-slate-500 dark:text-slate-400">
                        {locale === 'ur'
                            ? 'JPG، PNG یا WebP۔ بڑی تصاویر بھیجنے سے پہلے خود چھوٹی کر دی جاتی ہیں (زیادہ سے زیادہ 5 MB)۔'
                            : 'JPG, PNG or WebP. Large photos are shrunk before upload (5 MB max).'}
                    </p>
                    {previewUrl && (
                        <img
                            src={previewUrl}
                            alt={
                                locale === 'ur'
                                    ? 'منتخب کردہ لیکج کی تصویر'
                                    : 'Selected leak preview'
                            }
                            className="mt-2 h-52 w-full rounded-xl object-cover"
                        />
                    )}
                </div>

                <div className="space-y-2.5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-sm font-semibold text-slate-900 dark:text-white">
                            {locale === 'ur'
                                ? 'مقام منتخب کریں *'
                                : 'Pin location *'}
                        </span>
                        <button
                            type="button"
                            disabled={locating}
                            onClick={handleLocate}
                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg bg-paani-50 px-3 py-1.5 text-xs font-semibold text-paani-700 transition hover:bg-paani-100 disabled:opacity-60 dark:bg-paani-900/50 dark:text-paani-100"
                        >
                            {locating
                                ? locale === 'ur'
                                    ? 'تلاش جاری...'
                                    : 'Locating...'
                                : locale === 'ur'
                                  ? 'میری GPS لوکیشن استعمال کریں'
                                  : 'Use my GPS'}
                        </button>
                    </div>

                    <LocationPickerMap
                        lat={lat}
                        lng={lng}
                        clusterRadiusMeters={clusterRadiusMeters}
                        onChange={(nextLat, nextLng) => {
                            setLat(nextLat);
                            setLng(nextLng);
                        }}
                    />

                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
                        <span dir="ltr">
                            {lat.toFixed(5)}, {lng.toFixed(5)}
                        </span>
                        <span role="status">
                            {locationHint ??
                                (locale === 'ur'
                                    ? 'پن تبدیل کرنے کے لیے نقشے پر ٹیپ کریں'
                                    : 'Tap anywhere on the map to adjust the pin')}
                        </span>
                    </div>
                </div>

                <div className="space-y-2">
                    <label
                        htmlFor="leak-note"
                        className="block text-sm font-semibold text-slate-900 dark:text-white"
                    >
                        {locale === 'ur'
                            ? 'مختصر نوٹ (اختیاری)'
                            : 'Short note (optional)'}
                    </label>
                    <textarea
                        id="leak-note"
                        rows={3}
                        maxLength={500}
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                        placeholder={
                            locale === 'ur'
                                ? 'مثلاً: مین لائن سے پانی بہہ رہا ہے...'
                                : 'e.g. Main line burst outside block corner shop...'
                        }
                        className="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-paani-500 focus:ring-2 focus:ring-paani-500/20 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                    />
                </div>

                {errorMessage && (
                    <p
                        role="alert"
                        className="rounded-xl bg-rose-50 px-3.5 py-2.5 text-sm font-medium text-rose-800 dark:bg-rose-950/60 dark:text-rose-200"
                    >
                        {errorMessage}
                    </p>
                )}

                <button
                    type="submit"
                    disabled={submitting || preparingPhoto}
                    className="min-h-12 w-full rounded-xl bg-paani-600 px-4 py-3 text-sm font-semibold text-white shadow-xs transition hover:bg-paani-700 active:scale-[0.99] disabled:opacity-60"
                >
                    {submitting
                        ? locale === 'ur'
                            ? 'بھیجا جا رہا ہے...'
                            : 'Submitting report...'
                        : locale === 'ur'
                          ? 'لیکج رپورٹ جمع کریں'
                          : 'Submit leak report'}
                </button>
            </form>
        </div>
    );
}

export default function LeakReportPage(props: LeakReportPageProps) {
    return (
        <PaaniLayout activeTab="report">
            <Head title="Report a Leak" />
            <LeakReportContent {...props} />
        </PaaniLayout>
    );
}
