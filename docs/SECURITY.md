# Campora — Security and Privacy Baseline

## Non-negotiable controls

- Enforce authorization in the API for every protected action.
- Apply least-privilege roles for users, moderators and administrators.
- Keep student verification documents private and separately access-controlled.
- Use short-lived signed URLs for private evidence.
- Verify video provider webhook signatures and process events idempotently.
- Rate-limit login, registration, password reset, comments, reactions, uploads and reports.
- Validate file metadata and enforce size/type/duration limits.
- Never trust client-side role, verification, moderation or payment state.
- Keep credentials and tokens out of Git, logs and client bundles.
- Maintain audit records for sensitive administrative actions.
- Provide account deletion and data correction workflows.
- Define retention periods for verification evidence and operational logs.
- Avoid exposing email addresses, phone numbers or student IDs through public APIs.

## Moderation and user safety

Provide reporting, review queues, moderation actions, appeals and account restrictions. Establish clear policies for harassment, impersonation, copyright infringement, dangerous content and personal information exposure.

## Privacy and compliance

Design for the Nigeria Data Protection Act and applicable regulations in launch and expansion markets. Complete a qualified legal/privacy review before public launch. Document purposes, lawful bases, retention, access controls, user rights and vendor data-processing arrangements.

## Release security checklist

- [ ] Dependency and secret scanning enabled.
- [ ] Production secrets configured outside source control.
- [ ] Database backups encrypted and restore-tested.
- [ ] Admin accounts protected with strong authentication.
- [ ] API authorization tests cover cross-user access.
- [ ] Private document access tests pass.
- [ ] Webhook signature and replay tests pass.
- [ ] Rate-limit tests pass.
- [ ] Error responses do not leak secrets or private data.
- [ ] Incident response and support escalation documented.
