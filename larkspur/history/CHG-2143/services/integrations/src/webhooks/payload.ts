import type { Booking, GymClass } from '../../../bookings/src/types';

export function bookingCreatedPayload(booking: Booking, gymClass: GymClass) {
  return {
    type: 'booking.created',
    created_at: booking.createdAt.toISOString(),
    data: {
      booking_id: booking.id,
      member_id: booking.memberId,
      class: { id: gymClass.id, title: gymClass.title, starts_at: gymClass.startsAt.toISOString() },
    },
  };
}
