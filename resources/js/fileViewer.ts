export type ViewerKind = 'image' | 'pdf' | 'other';

const extensionOf = (filename: string | null | undefined): string =>
    filename?.includes('.') ? (filename.split('.').pop()?.toLowerCase() ?? '') : '';

/**
 * What the viewer should do with a file. The stored MIME type is trusted first;
 * the extension is only a fallback when the MIME type is missing or generic.
 */
export function viewerKind(
    mimeType: string | null | undefined,
    filename?: string | null,
): ViewerKind {
    const mime = (mimeType ?? '').toLowerCase();
    if (mime.startsWith('image/')) return 'image';
    if (mime === 'application/pdf') return 'pdf';

    if (mime === '' || mime === 'application/octet-stream') {
        const extension = extensionOf(filename);
        if (['jpg', 'jpeg', 'png'].includes(extension)) return 'image';
        if (extension === 'pdf') return 'pdf';
    }

    return 'other';
}

/** Short, plain name for a file type, e.g. "PDF" or "JPEG image". */
export function typeLabel(
    mimeType: string | null | undefined,
    filename?: string | null,
): string {
    const mime = (mimeType ?? '').toLowerCase();
    if (mime === 'application/pdf') return 'PDF';
    if (mime === 'image/jpeg' || mime === 'image/jpg') return 'JPEG image';
    if (mime === 'image/png') return 'PNG image';
    if (mime.startsWith('image/')) {
        return `${mime.slice('image/'.length).toUpperCase()} image`;
    }

    const extension = extensionOf(filename);
    return extension ? `${extension.toUpperCase()} file` : 'File';
}

export function formatBytes(bytes: number | null | undefined): string {
    if (!bytes) return '';
    if (bytes < 1024) return `${bytes} B`;
    const kb = bytes / 1024;
    if (kb < 1024) return `${Math.round(kb)} KB`;
    return `${(kb / 1024).toFixed(1)} MB`;
}
