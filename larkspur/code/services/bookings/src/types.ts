export interface GymClass {
  id: string;
  studioId: string;
  title: string;
  startsAt: Date;
  capacity: number;
  instructorId: string | null;
}

export interface Booking {
  id: string;
  classId: string;
  memberId: string;
  source: 'app' | 'dashboard' | 'waitlist';
  createdAt: Date;
}
