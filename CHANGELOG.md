# Changelog

## v2.0.0 - 2026-12-14

- **Breaking:** without an overridden `subscriptions()` hook, the stream now watches `ListChanged::touch()` instead of closing right away.
- Add `ListChanged::touch()` / `ListChanged::versions()`: notify every open stream with a single cache write, no loop to write.
- Add a heartbeat (`: ping` SSE comment) so a gone client frees its worker within about two intervals instead of holding it until the hook returns.
- Stop the stream as soon as the client is gone, and close it after `maxDuration`.
- Add `StreamOptions` and `listChangedOptions()` to tune the poll interval, heartbeat and max duration.
- Custom hooks can `yield null` while they wait so the stream stays responsive.

## v1.0.0 - 2026-12-14

- Stream `notifications/tools/list_changed`, `notifications/prompts/list_changed` and `notifications/resources/list_changed` on `subscriptions/listen` through the `StreamsListChanged` trait.
