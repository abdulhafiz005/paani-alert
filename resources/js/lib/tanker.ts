import type { Locale, TankerGroupStatus } from '@/types/paani';

export const TANKER_STATUS_META: Record<
    TankerGroupStatus,
    { label: Record<Locale, string>; badgeClass: string }
> = {
    forming: {
        label: { en: 'Looking for neighbours', ur: 'پڑوسی درکار' },
        badgeClass:
            'bg-sky-50 text-sky-800 ring-1 ring-sky-200 dark:bg-sky-950/60 dark:text-sky-200 dark:ring-sky-800',
    },
    full: {
        label: {
            en: 'Full · waiting for driver',
            ur: 'مکمل · ڈرائیور کا انتظار',
        },
        badgeClass:
            'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-800',
    },
    driver_assigned: {
        label: { en: 'Driver assigned', ur: 'ڈرائیور مقرر' },
        badgeClass:
            'bg-violet-50 text-violet-800 ring-1 ring-violet-200 dark:bg-violet-950/60 dark:text-violet-200 dark:ring-violet-800',
    },
    on_the_way: {
        label: { en: 'On the way', ur: 'راستے میں' },
        badgeClass:
            'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:ring-emerald-800',
    },
    delivered: {
        label: { en: 'Delivered', ur: 'پہنچ گیا' },
        badgeClass:
            'bg-slate-100 text-slate-700 ring-1 ring-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:ring-slate-700',
    },
};

/**
 * Format rupees with grouping, e.g. "Rs 6,500" / "6,500 روپے".
 */
export function formatRupees(amount: number, locale: Locale): string {
    const formatted = new Intl.NumberFormat('en-PK').format(amount);

    return locale === 'ur' ? `${formatted} روپے` : `Rs ${formatted}`;
}

/**
 * Show a normalized +923001234567 number as "0300 1234567".
 */
export function formatPhone(phone: string): string {
    const match = /^\+92(3\d{2})(\d{7})$/.exec(phone);

    return match ? `0${match[1]} ${match[2]}` : phone;
}

/**
 * Translate server validation messages for tanker forms into Urdu by field.
 */
export function tankerFieldError(
    field: string,
    message: string | undefined,
    locale: Locale,
): string | undefined {
    if (!message || locale === 'en') {
        return message;
    }

    if (field === 'form') {
        return message.startsWith('Too many')
            ? 'اس فون یا نیٹ ورک سے بہت زیادہ کوششیں ہوئیں۔ کچھ دیر بعد دوبارہ کوشش کریں۔'
            : 'یہ فون پہلے ہی اس گروپ میں شامل ہے۔ شامل ہوتے وقت ملنے والا نجی لنک استعمال کریں۔';
    }

    if (field === 'shares' && message.includes('already full')) {
        return 'یہ گروپ پہلے ہی مکمل ہو چکا ہے۔';
    }

    if (field === 'shares' && message.startsWith('Only')) {
        const remaining = /\d+/.exec(message)?.[0] ?? '';

        return `اس گروپ میں صرف ${remaining} حصے باقی ہیں۔`;
    }

    const byField: Record<string, string> = {
        phone: 'پاکستانی موبائل نمبر درج کریں، مثلاً 0300 1234567۔',
        name: 'اپنا نام درج کریں (زیادہ سے زیادہ 60 حروف)۔',
        lane_landmark: 'گلی یا نشانی درج کریں (3 سے 120 حروف)۔',
        shares_needed: 'کل حصوں کی درست تعداد درج کریں۔',
        total_price_pkr: 'ٹینکر کی کل قیمت درست حد میں درج کریں۔',
        shares: 'حصوں کی درست تعداد منتخب کریں۔ پڑوسیوں کے لیے کم از کم ایک حصہ چھوڑیں۔',
    };

    return byField[field] ?? message;
}

const MEMBERSHIP_STORAGE_KEY = 'paani_tanker_links';

/**
 * Private member links saved on this device, keyed by group id.
 */
export function savedTankerLinks(): Record<string, string> {
    if (typeof window === 'undefined') {
        return {};
    }

    try {
        const parsed: unknown = JSON.parse(
            window.localStorage.getItem(MEMBERSHIP_STORAGE_KEY) ?? '{}',
        );

        return parsed !== null && typeof parsed === 'object'
            ? (parsed as Record<string, string>)
            : {};
    } catch {
        return {};
    }
}

export function saveTankerLink(groupId: number, path: string): void {
    window.localStorage.setItem(
        MEMBERSHIP_STORAGE_KEY,
        JSON.stringify({ ...savedTankerLinks(), [groupId]: path }),
    );
}
