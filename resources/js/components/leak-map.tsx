import 'leaflet/dist/leaflet.css';
import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { CircleMarker, MapContainer, Popup, TileLayer } from 'react-leaflet';
import { LEAK_STATUS_META, formatRelativeTime } from '@/lib/paani';
import { show as leaksShow } from '@/routes/leaks';
import type { LeakTicket, Locale } from '@/types/paani';

const KARACHI_CENTER: [number, number] = [24.8607, 67.0104];

interface LeakMapProps {
    tickets: LeakTicket[];
    locale: Locale;
    center?: [number, number];
    zoom?: number;
    heightClass?: string;
}

export default function LeakMap({
    tickets,
    locale,
    center = KARACHI_CENTER,
    zoom = 11,
    heightClass = 'h-[360px] lg:h-[520px]',
}: LeakMapProps) {
    const [mounted, setMounted] = useState(false);

    useEffect(() => {
        setMounted(true);
    }, []);

    if (!mounted) {
        return (
            <div
                className={`animate-pulse rounded-2xl bg-slate-200 dark:bg-slate-800 ${heightClass}`}
            />
        );
    }

    return (
        <div
            dir="ltr"
            className={`isolate overflow-hidden rounded-2xl border border-slate-200 shadow-xs dark:border-slate-800 ${heightClass}`}
        >
            <MapContainer
                center={center}
                zoom={zoom}
                scrollWheelZoom
                className="h-full w-full"
            >
                <TileLayer
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                    url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                />
                {tickets.map((ticket) => {
                    const meta = LEAK_STATUS_META[ticket.status];
                    const radius = Math.min(16, 7 + ticket.report_count * 2);

                    return (
                        <CircleMarker
                            key={ticket.id}
                            center={[ticket.lat, ticket.lng]}
                            radius={radius}
                            pathOptions={{
                                color: '#ffffff',
                                weight: 2,
                                fillColor: meta.markerColor,
                                fillOpacity: 0.9,
                            }}
                        >
                            <Popup>
                                <div
                                    dir={locale === 'ur' ? 'rtl' : 'ltr'}
                                    className="min-w-[160px] space-y-1.5 text-slate-900"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-xs font-semibold tracking-wide uppercase">
                                            {meta.label[locale]}
                                        </span>
                                        <span className="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-700">
                                            {ticket.report_count}{' '}
                                            {ticket.report_count === 1
                                                ? locale === 'ur'
                                                    ? 'رپورٹ'
                                                    : 'report'
                                                : locale === 'ur'
                                                  ? 'رپورٹس'
                                                  : 'reports'}
                                        </span>
                                    </div>
                                    <div className="text-xs text-slate-500">
                                        {formatRelativeTime(
                                            ticket.first_seen_at,
                                            locale,
                                        )}
                                    </div>
                                    <Link
                                        href={leaksShow.url(ticket.id)}
                                        className="inline-block text-xs font-semibold text-paani-600 hover:underline"
                                    >
                                        {locale === 'ur'
                                            ? 'تفصیل دیکھیں ←'
                                            : 'View details →'}
                                    </Link>
                                </div>
                            </Popup>
                        </CircleMarker>
                    );
                })}
            </MapContainer>
        </div>
    );
}
