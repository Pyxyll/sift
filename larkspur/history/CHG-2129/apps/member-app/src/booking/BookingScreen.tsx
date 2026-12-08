import { Page, PageHeader } from '../ui/page';
import { ClassDetails, CancellationPolicy, SpotsLeft } from './parts';

interface Props {
  classId: string;
  onBook: () => void;
  onBack: () => void;
}

export function BookingScreen({ classId, onBook, onBack }: Props) {
  return (
    <Page>
      <PageHeader title="Book this class" onBack={onBack} />
      <ClassDetails classId={classId} />
      <SpotsLeft classId={classId} />
      <CancellationPolicy classId={classId} />
      <button className="book" onClick={onBook}>
        Book
      </button>
    </Page>
  );
}
