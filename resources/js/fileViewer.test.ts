import { describe, expect, it } from 'vitest';
import { formatBytes, typeLabel, viewerKind } from './fileViewer';

describe('viewerKind', () => {
    it('trusts the MIME type first', () => {
        expect(viewerKind('image/png', 'scan.pdf')).toBe('image');
        expect(viewerKind('application/pdf', 'scan.png')).toBe('pdf');
    });

    it('falls back to the extension only when the MIME type is missing or generic', () => {
        expect(viewerKind(null, 'xray.JPG')).toBe('image');
        expect(viewerKind('application/octet-stream', 'lab.pdf')).toBe('pdf');
        expect(viewerKind('text/plain', 'lab.pdf')).toBe('other');
    });

    it('treats anything else as not previewable', () => {
        expect(viewerKind('application/zip', 'a.zip')).toBe('other');
        expect(viewerKind(null, null)).toBe('other');
    });
});

describe('typeLabel', () => {
    it('names the common types plainly', () => {
        expect(typeLabel('application/pdf')).toBe('PDF');
        expect(typeLabel('image/jpeg')).toBe('JPEG image');
        expect(typeLabel('image/png')).toBe('PNG image');
    });

    it('falls back to the extension', () => {
        expect(typeLabel('application/zip', 'a.zip')).toBe('ZIP file');
        expect(typeLabel(null, null)).toBe('File');
    });
});

describe('formatBytes', () => {
    it('formats sizes and hides an unknown size', () => {
        expect(formatBytes(null)).toBe('');
        expect(formatBytes(512)).toBe('512 B');
        expect(formatBytes(2048)).toBe('2 KB');
        expect(formatBytes(3 * 1024 * 1024)).toBe('3.0 MB');
    });
});
