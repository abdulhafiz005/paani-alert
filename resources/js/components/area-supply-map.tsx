import 'leaflet/dist/leaflet.css';
import { useEffect, useState } from 'react';
import { CircleMarker, MapContainer, TileLayer, Tooltip } from 'react-leaflet';
import { SIGNAL_META } from '@/lib/paani';
import type { Area, Locale } from '@/types/paani';

const KARACHI_CENTER: [number, number] = [24.875, 67.065];

interface AreaSupplyMapProps {
    areas: Area[];
    locale: Locale;
    selectedAreaId: number | null;
    onSelectArea: (area: Area) => void;
}

export default function AreaSupplyMap({
    areas,
    locale,
    selectedAreaId,
    onSelectArea,
}: AreaSupplyMapProps) {
    const [mounted, setMounted] = useState(false);

    useEffect(() => {
        setMounted(true);
    }, []);

    if (!mounted) {
        return (
            <div className="h-[340px] animate-pulse rounded-2xl bg-slate-200 lg:h-[420px] dark:bg-slate-800" />
        );
    }

    return (
        <div className="h-[340px] overflow-hidden rounded-2xl border border-slate-200 shadow-xs lg:h-[420px] dark:border-slate-800">
            <MapContainer
                center={KARACHI_CENTER}
                zoom={11}
                scrollWheelZoom
                className="h-full w-full"
            >
                <TileLayer
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                    url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                />
                {areas.map((area) => {
                    const meta = SIGNAL_META[area.summary.signal];
                    const isSelected = area.id === selectedAreaId;

                    return (
                        <CircleMarker
                            key={area.id}
                            center={[area.lat, area.lng]}
                            radius={isSelected ? 12 : 9}
                            eventHandlers={{
                                click: () => onSelectArea(area),
                            }}
                            pathOptions={{
                                color: isSelected ? '#0f172a' : '#ffffff',
                                weight: isSelected ? 3 : 2,
                                fillColor: meta.markerColor,
                                fillOpacity: 0.95,
                            }}
                        >
                            <Tooltip
                                permanent
                                direction="top"
                                offset={[0, -8]}
                                opacity={0.95}
                            >
                                <span className="text-[11px] font-semibold text-slate-900">
                                    {locale === 'ur' ? area.name_ur : area.name}{' '}
                                    · {meta.shortLabel[locale]}
                                </span>
                            </Tooltip>
                        </CircleMarker>
                    );
                })}
            </MapContainer>
        </div>
    );
}
