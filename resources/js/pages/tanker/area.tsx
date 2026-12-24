import { Form, Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PaaniLayout, { useLocale } from '@/layouts/paani-layout';
import { getDeviceId } from '@/lib/device';
import { formatRelativeTime } from '@/lib/paani';
import {
    TANKER_STATUS_META,
    formatRupees,
    savedTankerLinks,
    tankerFieldError,
} from '@/lib/tanker';
import { home } from '@/routes';
import { store as storeGroup } from '@/routes/tanker/groups';
import { store as storeMember } from '@/routes/tanker/members';
import type { Locale, PublicTankerGroup } from '@/types/paani';

interface TankerAreaProps {
    area: {
        id: number;
        name: string;
        name_ur: string;
    };
    groups: PublicTankerGroup[];
    limits: {
        min_shares: number;
        max_shares: number;
        min_total_price_pkr: number;
        max_total_price_pkr: number;
    };
}

const inputClass =
    'min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-paani-500 focus:ring-2 focus:ring-paani-200 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white';

const labelClass =
    'block space-y-1 text-sm font-medium text-slate-700 dark:text-slate-200';

function FieldError({
    field,
    message,
    locale,
}: {
    field: string;
    message: string | undefined;
    locale: Locale;
}) {
    const text = tankerFieldError(field, message, locale);

    if (!text) {
        return null;
    }

    return (
        <p
            role="alert"
            className="text-xs font-medium text-rose-700 dark:text-rose-300"
        >
            {text}
        </p>
    );
}

function DemoBadge({ locale }: { locale: Locale }) {
    return (
        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
            {locale === 'ur' ? 'ڈیمو' : 'Demo'}
        </span>
    );
}

function MemberFields({
    locale,
    errors,
    maxShares,
}: {
    locale: Locale;
    errors: Record<string, string | undefined>;
    maxShares: number;
}) {
    return (
        <>
            <label className={labelClass}>
                <span>{locale === 'ur' ? 'آپ کا نام' : 'Your name'}</span>
                <input
                    name="name"
                    required
                    maxLength={60}
                    autoComplete="name"
                    className={inputClass}
                />
                <FieldError
                    field="name"
                    message={errors.name}
                    locale={locale}
                />
            </label>
            <label className={labelClass}>
                <span>{locale === 'ur' ? 'موبائل نمبر' : 'Mobile number'}</span>
                <input
                    name="phone"
                    type="tel"
                    inputMode="tel"
                    required
                    dir="ltr"
                    autoComplete="tel"
                    placeholder="0300 1234567"
                    className={inputClass}
                />
                <FieldError
                    field="phone"
                    message={errors.phone}
                    locale={locale}
                />
            </label>
            <label className={labelClass}>
                <span>{locale === 'ur' ? 'آپ کے حصے' : 'Your shares'}</span>
                <input
                    name="shares"
                    type="number"
                    inputMode="numeric"
                    min={1}
                    max={Math.max(1, maxShares)}
                    defaultValue={1}
                    required
                    className={inputClass}
                />
                <FieldError
                    field="shares"
                    message={errors.shares}
                    locale={locale}
                />
            </label>
        </>
    );
}

function GroupCard({
    group,
    savedLink,
}: {
    group: PublicTankerGroup;
    savedLink: string | undefined;
}) {
    const { locale } = useLocale();
    const [joining, setJoining] = useState(false);
    const remaining = Math.max(0, group.shares_needed - group.shares_taken);
    const percent = Math.min(
        100,
        Math.round(
            (group.shares_taken / Math.max(1, group.shares_needed)) * 100,
        ),
    );
    const meta = TANKER_STATUS_META[group.status];

    return (
        <li className="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className="font-semibold text-slate-900 dark:text-white">
                        {locale === 'ur'
                            ? `گروپ #${group.id}`
                            : `Group #${group.id}`}
                    </span>
                    <span
                        className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${meta.badgeClass}`}
                    >
                        {meta.label[locale]}
                    </span>
                    {group.is_demo && <DemoBadge locale={locale} />}
                </div>
                <span className="text-xs text-slate-500 dark:text-slate-400">
                    {formatRelativeTime(group.created_at, locale)}
                </span>
            </div>

            <div className="space-y-1.5">
                <div className="flex justify-between text-xs font-medium text-slate-600 dark:text-slate-300">
                    <span>
                        {locale === 'ur'
                            ? `${group.shares_taken} / ${group.shares_needed} حصے بھر گئے`
                            : `${group.shares_taken} of ${group.shares_needed} shares taken`}
                    </span>
                    <span>
                        {locale === 'ur'
                            ? `${group.member_count} گھرانے`
                            : `${group.member_count} ${group.member_count === 1 ? 'household' : 'households'}`}
                    </span>
                </div>
                <div className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                    <div
                        className="h-full rounded-full bg-paani-500"
                        style={{ width: `${percent}%` }}
                    />
                </div>
            </div>

            <p className="text-sm text-slate-700 dark:text-slate-200">
                <span className="font-semibold">
                    {locale === 'ur'
                        ? `تقریباً ${formatRupees(group.cost_per_share, locale)} فی حصہ`
                        : `About ${formatRupees(group.cost_per_share, locale)} per share`}
                </span>{' '}
                <span className="text-xs text-slate-500 dark:text-slate-400">
                    {locale === 'ur'
                        ? `(کل ${formatRupees(group.total_price_pkr, locale)} کا اندازہ)`
                        : `(estimate from ${formatRupees(group.total_price_pkr, locale)} total)`}
                </span>
            </p>

            {savedLink ? (
                <Link
                    href={savedLink}
                    className="flex min-h-11 items-center justify-center rounded-lg bg-paani-600 px-3 text-sm font-semibold text-white hover:bg-paani-700"
                >
                    {locale === 'ur' ? 'اپنا گروپ کھولیں' : 'Open your group'}
                </Link>
            ) : group.status === 'forming' ? (
                joining ? (
                    <Form
                        {...storeMember.form(group.id)}
                        headers={{ 'X-Device-Id': getDeviceId() }}
                        disableWhileProcessing
                        className="space-y-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"
                    >
                        {({ errors, processing }) => (
                            <>
                                <MemberFields
                                    locale={locale}
                                    errors={errors}
                                    maxShares={remaining}
                                />
                                <FieldError
                                    field="form"
                                    message={errors.form}
                                    locale={locale}
                                />
                                <div className="flex gap-2">
                                    <button
                                        type="submit"
                                        disabled={processing}
                                        className="min-h-11 flex-1 rounded-lg bg-paani-600 px-3 text-sm font-semibold text-white hover:bg-paani-700 disabled:opacity-60"
                                    >
                                        {processing
                                            ? locale === 'ur'
                                                ? 'شامل ہو رہے ہیں…'
                                                : 'Joining…'
                                            : locale === 'ur'
                                              ? 'گروپ میں شامل ہوں'
                                              : 'Join group'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setJoining(false)}
                                        className="min-h-11 rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-600 dark:border-slate-700 dark:text-slate-300"
                                    >
                                        {locale === 'ur' ? 'منسوخ' : 'Cancel'}
                                    </button>
                                </div>
                            </>
                        )}
                    </Form>
                ) : (
                    <button
                        type="button"
                        onClick={() => setJoining(true)}
                        className="border-paani-300 min-h-11 w-full rounded-lg border px-3 text-sm font-semibold text-paani-700 hover:bg-paani-50 dark:border-paani-700 dark:text-paani-200 dark:hover:bg-paani-900/40"
                    >
                        {locale === 'ur'
                            ? `شامل ہوں (${remaining} حصے باقی)`
                            : `Join (${remaining} ${remaining === 1 ? 'share' : 'shares'} left)`}
                    </button>
                )
            ) : null}
        </li>
    );
}

function TankerAreaContent({ area, groups, limits }: TankerAreaProps) {
    const { locale } = useLocale();
    const [savedLinks, setSavedLinks] = useState<Record<string, string>>({});
    const [sharesNeeded, setSharesNeeded] = useState(4);
    const [totalPrice, setTotalPrice] = useState<number | ''>('');

    useEffect(() => {
        setSavedLinks(savedTankerLinks());
    }, []);

    const estimate =
        typeof totalPrice === 'number' && totalPrice > 0 && sharesNeeded > 0
            ? Math.ceil(totalPrice / sharesNeeded)
            : null;

    return (
        <div className="space-y-5">
            <div className="space-y-2">
                <Link
                    href={home.url()}
                    className="inline-flex min-h-11 items-center text-sm font-medium text-paani-700 hover:underline dark:text-paani-200"
                >
                    {locale === 'ur' ? '→ پانی کی فراہمی' : '← Supply'}
                </Link>
                <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                    {locale === 'ur'
                        ? `سانجھا ٹینکر · ${area.name_ur}`
                        : `Saanjha Tanker · ${area.name}`}
                </h1>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    {locale === 'ur'
                        ? 'پڑوسیوں کے ساتھ ایک ٹینکر کا خرچ بانٹیں۔ ایپ میں کوئی ادائیگی نہیں ہوتی؛ فی حصہ قیمت صرف اندازہ ہے۔'
                        : 'Split one water tanker with your neighbours. No payments happen in the app; the cost per share is only an estimate.'}
                </p>
                <p className="rounded-xl bg-paani-50 px-3 py-2 text-xs text-paani-900 dark:bg-paani-900/40 dark:text-paani-100">
                    {locale === 'ur'
                        ? 'آپ کا فون نمبر اور گلی کی نشانی صرف گروپ کے ارکان اور ایڈمن دیکھ سکتے ہیں۔ یہاں صرف حصوں کی تعداد اور قیمت نظر آتی ہے۔'
                        : 'Your phone number and lane landmark are only visible to group members and the admin. This page shows only share counts and prices.'}
                </p>
            </div>

            <section
                className="space-y-3"
                aria-labelledby="tanker-groups-heading"
            >
                <h2
                    id="tanker-groups-heading"
                    className="text-base font-semibold text-slate-900 dark:text-white"
                >
                    {locale === 'ur' ? 'موجودہ گروپ' : 'Active groups'}
                </h2>
                {groups.length === 0 ? (
                    <p className="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                        {locale === 'ur'
                            ? 'اس علاقے میں ابھی کوئی گروپ نہیں۔ نیچے نیا گروپ شروع کریں۔'
                            : 'No groups in this area yet. Start one below.'}
                    </p>
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2">
                        {groups.map((group) => (
                            <GroupCard
                                key={group.id}
                                group={group}
                                savedLink={savedLinks[String(group.id)]}
                            />
                        ))}
                    </ul>
                )}
            </section>

            <section
                className="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                aria-labelledby="tanker-start-heading"
            >
                <h2
                    id="tanker-start-heading"
                    className="text-base font-semibold text-slate-900 dark:text-white"
                >
                    {locale === 'ur' ? 'نیا گروپ شروع کریں' : 'Start a group'}
                </h2>
                <Form
                    {...storeGroup.form(area.id)}
                    headers={{ 'X-Device-Id': getDeviceId() }}
                    disableWhileProcessing
                    className="grid gap-3 md:grid-cols-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className={`${labelClass} md:col-span-2`}>
                                <span>
                                    {locale === 'ur'
                                        ? 'گلی یا قریبی نشانی'
                                        : 'Lane or nearby landmark'}
                                </span>
                                <input
                                    name="lane_landmark"
                                    required
                                    minLength={3}
                                    maxLength={120}
                                    dir="auto"
                                    placeholder={
                                        locale === 'ur'
                                            ? 'مثلاً گلی 7، بلال مسجد کے پیچھے'
                                            : 'e.g. Street 7, behind Bilal Masjid'
                                    }
                                    className={inputClass}
                                />
                                <FieldError
                                    field="lane_landmark"
                                    message={errors.lane_landmark}
                                    locale={locale}
                                />
                            </label>
                            <label className={labelClass}>
                                <span>
                                    {locale === 'ur'
                                        ? 'کل حصے'
                                        : 'Shares needed'}
                                </span>
                                <input
                                    name="shares_needed"
                                    type="number"
                                    inputMode="numeric"
                                    min={limits.min_shares}
                                    max={limits.max_shares}
                                    value={sharesNeeded}
                                    onChange={(event) =>
                                        setSharesNeeded(
                                            Number(event.target.value),
                                        )
                                    }
                                    required
                                    className={inputClass}
                                />
                                <FieldError
                                    field="shares_needed"
                                    message={errors.shares_needed}
                                    locale={locale}
                                />
                            </label>
                            <label className={labelClass}>
                                <span>
                                    {locale === 'ur'
                                        ? 'ٹینکر کی کل قیمت (روپے)'
                                        : 'Total tanker price (Rs)'}
                                </span>
                                <input
                                    name="total_price_pkr"
                                    type="number"
                                    inputMode="numeric"
                                    min={limits.min_total_price_pkr}
                                    max={limits.max_total_price_pkr}
                                    value={totalPrice}
                                    onChange={(event) =>
                                        setTotalPrice(
                                            event.target.value === ''
                                                ? ''
                                                : Number(event.target.value),
                                        )
                                    }
                                    required
                                    className={inputClass}
                                />
                                <FieldError
                                    field="total_price_pkr"
                                    message={errors.total_price_pkr}
                                    locale={locale}
                                />
                            </label>
                            <p
                                className="text-sm font-medium text-slate-700 md:col-span-2 dark:text-slate-200"
                                aria-live="polite"
                            >
                                {estimate !== null
                                    ? locale === 'ur'
                                        ? `اندازاً ${formatRupees(estimate, locale)} فی حصہ۔ ادائیگی ڈرائیور کو براہِ راست کریں۔`
                                        : `Estimated ${formatRupees(estimate, locale)} per share. Pay the driver directly.`
                                    : locale === 'ur'
                                      ? 'فی حصہ اندازہ دیکھنے کے لیے کل قیمت درج کریں۔'
                                      : 'Enter the total price to see the estimated cost per share.'}
                            </p>
                            <MemberFields
                                locale={locale}
                                errors={errors}
                                maxShares={Math.max(1, sharesNeeded - 1)}
                            />
                            <div className="space-y-2 md:col-span-2">
                                <FieldError
                                    field="form"
                                    message={errors.form}
                                    locale={locale}
                                />
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="min-h-11 w-full rounded-lg bg-paani-600 px-4 text-sm font-semibold text-white hover:bg-paani-700 disabled:opacity-60"
                                >
                                    {processing
                                        ? locale === 'ur'
                                            ? 'گروپ بن رہا ہے…'
                                            : 'Creating group…'
                                        : locale === 'ur'
                                          ? 'گروپ شروع کریں'
                                          : 'Start group'}
                                </button>
                            </div>
                        </>
                    )}
                </Form>
            </section>
        </div>
    );
}

export default function TankerArea(props: TankerAreaProps) {
    return (
        <PaaniLayout activeTab="supply">
            <Head title="Saanjha Tanker" />
            <TankerAreaContent {...props} />
        </PaaniLayout>
    );
}
