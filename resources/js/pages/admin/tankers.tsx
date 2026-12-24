import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import AdminHeader from '@/components/admin-header';
import TankerMap from '@/components/tanker-map';
import { formatRelativeTime } from '@/lib/paani';
import { TANKER_STATUS_META, formatPhone, formatRupees } from '@/lib/tanker';
import { store as assignDriver } from '@/routes/admin/tankers/driver';
import type { AdminTankerGroup } from '@/types/paani';

interface AdminTankersProps {
    groups: AdminTankerGroup[];
    recentlyDelivered: AdminTankerGroup[];
    driverLink: { group_id: number; url: string; expires_at: string } | null;
    driverLinkHours: number;
}

const KARACHI_CENTER: [number, number] = [24.8607, 67.0104];

function formatDateTime(isoString: string): string {
    return new Date(isoString).toLocaleString('en-PK', {
        timeZone: 'Asia/Karachi',
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
    });
}

function DriverLinkNotice({
    link,
}: {
    link: NonNullable<AdminTankersProps['driverLink']>;
}) {
    const [copied, setCopied] = useState(false);

    const copy = async (): Promise<void> => {
        try {
            await navigator.clipboard.writeText(link.url);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    };

    return (
        <div
            role="status"
            className="space-y-2 rounded-2xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100"
        >
            <p className="font-semibold">
                Driver link for group #{link.group_id}. It is shown only once.
            </p>
            <p>
                Send it privately to the driver. It works until{' '}
                {formatDateTime(link.expires_at)} PKT. Assigning a driver again
                replaces it.
            </p>
            <div className="flex flex-col gap-2 sm:flex-row">
                <input
                    readOnly
                    value={link.url}
                    onFocus={(event) => event.target.select()}
                    className="min-h-11 flex-1 rounded-lg border border-emerald-300 bg-white px-3 font-mono text-xs text-slate-900"
                    aria-label="Driver link"
                />
                <button
                    type="button"
                    onClick={() => void copy()}
                    className="min-h-11 rounded-lg bg-emerald-700 px-4 font-semibold text-white hover:bg-emerald-800"
                >
                    {copied ? 'Copied' : 'Copy link'}
                </button>
            </div>
        </div>
    );
}

function GroupCard({
    group,
    driverLinkHours,
}: {
    group: AdminTankerGroup;
    driverLinkHours: number;
}) {
    const meta = TANKER_STATUS_META[group.status];

    return (
        <li className="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div className="flex flex-wrap items-center gap-1.5">
                <span className="font-semibold text-slate-900 dark:text-white">
                    Group #{group.id}
                </span>
                <span
                    className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${meta.badgeClass}`}
                >
                    {meta.label.en}
                </span>
                {group.is_demo && (
                    <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                        Demo
                    </span>
                )}
                <span className="text-xs text-slate-500 dark:text-slate-400">
                    · {group.area.name} · started{' '}
                    {formatRelativeTime(group.created_at, 'en')}
                </span>
            </div>

            <dl className="grid gap-2 text-sm sm:grid-cols-3">
                <div className="sm:col-span-3">
                    <dt className="text-xs text-slate-500 dark:text-slate-400">
                        Lane / landmark
                    </dt>
                    <dd dir="auto" className="font-medium">
                        {group.lane_landmark}
                    </dd>
                </div>
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">
                        Shares
                    </dt>
                    <dd className="font-medium">
                        {group.shares_taken} / {group.shares_needed}
                    </dd>
                </div>
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">
                        Est. per share
                    </dt>
                    <dd className="font-medium">
                        {formatRupees(group.cost_per_share, 'en')}
                    </dd>
                </div>
                <div>
                    <dt className="text-xs text-slate-500 dark:text-slate-400">
                        Total entered
                    </dt>
                    <dd className="font-medium">
                        {formatRupees(group.total_price_pkr, 'en')}
                    </dd>
                </div>
            </dl>

            <details className="rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/50">
                <summary className="flex min-h-11 cursor-pointer items-center font-medium">
                    Members ({group.members.length})
                </summary>
                <ul className="divide-y divide-slate-200 dark:divide-slate-700">
                    {group.members.map((member) => (
                        <li
                            key={member.id}
                            className="flex items-center justify-between gap-2 py-1.5"
                        >
                            <span dir="auto">
                                {member.name} · {member.shares}{' '}
                                {member.shares === 1 ? 'share' : 'shares'}
                                {member.is_creator && ' · creator'}
                            </span>
                            {member.phone !== null && (
                                <a
                                    href={`tel:${member.phone}`}
                                    className="inline-flex min-h-11 items-center text-paani-700 underline dark:text-paani-200"
                                >
                                    {formatPhone(member.phone)}
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            </details>

            {group.driver && (
                <p className="text-sm">
                    Driver:{' '}
                    <span className="font-medium">{group.driver.name}</span>
                    {group.driver.phone && (
                        <>
                            {' · '}
                            <a
                                href={`tel:${group.driver.phone}`}
                                className="inline-flex min-h-11 items-center text-paani-700 underline dark:text-paani-200"
                            >
                                {formatPhone(group.driver.phone)}
                            </a>
                        </>
                    )}
                    {group.driver_link_expires_at && (
                        <span
                            className={`block text-xs ${group.driver_link_expired ? 'font-semibold text-rose-700 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400'}`}
                        >
                            {group.driver_link_expired
                                ? 'Driver link expired '
                                : 'Driver link valid until '}
                            {formatDateTime(group.driver_link_expires_at)} PKT
                        </span>
                    )}
                    {group.tanker && (
                        <span className="block text-xs text-slate-500 dark:text-slate-400">
                            Last GPS fix{' '}
                            {formatRelativeTime(group.tanker.updated_at, 'en')}
                        </span>
                    )}
                </p>
            )}

            {group.can_assign_driver && (
                <Form
                    {...assignDriver.form(group.id)}
                    disableWhileProcessing
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="space-y-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                                <span>Driver name</span>
                                <input
                                    name="driver_name"
                                    required
                                    maxLength={60}
                                    className="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                />
                                {errors.driver_name && (
                                    <span
                                        role="alert"
                                        className="block text-rose-700 dark:text-rose-300"
                                    >
                                        {errors.driver_name}
                                    </span>
                                )}
                            </label>
                            <label className="space-y-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                                <span>Driver mobile</span>
                                <input
                                    name="driver_phone"
                                    type="tel"
                                    required
                                    placeholder="0300 1234567"
                                    className="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                />
                                {errors.driver_phone && (
                                    <span
                                        role="alert"
                                        className="block text-rose-700 dark:text-rose-300"
                                    >
                                        {errors.driver_phone}
                                    </span>
                                )}
                            </label>
                            <button
                                type="submit"
                                disabled={processing}
                                className="min-h-11 self-end rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60 dark:bg-white dark:text-slate-900"
                            >
                                {group.driver
                                    ? 'Reassign & new link'
                                    : `Assign (${driverLinkHours}h link)`}
                            </button>
                        </>
                    )}
                </Form>
            )}
        </li>
    );
}

export default function AdminTankers({
    groups,
    recentlyDelivered,
    driverLink,
    driverLinkHours,
}: AdminTankersProps) {
    const tracked = groups.filter((group) => group.tanker !== null);

    return (
        <div className="min-h-dvh bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
            <Head title="Tanker groups" />
            <AdminHeader active="tankers" />

            <main className="mx-auto max-w-6xl space-y-5 px-4 py-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">
                        Saanjha Tanker groups
                    </h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">
                        Full groups waiting for a driver are listed first.
                        Assigning a driver creates a private link valid for{' '}
                        {driverLinkHours} hours.
                    </p>
                </div>

                {driverLink && <DriverLinkNotice link={driverLink} />}

                <div className="grid gap-5 lg:grid-cols-5">
                    <section
                        className="space-y-3 lg:col-span-3"
                        aria-label="Active groups"
                    >
                        {groups.length === 0 ? (
                            <p className="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                                No active tanker groups.
                            </p>
                        ) : (
                            <ul className="space-y-3">
                                {groups.map((group) => (
                                    <GroupCard
                                        key={group.id}
                                        group={group}
                                        driverLinkHours={driverLinkHours}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                    <section
                        className="lg:col-span-2"
                        aria-label="Tankers on the way"
                    >
                        <div className="space-y-2 lg:sticky lg:top-20">
                            <h2 className="text-sm font-semibold">
                                Tankers on the way ({tracked.length})
                            </h2>
                            <TankerMap
                                center={KARACHI_CENTER}
                                markers={tracked.flatMap((group) =>
                                    group.tanker
                                        ? [
                                              {
                                                  id: group.id,
                                                  lat: group.tanker.lat,
                                                  lng: group.tanker.lng,
                                                  label: `#${group.id}`,
                                              },
                                          ]
                                        : [],
                                )}
                                heightClass="h-[320px] lg:h-[420px]"
                            />
                        </div>
                    </section>
                </div>

                {recentlyDelivered.length > 0 && (
                    <section
                        className="space-y-3"
                        aria-label="Recently delivered"
                    >
                        <h2 className="text-lg font-semibold">
                            Recently delivered
                        </h2>
                        <ul className="space-y-3">
                            {recentlyDelivered.map((group) => (
                                <GroupCard
                                    key={group.id}
                                    group={group}
                                    driverLinkHours={driverLinkHours}
                                />
                            ))}
                        </ul>
                    </section>
                )}
            </main>
        </div>
    );
}
