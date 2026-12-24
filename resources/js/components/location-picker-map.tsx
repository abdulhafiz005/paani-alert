import 'leaflet/dist/leaflet.css';
import { useEffect, useState } from 'react';
import {
    Circle,
    CircleMarker,
    MapContainer,
    TileLayer,
    useMap,
    useMapEvents,
} from 'react-leaflet';

interface LocationPickerMapProps {
    lat: number;
    lng: number;
    clusterRadiusMeters: number;
    onChange: (lat: number, lng: number) => void;
}

function MapClickHandler({
    onChange,
}: {
    onChange: (lat: number, lng: number) => void;
}) {
    useMapEvents({
        click(event) {
            onChange(
                Number(event.latlng.lat.toFixed(6)),
                Number(event.latlng.lng.toFixed(6)),
            );
        },
    });

    return null;
}

function RecenterMap({ lat, lng }: { lat: number; lng: number }) {
    const map = useMap();

    useEffect(() => {
        map.panTo([lat, lng], { animate: true });
    }, [map, lat, lng]);

    return null;
}

export default function LocationPickerMap({
    lat,
    lng,
    clusterRadiusMeters,
    onChange,
}: LocationPickerMapProps) {
    const [mounted, setMounted] = useState(false);

    useEffect(() => {
        setMounted(true);
    }, []);

    if (!mounted) {
        return (
            <div className="h-[260px] animate-pulse rounded-2xl bg-slate-200 dark:bg-slate-800" />
        );
    }

    return (
        <div
            dir="ltr"
            className="isolate h-[260px] overflow-hidden rounded-2xl border border-slate-200 shadow-xs dark:border-slate-800"
        >
            <MapContainer
                center={[lat, lng]}
                zoom={14}
                scrollWheelZoom
                className="h-full w-full"
            >
                <TileLayer
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                    url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                />
                <MapClickHandler onChange={onChange} />
                <RecenterMap lat={lat} lng={lng} />
                <Circle
                    center={[lat, lng]}
                    radius={clusterRadiusMeters}
                    pathOptions={{
                        color: '#0284c7',
                        weight: 1.5,
                        fillColor: '#0ea5e9',
                        fillOpacity: 0.15,
                    }}
                />
                <CircleMarker
                    center={[lat, lng]}
                    radius={9}
                    pathOptions={{
                        color: '#ffffff',
                        weight: 2.5,
                        fillColor: '#e11d48',
                        fillOpacity: 1,
                    }}
                />
            </MapContainer>
        </div>
    );
}
