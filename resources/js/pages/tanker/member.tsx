import { Head, Link, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import TankerMap from '@/components/tanker-map';
import PaaniLayout, { useLocale } from '@/layouts/paani-layout';
import { formatRelativeTime } from '@/lib/paani';
import {
    TANKER_STATUS_META,
    formatPhone,
    formatRupees,
    saveTankerLink,
} from '@/lib/tanker';
import { area as tankerArea } from '@/routes/tanker';
import type {
    Locale,
    PrivateTankerGroup,
    TankerGroupStatus,
} from '@/types/paani';

interface TankerMemberProps {
    group: PrivateTankerGroup;
    you: {
        shares: number;
        estimated_cost: number;
    };
}

const REFRESH_MS = 10_000;

const STEPS: TankerGroupStatus[] = [
    'forming',
    'full',
    'driver_assigned',
    'on_the_way',
    'delivered',
];

function StatusSteps({
    status,
    locale,
}: {
    status: TankerGroupStatus;
    locale: Locale;
}) {
    const currentIndex = STEPS.indexOf(status);

    return (
        <ol
            className="grid grid-cols-5 gap-1"
            aria-label={locale === 'ur' ? 'گروپ کی صورتحال' : 'Group progress'}
        >
            {STEPS.map((step, index) => (
                <li
                    key={step}
                    className="space-y-1"
                    aria-current={index === currentIndex ? 'step' : undefined}
                >
                    <div
                        className={`h-1.5 rounded-full ${index <= currentIndex ? 'bg-paani-500' : 'bg-slate-200 dark:bg-slate-700'}`}
                    />
                    <span
                        className={`block text-[11px] leading-tight ${index === currentIndex ? 'font-semibold text-slate-900 dark:text-white' : 'text-slate-500 dark:text-slate-400'}`}
                    >
                        {TANKER_STATUS_META[step].label[locale]}
                    </span>
                </li>
            ))}
        </ol>
    );
}

function TrackingMessage({
    group,
    locale,
}: {
    group: PrivateTankerGroup;
    locale: Locale;
}) {
    const messages: Record<TankerGroupStatus, Record<Locale, string>> = {
        forming: {
            en: 'Waiting for more neighbours to join. Share this area page with them.',
            ur: 'مزید پڑوسیوں کا انتظار ہے۔ انہیں اس علاقے کا صفحہ بھیجیں۔',
        },
        full: {
            en: 'All shares are taken. The admin will assign a driver.',
            ur: 'تمام حصے بھر گئے۔ ایڈمن ڈرائیور مقرر کرے گا۔',
        },
        driver_assigned: {
            en: 'A driver is assigned. The tanker appears on the map once the driver starts sharing location.',
            ur: 'ڈرائیور مقرر ہو گیا۔ ڈرائیور کے لوکیشن شیئر کرنے پر ٹینکر نقشے پر نظر آئے گا۔',
        },
        on_the_way: {
            en: 'The tanker is on the way. Waiting for its first GPS position…',
            ur: 'ٹینکر راستے میں ہے۔ پہلی GPS لوکیشن کا انتظار…',
        },
        delivered: {
            en: 'The tanker has been delivered. Location sharing has ended.',
            ur: 'ٹینکر پہنچ گیا۔ لوکیشن شیئرنگ بند ہو گئی۔',
        },
    };

    return (
        <p className="text-sm text-slate-600 dark:text-slate-300">
            {messages[group.status][locale]}
        </p>
    );
}

function TankerMemberContent({ group, you }: TankerMemberProps) {
    const { locale } = useLocale();
    const [, setTick] = useState(0);
    const isLive = group.status !== 'delivered';

    const { stop: stopPolling } = usePoll(
        REFRESH_MS,
        { only: ['group', 'you'] },
        { autoStart: isLive },
    );

    useEffect(() => {
        if (!isLive) {
            stopPolling();
        }
    }, [isLive, stopPolling]);

    useEffect(() => {
        saveTankerLink(group.id, window.location.pathname);
    }, [group.id]);

    useEffect(() => {
        const timer = window.setInterval(
            () => setTick((tick) => tick + 1),
            5_000,
        );

        return () => window.clearInterval(timer);
    }, []);

    const meta = TANKER_STATUS_META[group.status];

    return (
        <div className="space-y-5">
            <div className="space-y-2">
                <Link
                    href={tankerArea.url(group.area.id)}
                    className="inline-flex min-h-11 items-center text-sm font-medium text-paani-700 hover:underline dark:text-paani-200"
                >
                    {locale === 'ur'
                        ? `→ ${group.area.name_ur} کے گروپ`
                        : `← Groups in ${group.area.name}`}
                </Link>
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                        {locale === 'ur'
                            ? `سانجھا ٹینکر · گروپ #${group.id}`
                            : `Saanjha Tanker · Group #${group.id}`}
                    </h1>
                    <span
                        className={`rounded-full px-2 py-0.5 text-xs font-semibold ${meta.badgeClass}`}
                    >
                        {meta.label[locale]}
                    </span>
                    {group.is_demo && (
                        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                            {locale === 'ur' ? 'ڈیمو' : 'Demo'}
                        </span>
                    )}
                </div>
                <p
                    role="note"
                    className="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-950/40 dark:text-amber-100"
                >
                    {locale === 'ur'
                        ? 'یہ آپ کا نجی لنک ہے۔ اسے صرف اپنے پاس رکھیں: اس سے گروپ بنانے والے کا فون نمبر، آپ کی گلی اور ٹینکر کی لوکیشن نظر آتی ہے۔'
                        : 'This is your private link. Keep it to yourself: it shows the group creator’s phone number, your lane and the tanker’s location.'}
                </p>
            </div>

            <StatusSteps status={group.status} locale={locale} />

            <div className="grid gap-5 lg:grid-cols-5">
                <section
                    className="space-y-3 lg:col-span-3"
                    aria-labelledby="tanker-map-heading"
                >
                    <div className="flex items-center justify-between gap-2">
                        <h2
                            id="tanker-map-heading"
                            className="text-base font-semibold text-slate-900 dark:text-white"
                        >
                            {locale === 'ur'
                                ? 'ٹینکر کہاں ہے'
                                : 'Where is the tanker'}
                        </h2>
                        {isLive && (
                            <span className="text-xs text-slate-500 dark:text-slate-400">
                                {locale === 'ur'
                                    ? 'ہر 10 سیکنڈ میں تازہ'
                                    : 'Refreshes every 10 seconds'}
                            </span>
                        )}
                    </div>
                    <TankerMap
                        center={[group.area.lat, group.area.lng]}
                        markers={
                            group.tanker
                                ? [
                                      {
                                          id: group.id,
                                          lat: group.tanker.lat,
                                          lng: group.tanker.lng,
                                          label:
                                              locale === 'ur'
                                                  ? 'ٹینکر'
                                                  : 'Tanker',
                                      },
                                  ]
                                : []
                        }
                    />
                    {group.tanker ? (
                        <p
                            className="text-sm text-slate-600 dark:text-slate-300"
                            aria-live="polite"
                        >
                            {locale === 'ur'
                                ? 'آخری GPS لوکیشن: '
                                : 'Last GPS fix: '}
                            {formatRelativeTime(
                                group.tanker.updated_at,
                                locale,
                            )}
                        </p>
                    ) : (
                        <TrackingMessage group={group} locale={locale} />
                    )}
                </section>

                <section
                    className="space-y-3 lg:col-span-2"
                    aria-labelledby="tanker-details-heading"
                >
                    <h2
                        id="tanker-details-heading"
                        className="text-base font-semibold text-slate-900 dark:text-white"
                    >
                        {locale === 'ur' ? 'تفصیل' : 'Details'}
                    </h2>
                    <dl className="space-y-2 rounded-2xl border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                        <div>
                            <dt className="text-xs text-slate-500 dark:text-slate-400">
                                {locale === 'ur' ? 'علاقہ' : 'Area'}
                            </dt>
                            <dd className="font-medium">
                                {locale === 'ur'
                                    ? group.area.name_ur
                                    : group.area.name}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500 dark:text-slate-400">
                                {locale === 'ur'
                                    ? 'گلی / نشانی'
                                    : 'Lane / landmark'}
                            </dt>
                            <dd dir="auto" className="font-medium">
                                {group.lane_landmark}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500 dark:text-slate-400">
                                {locale === 'ur' ? 'حصے' : 'Shares'}
                            </dt>
                            <dd className="font-medium">
                                {locale === 'ur'
                                    ? `${group.shares_taken} / ${group.shares_needed} · آپ کے ${you.shares}`
                                    : `${group.shares_taken} of ${group.shares_needed} · yours: ${you.shares}`}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500 dark:text-slate-400">
                                {locale === 'ur'
                                    ? 'اندازاً خرچ'
                                    : 'Estimated cost'}
                            </dt>
                            <dd className="font-medium">
                                {locale === 'ur'
                                    ? `${formatRupees(group.cost_per_share, locale)} فی حصہ · آپ کا ${formatRupees(you.estimated_cost, locale)}`
                                    : `${formatRupees(group.cost_per_share, locale)} per share · yours ${formatRupees(you.estimated_cost, locale)}`}
                                <span className="block text-xs font-normal text-slate-500 dark:text-slate-400">
                                    {locale === 'ur'
                                        ? 'ایپ میں ادائیگی نہیں ہوتی؛ ڈرائیور کو براہِ راست ادا کریں۔'
                                        : 'No payments in the app; pay the driver directly.'}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500 dark:text-slate-400">
                                {locale === 'ur' ? 'ڈرائیور' : 'Driver'}
                            </dt>
                            <dd className="font-medium">
                                {group.driver
                                    ? group.driver.name
                                    : locale === 'ur'
                                      ? 'ابھی مقرر نہیں'
                                      : 'Not assigned yet'}
                            </dd>
                        </div>
                    </dl>

                    <h3 className="text-sm font-semibold text-slate-900 dark:text-white">
                        {locale === 'ur' ? 'گروپ کے ارکان' : 'Members'}
                    </h3>
                    <p className="text-xs text-slate-500 dark:text-slate-400">
                        {locale === 'ur'
                            ? 'رازداری کے لیے صرف پہلا نام اور حصے دکھائے جاتے ہیں۔ صرف گروپ بنانے والے کا نمبر نظر آتا ہے؛ باقی نمبر صرف ایڈمن دیکھ سکتا ہے۔'
                            : 'For privacy, members see only first names and shares. Only the group creator’s number is shown; other numbers are visible to the admin only.'}
                    </p>
                    <ul className="divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                        {group.members.map((member) => (
                            <li
                                key={member.id}
                                className="flex items-center justify-between gap-2 px-4 py-2 text-sm"
                            >
                                <span className="min-w-0">
                                    <span dir="auto" className="font-medium">
                                        {member.name}
                                    </span>
                                    {member.is_you && (
                                        <span className="ms-1 text-xs text-slate-500">
                                            {locale === 'ur' ? '(آپ)' : '(you)'}
                                        </span>
                                    )}
                                    {member.is_creator && (
                                        <span className="ms-1 text-xs text-slate-500">
                                            {locale === 'ur'
                                                ? '· گروپ بنانے والے'
                                                : '· started the group'}
                                        </span>
                                    )}
                                    <span className="block text-xs text-slate-500 dark:text-slate-400">
                                        {locale === 'ur'
                                            ? `${member.shares} حصے`
                                            : `${member.shares} ${member.shares === 1 ? 'share' : 'shares'}`}
                                    </span>
                                </span>
                                {member.phone !== null && (
                                    <a
                                        href={`tel:${member.phone}`}
                                        dir="ltr"
                                        className="inline-flex min-h-11 shrink-0 items-center text-paani-700 underline dark:text-paani-200"
                                    >
                                        {formatPhone(member.phone)}
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </div>
    );
}

export default function TankerMember(props: TankerMemberProps) {
    return (
        <PaaniLayout activeTab="supply">
            <Head title="Saanjha Tanker">
                <meta name="referrer" content="no-referrer" />
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <TankerMemberContent {...props} />
        </PaaniLayout>
    );
}
