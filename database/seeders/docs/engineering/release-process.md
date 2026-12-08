---
title: Release process
summary: How changes reach production, how to roll back, and where changes are logged.
component: 
updated: 35
---
## Services and dashboard

Merged changes deploy several times a day. Anything with visible behaviour change ships behind a flag (see [Feature flags](feature-flags)).

## Member app

Releases go out roughly weekly, tested in the device lab first. Members get the new version the next time they open the app.

## Config changes

Routing, provider settings and other config changes don't need a deploy, but they are changes. Log them like any deploy.

## The change log

Every deploy, config change, flag change and provider notice gets a CHG number in the change log, with what changed and who did it. When something breaks suddenly, the change log is the first place to look.

## Rolling back

Turn the flag off if there is one. Otherwise revert and deploy. For the member app, the previous version can be re-published in a few minutes.
