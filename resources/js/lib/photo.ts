/** Server-side upload limit for leak photos (StoreLeakReportRequest: max:5120 KB). */
export const MAX_LEAK_PHOTO_BYTES = 5 * 1024 * 1024;

/** Longest edge kept when shrinking photos in the browser before upload. */
const MAX_EDGE_PX = 2048;

/** Photos already smaller than this (and within MAX_EDGE_PX) are sent unchanged. */
const RESIZE_THRESHOLD_BYTES = 1.5 * 1024 * 1024;

/**
 * Shrink large phone photos to at most 2048 px and re-encode them as JPEG before upload.
 *
 * Phone cameras produce 3–12 MB photos that would exceed the 5 MB upload limit and use a
 * lot of mobile data. EXIF orientation is applied by the browser while decoding, and the
 * re-encoded JPEG carries no EXIF/GPS metadata. If the browser cannot decode the file
 * (for example HEIC on some desktops), the original file is returned unchanged.
 */
export async function prepareLeakPhoto(file: File): Promise<File> {
    if (
        typeof createImageBitmap !== 'function' ||
        !file.type.startsWith('image/')
    ) {
        return file;
    }

    let bitmap: ImageBitmap;

    try {
        bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
    } catch {
        return file;
    }

    const longestEdge = Math.max(bitmap.width, bitmap.height);

    if (
        longestEdge <= MAX_EDGE_PX &&
        file.size <= RESIZE_THRESHOLD_BYTES
    ) {
        bitmap.close();

        return file;
    }

    const scale = Math.min(1, MAX_EDGE_PX / longestEdge);
    const width = Math.round(bitmap.width * scale);
    const height = Math.round(bitmap.height * scale);
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');

    if (!context) {
        bitmap.close();

        return file;
    }

    context.drawImage(bitmap, 0, 0, width, height);
    bitmap.close();

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.85),
    );

    if (!blob || blob.size >= file.size) {
        return file;
    }

    const baseName = file.name.replace(/\.[^.]+$/, '') || 'leak-photo';

    return new File([blob], `${baseName}.jpg`, {
        type: 'image/jpeg',
        lastModified: Date.now(),
    });
}
