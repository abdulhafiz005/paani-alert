import 'leaflet/dist/leaflet.css';
import { useEffect, useState } from 'react';
import {
    CircleMarker,
    MapContainer,
    TileLayer,
    Tooltip,
    useMap,
} from 'react-leaflet';

export interface TankerMapMarker {
    id: number;
    lat: number;
    lng: number;
    label: string;
}

interface TankerMapProps {
    center: [number, number];
    markers: TankerMapMarker[];
    heightClass?: string;
}

/**
 * Keep the single tracked tanker in view as its position refreshes.
 */
function FollowMarker({ marker }: { marker: TankerMapMarker | null }) {
    const map = useMap();

    useEffect(() => {
        if (marker) {
            map.panTo([marker.lat, marker.lng], { animate: true });
        }
    }, [map, marker]);

    return null;
}

export default function TankerMap({
    center,
    markers,
    heightClass = 'h-[300px]',
}: TankerMapProps) {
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

    const initialCenter: [number, number] =
        markers.length > 0 ? [markers[0].lat, markers[0].lng] : center;

    return (
        <div
            dir="ltr"
            className={`isolate overflow-hidden rounded-2xl border border-slate-200 shadow-xs dark:border-slate-800 ${heightClass}`}
        >
            <MapContainer
                center={initialCenter}
                zoom={markers.length > 0 ? 15 : 13}
                scrollWheelZoom
                className="h-full w-full"
            >
                <TileLayer
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                    url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                />
                {markers.length === 1 && <FollowMarker marker={markers[0]} />}
                {markers.map((marker) => (
                    <CircleMarker
                        key={marker.id}
                        center={[marker.lat, marker.lng]}
                        radius={11}
                        pathOptions={{
                            color: '#ffffff',
                            weight: 3,
                            fillColor: '#0284c7',
                            fillOpacity: 1,
                        }}
                    >
                        <Tooltip permanent direction="top" offset={[0, -10]}>
                            {marker.label}
                        </Tooltip>
                    </CircleMarker>
                ))}
            </MapContainer>
        </div>
    );
}
