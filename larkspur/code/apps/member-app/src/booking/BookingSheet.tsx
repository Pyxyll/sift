import { Sheet, SheetHeader } from '../ui/sheet';
import { useScrollLock } from '../lib/use-scroll-lock';
import { isLegacySafari } from '../lib/device';
import { ClassDetails, CancellationPolicy, SpotsLeft } from './parts';
import styles from './BookingSheet.module.css';

interface Props {
  classId: string;
  onBook: () => void;
  onClose: () => void;
}

export function BookingSheet({ classId, onBook, onClose }: Props) {
  const legacy = isLegacySafari();
  useScrollLock(true);

  return (
    <Sheet onClose={onClose}>
      <SheetHeader title="Book this class" onClose={onClose} />
      {/* Older iOS bounces the whole page when a fixed element scrolls, so the page lock handles it there. */}
      <div className={legacy ? styles.body : `${styles.body} ${styles.scroll}`}>
        <ClassDetails classId={classId} />
        <SpotsLeft classId={classId} />
        <CancellationPolicy classId={classId} />
        <button className={styles.book} onClick={onBook}>
          Book
        </button>
      </div>
    </Sheet>
  );
}
