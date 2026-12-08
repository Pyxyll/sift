export interface RegisterEntry {
  memberId: string;
  checkedInAt: Date | null;
  markedInApp: boolean;
}

/** A member counts as attended if they were checked in at the desk or ticked on the register in the app. */
export function attended(entries: RegisterEntry[]): number {
  return entries.filter((e) => e.checkedInAt !== null || e.markedInApp).length;
}
