import { useState } from 'react';
import type { Locale } from '@/types/paani';

interface LeakPhotoProps {
    src: string;
    alt: string;
    locale: Locale;
    className: string;
}

/**
 * Leak report photo that falls back to a labelled placeholder when the file is missing.
 */
export default function LeakPhoto({
    src,
    alt,
    locale,
    className,
}: LeakPhotoProps) {
    const [failed, setFailed] = useState(false);

    if (failed) {
        return (
            <div
                role="img"
                aria-label={alt}
                className={`flex items-center justify-center bg-slate-100 p-2 text-center text-xs font-medium text-slate-400 dark:bg-slate-800 dark:text-slate-500 ${className}`}
            >
                {locale === 'ur' ? 'تصویر دستیاب نہیں' : 'Photo unavailable'}
            </div>
        );
    }

    return (
        <img
            src={src}
            alt={alt}
            loading="lazy"
            onError={() => setFailed(true)}
            className={`bg-slate-100 object-cover dark:bg-slate-800 ${className}`}
        />
    );
}
