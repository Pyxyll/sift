---
title: Auth service
summary: How sign-in, sessions, two-factor codes, lockouts and staff roles work.
component: auth
updated: 84
---
## Sign-in

Members and staff sign in with email and password. Staff can also use Google SSO if their studio has turned it on.

Sessions last 30 days for members and 12 hours for staff. Signing out on one device doesn't sign out others; "Sign out everywhere" in account settings does.

## Two-factor codes

Six-digit codes, valid for 10 minutes. Codes are sent by email through PostLark. Each new request cancels the previous code.

Owners must use two-factor. It's optional for other staff and for members.

## Lockouts

Five failed attempts lock an account for 15 minutes. Support can unlock it early from the admin panel. The lock applies to the account, not the device.

## Staff roles

| Role | Can |
|---|---|
| Owner | Everything, including payouts, bank details and staff roles |
| Manager | Timetable, members, check-in, refunds, reports |
| Instructor | Their own classes and registers |
| Front desk | Check-in and taking payments at the desk |

Owners change roles in Settings > Staff. Owners can also grant single extra permissions, such as Reports for an instructor, without changing the role.

## Known gaps

- Changing your email address doesn't move pending two-factor codes to the new address until the next sign-in.
- Google SSO fails silently if the studio's Workspace admin blocks third-party apps.
