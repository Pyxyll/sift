---
title: Member app
summary: The app members use to book and pay: supported devices, releases and how bottom sheets have broken before.
component: member_app
updated: 6
---
The member app is a web app that members can add to their home screen. It's the same code on every device.

## Supported devices

We officially support the last two major versions of iOS Safari and of Chrome on Android. The device lab has iOS 17 and 18, and Android 13 to 15.

iOS 16 is out of support but still about 9% of member sessions, mostly older iPhones. We treat a breakage there as a bug, because those members can't book.

## Releases

The app ships roughly once a week. Release 4.18 replaced the full-page booking screen with a bottom sheet (CHG-2129). 4.18.1 fixed profile photo uploads on Android.

## Bottom sheets

Bottom sheets have broken scrolling on older iOS versions before: in 2026 a sheet used a scroll lock that iOS 15 doesn't support, and members couldn't reach the Book button. If members on an older iPhone say they can't scroll after an update, check whether the update introduced or changed a bottom sheet.

## Cached versions

Members who added the app to their home screen before version 4.0 can be stuck on a cached copy. Removing and re-adding it fixes that.
