export type Role = 'owner' | 'manager' | 'instructor' | 'front_desk';

export type Permission =
  | 'timetable.edit'
  | 'members.view'
  | 'checkin.use'
  | 'payments.take'
  | 'refunds.issue'
  | 'reports.view'
  | 'payouts.manage'
  | 'staff.manage'
  | 'classes.own'
  | 'registers.own';

const ROLE_PERMISSIONS: Record<Role, Permission[]> = {
  owner: ['timetable.edit', 'members.view', 'checkin.use', 'payments.take', 'refunds.issue', 'reports.view', 'payouts.manage', 'staff.manage'],
  manager: ['timetable.edit', 'members.view', 'checkin.use', 'payments.take', 'refunds.issue', 'reports.view'],
  instructor: ['classes.own', 'registers.own'],
  front_desk: ['checkin.use', 'payments.take', 'members.view'],
};

export interface StaffMember {
  role: Role;
  /** Single permissions an owner has granted on top of the role, e.g. reports.view for an instructor. */
  extraPermissions: Permission[];
}

export function can(staff: StaffMember, permission: Permission): boolean {
  return ROLE_PERMISSIONS[staff.role].includes(permission) || staff.extraPermissions.includes(permission);
}
