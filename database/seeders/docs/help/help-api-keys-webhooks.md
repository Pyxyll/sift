---
title: API keys and webhooks
summary: Creating and revoking API keys, and rotating your webhook signing secret safely.
component: integrations
updated: 18
---
## API keys

Create keys in Settings > API. Treat a key like a password.

**If a key is exposed**, for example pushed to a public code repository, revoke it in Settings > API straight away and create a new one. Revoking takes effect immediately. Then tell support, so we can check whether it was used.

## Webhook signing secret

Every webhook we send is signed with your signing secret. When you rotate the secret in Settings > Webhooks, we sign with both the old and the new secret for 24 hours, so your endpoint keeps working while you update it.

Missed webhooks can be replayed from Settings > Webhooks for up to 24 hours.
