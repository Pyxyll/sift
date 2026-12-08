import type { Booking, GymClass } from '../../../bookings/src/types';

export interface Location {
  id: string;
  name: string;
  address: string;
}

export function bookingCreatedPayload(booking: Booking, gymClass: GymClass, location: Location | null) {
  return {
    type: 'booking.created',
    created_at: booking.createdAt.toISOString(),
    data: {
      booking_id: booking.id,
      member_id: booking.memberId,
      class: { id: gymClass.id, title: gymClass.title, starts_at: gymClass.startsAt.toISOString() },
      location: location ? { id: location.id, name: location.name, address: location.address } : null,
    },
  };
}
