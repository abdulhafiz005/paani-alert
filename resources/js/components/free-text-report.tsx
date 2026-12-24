import { useId, useRef, useState, type FormEvent } from 'react';
import { store as interpretStore } from '@/actions/App/Http/Controllers/Api/SupplyReportInterpretationController';
import { useLocale } from '@/layouts/paani-layout';
import { getCsrfToken, getDeviceId } from '@/lib/device';
import type { Area, SupplyStatus } from '@/types/paani';

const MAX_CHARACTERS = 300;
// Above the server's total Gemini budget (GEMINI_TOTAL_TIMEOUT_SECONDS, 10 s incl. one retry).
const CLIENT_TIMEOUT_MS = 12_000;

interface Feedback {
    type: 'success' | 'error';
    message: string;
}

interface FreeTextReportProps {
    areas: Area[];
    onConfirm: (area: Area, status: SupplyStatus) => Promise<Feedback | null>;
}

interface Suggestion {
    area_id: number | null;
    status: SupplyStatus | null;
    missing: Array<'area_id' | 'status'>;
}

/**
 * "Report in your own words": Gemini suggests an area and status on the server, the user
 * checks or corrects them, and only Confirm submits, through the normal report action.
 * The text stays in this component's state and is cleared after confirming.
 */
export default function FreeTextReport({
    areas,
    onConfirm,
}: FreeTextReportProps) {
    const { locale } = useLocale();
    const ur = locale === 'ur';
    const fieldId = useId();
    const [text, setText] = useState('');
    const [reading, setReading] = useState(false);
    const readingRef = useRef(false);
    const [suggestion, setSuggestion] = useState<Suggestion | null>(null);
    const [areaId, setAreaId] = useState<number | null>(null);
    const [status, setStatus] = useState<SupplyStatus | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [message, setMessage] = useState<Feedback | null>(null);

    const characterCount = Array.from(text).length;
    const sortedAreas = [...areas].sort((a, b) =>
        ur
            ? a.name_ur.localeCompare(b.name_ur, 'ur')
            : a.name.localeCompare(b.name),
    );
    const fallback = ur
        ? 'آپ کا پیغام ابھی نہیں پڑھا جا سکا۔ نیچے اپنے علاقے کے "پانی آیا" یا "نہیں آیا" بٹن استعمال کریں۔'
        : 'Could not read your message right now. Use the "Water came" or "No water" buttons for your area below.';

    const reset = (): void => {
        setSuggestion(null);
        setAreaId(null);
        setStatus(null);
    };

    const handleRead = async (
        event: FormEvent<HTMLFormElement>,
    ): Promise<void> => {
        event.preventDefault();

        if (readingRef.current || text.trim() === '') {
            return;
        }

        readingRef.current = true;
        setReading(true);
        setMessage(null);
        reset();

        const controller = new AbortController();
        const timer = window.setTimeout(
            () => controller.abort(),
            CLIENT_TIMEOUT_MS,
        );

        try {
            const csrfToken = getCsrfToken();
            const response = await fetch(interpretStore.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Device-Id': getDeviceId(),
                    ...(csrfToken ? { 'X-XSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({ text }),
                signal: controller.signal,
            });

            if (response.status === 429) {
                setMessage({
                    type: 'error',
                    message: ur
                        ? 'بہت زیادہ کوششیں۔ ایک منٹ بعد دوبارہ کوشش کریں، یا نیچے دیے گئے بٹن استعمال کریں۔'
                        : 'Too many tries. Wait a minute, or use the buttons below.',
                });
                return;
            }

            if (response.status === 422) {
                setMessage({
                    type: 'error',
                    message: ur
                        ? `چند الفاظ لکھیں (زیادہ سے زیادہ ${MAX_CHARACTERS} حروف)۔`
                        : `Write a few words (up to ${MAX_CHARACTERS} characters).`,
                });
                return;
            }

            const payload = (await response.json().catch(() => null)) as {
                data?: Suggestion;
            } | null;

            if (!response.ok || !payload?.data) {
                setMessage({ type: 'error', message: fallback });
                return;
            }

            setSuggestion(payload.data);
            setAreaId(payload.data.area_id);
            setStatus(payload.data.status);
        } catch {
            setMessage({ type: 'error', message: fallback });
        } finally {
            window.clearTimeout(timer);
            readingRef.current = false;
            setReading(false);
        }
    };

    const handleConfirm = async (): Promise<void> => {
        const area = areas.find((candidate) => candidate.id === areaId);

        if (!area || status === null || confirming) {
            return;
        }

        setConfirming(true);

        try {
            const result = await onConfirm(area, status);

            if (result === null) {
                return;
            }

            setMessage(result);

            if (result.type === 'success') {
                setText('');
                reset();
            }
        } finally {
            setConfirming(false);
        }
    };

    const statusButton = (
        value: SupplyStatus,
        label: string,
        activeClass: string,
    ) => (
        <button
            type="button"
            aria-pressed={status === value}
            onClick={() => setStatus(value)}
            className={`min-h-11 rounded-xl px-3 text-sm font-semibold transition ${
                status === value
                    ? activeClass
                    : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200'
            }`}
        >
            {label}
        </button>
    );

    return (
        <section
            aria-labelledby={`${fieldId}-heading`}
            className="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
        >
            <div className="space-y-1">
                <h2
                    id={`${fieldId}-heading`}
                    className="text-base font-semibold text-slate-900 dark:text-white"
                >
                    {ur ? 'اپنے الفاظ میں بتائیں' : 'Report in your own words'}
                </h2>
                <p className="text-xs text-slate-500 dark:text-slate-400">
                    {ur
                        ? 'اردو، رومن اردو یا انگریزی میں لکھیں، مثلاً "گلشن میں صبح سے پانی آ رہا ہے"۔ رپورٹ بھیجنے سے پہلے آپ اسے چیک کریں گے۔'
                        : 'Write in English, Urdu or Roman Urdu, e.g. "Gulshan mein subah se pani aa raha hai". You check it before anything is sent.'}
                </p>
            </div>

            <form
                onSubmit={(event) => void handleRead(event)}
                className="space-y-2"
            >
                <label htmlFor={`${fieldId}-text`} className="sr-only">
                    {ur
                        ? 'پانی کے بارے میں آپ کا پیغام'
                        : 'Your message about the water'}
                </label>
                <textarea
                    id={`${fieldId}-text`}
                    value={text}
                    onChange={(event) => {
                        setText(event.target.value);
                        reset();
                    }}
                    maxLength={MAX_CHARACTERS}
                    rows={2}
                    dir="auto"
                    aria-describedby={`${fieldId}-privacy ${fieldId}-count`}
                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-paani-500 focus:ring-2 focus:ring-paani-200 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                />
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <p
                        id={`${fieldId}-privacy`}
                        className="flex-1 rounded-lg bg-amber-50 px-2.5 py-1.5 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-100"
                    >
                        <span lang="en" dir="ltr" className="block">
                            Please don’t include names, phone numbers or your
                            house address.
                        </span>
                        <span lang="ur" dir="rtl" className="block">
                            براہِ کرم نام، فون نمبر یا گھر کا پتہ نہ لکھیں۔
                        </span>
                    </p>
                    <span
                        id={`${fieldId}-count`}
                        className="text-xs text-slate-500 tabular-nums dark:text-slate-400"
                    >
                        {characterCount}/{MAX_CHARACTERS}
                    </span>
                </div>
                <button
                    type="submit"
                    disabled={reading || text.trim() === ''}
                    className="min-h-11 w-full rounded-xl bg-paani-600 px-4 text-sm font-semibold text-white hover:bg-paani-700 disabled:opacity-60"
                >
                    {reading
                        ? ur
                            ? 'پڑھ رہے ہیں…'
                            : 'Reading…'
                        : ur
                          ? 'چیک کریں'
                          : 'Check my report'}
                </button>
            </form>

            {suggestion && (
                <div className="dark:border-paani-800 space-y-3 rounded-xl border border-paani-200 bg-paani-50/60 p-3 dark:bg-paani-900/30">
                    <p className="text-sm font-medium text-slate-800 dark:text-slate-100">
                        {suggestion.missing.length === 0
                            ? ur
                                ? 'ہم نے یہ سمجھا۔ درست ہو تو تصدیق کریں، ورنہ تبدیل کریں۔'
                                : 'This is what we understood. Confirm it, or correct it first.'
                            : ur
                              ? 'آپ کے پیغام سے سب واضح نہیں ہوا۔ باقی خود منتخب کریں؛ ہم اندازہ نہیں لگاتے۔'
                              : 'Your message didn’t make everything clear. Please choose the rest; we don’t guess.'}
                    </p>

                    <label className="block space-y-1 text-sm font-medium text-slate-700 dark:text-slate-200">
                        <span>
                            {ur ? 'علاقہ' : 'Area'}
                            {suggestion.missing.includes('area_id') && (
                                <span className="ms-1 text-xs font-normal text-amber-700 dark:text-amber-300">
                                    {ur ? '(منتخب کریں)' : '(please choose)'}
                                </span>
                            )}
                        </span>
                        <select
                            value={areaId ?? ''}
                            onChange={(event) =>
                                setAreaId(
                                    event.target.value === ''
                                        ? null
                                        : Number(event.target.value),
                                )
                            }
                            className="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                        >
                            <option value="">
                                {ur
                                    ? '— علاقہ منتخب کریں —'
                                    : '— Choose your area —'}
                            </option>
                            {sortedAreas.map((area) => (
                                <option key={area.id} value={area.id}>
                                    {ur ? area.name_ur : area.name}
                                </option>
                            ))}
                        </select>
                    </label>

                    <fieldset className="space-y-1">
                        <legend className="text-sm font-medium text-slate-700 dark:text-slate-200">
                            {ur ? 'پانی' : 'Water'}
                            {suggestion.missing.includes('status') && (
                                <span className="ms-1 text-xs font-normal text-amber-700 dark:text-amber-300">
                                    {ur ? '(منتخب کریں)' : '(please choose)'}
                                </span>
                            )}
                        </legend>
                        <div className="grid grid-cols-2 gap-2">
                            {statusButton(
                                'came',
                                ur ? 'پانی آیا' : 'Water came',
                                'bg-emerald-600 text-white',
                            )}
                            {statusButton(
                                'none',
                                ur ? 'نہیں آیا' : 'No water',
                                'bg-rose-600 text-white',
                            )}
                        </div>
                    </fieldset>

                    <div className="flex gap-2">
                        <button
                            type="button"
                            onClick={() => void handleConfirm()}
                            disabled={
                                areaId === null || status === null || confirming
                            }
                            className="min-h-11 flex-1 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50 dark:bg-white dark:text-slate-900"
                        >
                            {confirming
                                ? '…'
                                : ur
                                  ? 'تصدیق کریں اور رپورٹ بھیجیں'
                                  : 'Confirm & report'}
                        </button>
                        <button
                            type="button"
                            onClick={reset}
                            className="min-h-11 rounded-xl border border-slate-300 px-3 text-sm font-medium text-slate-600 dark:border-slate-700 dark:text-slate-300"
                        >
                            {ur ? 'منسوخ' : 'Cancel'}
                        </button>
                    </div>
                </div>
            )}

            {message && (
                <p
                    role={message.type === 'error' ? 'alert' : 'status'}
                    className={`rounded-lg px-3 py-2 text-sm font-medium ${
                        message.type === 'success'
                            ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200'
                            : 'bg-rose-50 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200'
                    }`}
                >
                    {message.message}
                </p>
            )}
        </section>
    );
}
