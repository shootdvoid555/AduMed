export type FileRule = {
    extensions: string[];
    maxBytes: number;
};

export type FileCheckResult = { ok: true } | { ok: false; message: string };

const formatMb = (bytes: number): string => `${(bytes / (1024 * 1024)).toFixed(1)} MB`;

/** Client-side pre-check so an invalid file is rejected before any bytes leave the browser. */
export function checkFile(file: File, rule: FileRule): FileCheckResult {
    const extension = file.name.split('.').pop()?.toLowerCase() ?? '';

    if (!rule.extensions.includes(extension)) {
        return {
            ok: false,
            message: `Unsupported file type. Allowed formats: ${rule.extensions.join(', ').toUpperCase()}.`,
        };
    }

    if (file.size > rule.maxBytes) {
        return {
            ok: false,
            message: `File is too large (${formatMb(file.size)}). Maximum size is ${formatMb(rule.maxBytes)}.`,
        };
    }

    return { ok: true };
}
