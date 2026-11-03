import { describe, expect, it } from 'vitest';
import {
    clampPan,
    clampZoom,
    fitScale,
    panForZoom,
    useImageViewport,
} from './useImageViewport';

const stage = { w: 800, h: 600 };

describe('fitScale', () => {
    it('shrinks a large image to fit the stage', () => {
        expect(fitScale(stage, { w: 4000, h: 3000 }, 0)).toBeCloseTo(0.2);
    });

    it('never enlarges a small image', () => {
        expect(fitScale(stage, { w: 200, h: 100 }, 0)).toBe(1);
    });

    it('swaps width and height for a quarter turn', () => {
        // 1600x400 fits 800 wide (0.5); turned, it is 400x1600 and fits 600 tall.
        expect(fitScale(stage, { w: 1600, h: 400 }, 0)).toBeCloseTo(0.5);
        expect(fitScale(stage, { w: 1600, h: 400 }, 90)).toBeCloseTo(0.375);
    });

    it('is 1 until the stage and image are measured', () => {
        expect(fitScale({ w: 0, h: 0 }, { w: 100, h: 100 }, 0)).toBe(1);
        expect(fitScale(stage, { w: 0, h: 0 }, 0)).toBe(1);
    });
});

describe('clampPan', () => {
    it('keeps the image centred when it fits the stage', () => {
        expect(
            clampPan({ x: 50, y: -50 }, stage, { w: 400, h: 300 }, 0, 1),
        ).toEqual({ x: 0, y: 0 });
    });

    it('limits panning to the overflow on each side', () => {
        // 1600x1200 at scale 1 overflows an 800x600 stage by 400 / 300 per side.
        const pan = clampPan(
            { x: 999, y: -999 },
            stage,
            { w: 1600, h: 1200 },
            0,
            1,
        );
        expect(pan).toEqual({ x: 400, y: -300 });
    });
});

describe('clampZoom', () => {
    it('stays between fit and the maximum', () => {
        expect(clampZoom(0.2, 0.5)).toBe(1);
        expect(clampZoom(100, 0.5)).toBe(6);
    });

    it('lets a small image enlarge to at least 3x its own size', () => {
        // fit = 1 (small image): 3 / 1 = 3 is below the plain max of 5.
        expect(clampZoom(10, 1)).toBe(5);
        // fit = 0.2 (large image): allow up to 15x fit so the pixels are reachable.
        expect(clampZoom(100, 0.2)).toBe(15);
    });
});

describe('panForZoom', () => {
    it('keeps the point under the cursor fixed', () => {
        const anchor = { x: 100, y: 50 };
        const pan = panForZoom({ x: 0, y: 0 }, anchor, 1, 2);
        // A point at the anchor stays at the anchor after doubling.
        expect(pan).toEqual({ x: -100, y: -50 });
    });
});

describe('useImageViewport', () => {
    const ready = () => {
        const viewport = useImageViewport();
        viewport.setStage(stage);
        viewport.setNatural({ w: 1600, h: 1200 });
        return viewport;
    };

    it('starts fitted with no pan', () => {
        const viewport = ready();
        expect(viewport.zoomPercent.value).toBe(100);
        expect(viewport.isZoomed.value).toBe(false);
        expect(viewport.scale.value).toBeCloseTo(0.5);
    });

    it('ignores pan while fitted and allows it once zoomed', () => {
        const viewport = ready();
        viewport.panBy(40, 40);
        expect(viewport.transform.value).toContain('translate(0px, 0px)');

        viewport.zoomIn();
        viewport.zoomIn();
        viewport.panBy(40, 0);
        expect(viewport.transform.value).not.toContain('translate(0px, 0px)');
    });

    it('returns to fit and recentres on reset', () => {
        const viewport = ready();
        viewport.zoomTo(3, { x: 100, y: 100 });
        expect(viewport.isZoomed.value).toBe(true);
        viewport.reset();
        expect(viewport.zoomPercent.value).toBe(100);
        expect(viewport.transform.value).toContain('translate(0px, 0px)');
    });

    it('cannot zoom out past fit', () => {
        const viewport = ready();
        viewport.zoomOut();
        expect(viewport.zoomPercent.value).toBe(100);
    });

    it('re-fits after every rotation and wraps around', () => {
        const viewport = ready();
        viewport.zoomTo(3);
        viewport.rotate(1);
        expect(viewport.rotation.value).toBe(90);
        expect(viewport.zoomPercent.value).toBe(100);
        // 1600x1200 turned is 1200x1600: fits 600 tall -> 0.375.
        expect(viewport.scale.value).toBeCloseTo(0.375);

        viewport.rotate(-1);
        viewport.rotate(-1);
        expect(viewport.rotation.value).toBe(270);
    });

    it('toggles between fit and 2x', () => {
        const viewport = ready();
        viewport.toggleZoom();
        expect(viewport.zoomPercent.value).toBe(200);
        viewport.toggleZoom();
        expect(viewport.zoomPercent.value).toBe(100);
    });

    it('forgets the previous image on resetAll', () => {
        const viewport = ready();
        viewport.rotate(1);
        viewport.zoomTo(2);
        viewport.resetAll();
        expect(viewport.rotation.value).toBe(0);
        expect(viewport.zoomPercent.value).toBe(100);
        expect(viewport.natural.value).toEqual({ w: 0, h: 0 });
    });
});
