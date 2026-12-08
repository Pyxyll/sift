import { useEffect } from 'react';

/** Stops the page behind a sheet from scrolling while the sheet is open. */
export function useScrollLock(active: boolean): void {
  useEffect(() => {
    if (!active) return;
    const { overflow, position } = document.body.style;
    document.body.style.overflow = 'hidden';
    document.body.style.position = 'fixed';
    return () => {
      document.body.style.overflow = overflow;
      document.body.style.position = position;
    };
  }, [active]);
}
