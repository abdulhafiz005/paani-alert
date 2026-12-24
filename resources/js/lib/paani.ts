import type {
    EstimateConfidence,
    LeakTicketStatus,
    Locale,
    SupplySignal,
} from '@/types/paani';

export function formatRelativeTime(
    isoString: string | null,
    locale: Locale,
): string {
    if (!isoString) {
        return locale === 'ur' ? 'کوئی رپورٹ نہیں' : 'No reports yet';
    }

    const date = new Date(isoString);
    const diffSeconds = Math.round((Date.now() - date.getTime()) / 1000);

    if (diffSeconds < 60) {
        return locale === 'ur' ? 'ابھی ابھی' : 'Just now';
    }

    const diffMinutes = Math.round(diffSeconds / 60);
    if (diffMinutes < 60) {
        return locale === 'ur'
            ? `${diffMinutes} منٹ پہلے`
            : `${diffMinutes}m ago`;
    }

    const diffHours = Math.round(diffMinutes / 60);
    if (diffHours < 24) {
        return locale === 'ur'
            ? `${diffHours} گھنٹے پہلے`
            : `${diffHours}h ago`;
    }

    const diffDays = Math.round(diffHours / 24);
    return locale === 'ur' ? `${diffDays} دن پہلے` : `${diffDays}d ago`;
}

export const SIGNAL_META: Record<
    SupplySignal,
    {
        label: Record<Locale, string>;
        shortLabel: Record<Locale, string>;
        badgeClass: string;
        dotClass: string;
        barClass: string;
        markerColor: string;
    }
> = {
    flowing: {
        label: { en: 'Water flowing', ur: 'پانی آ رہا ہے' },
        shortLabel: { en: 'Flowing', ur: 'آ رہا ہے' },
        badgeClass:
            'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:ring-emerald-800',
        dotClass: 'bg-emerald-500',
        barClass: 'bg-emerald-500',
        markerColor: '#059669',
    },
    dry: {
        label: { en: 'No water', ur: 'پانی نہیں ہے' },
        shortLabel: { en: 'No water', ur: 'نہیں ہے' },
        badgeClass:
            'bg-rose-50 text-rose-800 ring-1 ring-rose-200 dark:bg-rose-950/60 dark:text-rose-200 dark:ring-rose-800',
        dotClass: 'bg-rose-500',
        barClass: 'bg-rose-500',
        markerColor: '#e11d48',
    },
    mixed: {
        label: { en: 'Mixed', ur: 'ملی جلی' },
        shortLabel: { en: 'Mixed', ur: 'ملی جلی' },
        badgeClass:
            'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-800',
        dotClass: 'bg-amber-500',
        barClass: 'bg-amber-500',
        markerColor: '#d97706',
    },
    not_enough_reports: {
        label: { en: 'Not enough reports', ur: 'ناکافی رپورٹس' },
        shortLabel: { en: 'Not enough', ur: 'ناکافی' },
        badgeClass:
            'bg-slate-100 text-slate-600 ring-1 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700',
        dotClass: 'bg-slate-400',
        barClass: 'bg-slate-300',
        markerColor: '#64748b',
    },
};

export const CONFIDENCE_META: Record<
    EstimateConfidence,
    {
        label: Record<Locale, string>;
        badgeClass: string;
    }
> = {
    high: {
        label: { en: 'High confidence', ur: 'زیادہ یقین' },
        badgeClass:
            'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:ring-emerald-800',
    },
    medium: {
        label: { en: 'Medium confidence', ur: 'درمیانہ یقین' },
        badgeClass:
            'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-800',
    },
    low: {
        label: { en: 'Low confidence', ur: 'کم یقین' },
        badgeClass:
            'bg-slate-100 text-slate-700 ring-1 ring-slate-300 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600',
    },
};

export const LEAK_STATUS_META: Record<
    LeakTicketStatus,
    {
        label: Record<Locale, string>;
        badgeClass: string;
        markerColor: string;
    }
> = {
    open: {
        label: { en: 'Open', ur: 'کھلا' },
        badgeClass:
            'bg-rose-50 text-rose-800 ring-1 ring-rose-200 dark:bg-rose-950/60 dark:text-rose-200 dark:ring-rose-800',
        markerColor: '#e11d48',
    },
    in_progress: {
        label: { en: 'In progress', ur: 'کام جاری' },
        badgeClass:
            'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-800',
        markerColor: '#d97706',
    },
    resolved: {
        label: { en: 'Resolved', ur: 'حل شدہ' },
        badgeClass:
            'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:ring-emerald-800',
        markerColor: '#059669',
    },
};

const KARACHI_TIMEZONE = 'Asia/Karachi';

/**
 * Format an ISO timestamp as a Karachi-local date (e.g. "Thu 24 Dec" / "جمعرات، 24 دسمبر").
 */
export function formatKarachiDate(isoString: string, locale: Locale): string {
    return new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK' : 'en-GB', {
        timeZone: KARACHI_TIMEZONE,
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    }).format(new Date(isoString));
}

/**
 * Format an ISO timestamp as a Karachi-local clock time (e.g. "7:09 PM").
 */
export function formatKarachiTime(isoString: string, locale: Locale): string {
    return new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK' : 'en-US', {
        timeZone: KARACHI_TIMEZONE,
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(isoString));
}

/**
 * Format a Karachi-local time window, showing the date once when both ends share a day.
 */
export function formatKarachiRange(
    startIso: string,
    endIso: string,
    locale: Locale,
): string {
    const sameDay =
        formatKarachiDate(startIso, locale) ===
        formatKarachiDate(endIso, locale);
    const start = `${formatKarachiDate(startIso, locale)}، ${formatKarachiTime(startIso, locale)}`;
    const end = sameDay
        ? formatKarachiTime(endIso, locale)
        : `${formatKarachiDate(endIso, locale)}، ${formatKarachiTime(endIso, locale)}`;

    return `${start} – ${end}`;
}
