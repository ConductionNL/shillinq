# Proposal: notification-channel-exceptions

## Why

Three notification rules named channels OpenRegister does not deliver on (`{alertChannel}`, `dashboard`, `sms`), so those alerts never reached anyone. The guard test `NotificationChannelsTest` recorded them as known exceptions (shillinq#4307).

## What changes

- `InventoryReorderRule.lowStockAlert` names `nc-notification`. OpenRegister takes a fixed list of channels, not a placeholder, so the per-rule choice in `alertChannel` can no longer pick the channel at dispatch. The field stays stored; making OpenRegister honour a per-rule channel is a follow-up for OpenRegister.
- `InventoryReorderRule.spendingLimitExceeded` names `nc-notification` and `email` (the old `dashboard` was the in-app notification).
- `BookingSmsReminderChannel.onBookingReminderDue` moves from `x-openregister-notifications` to `x-shillinq-sms-dispatch`. SMS goes out through the openconnector connector read by `SmsReminderDispatcher`; OpenRegister's engine never delivered it, so the rule no longer pretends to.
- `KNOWN_EXCEPTIONS` in the guard test is empty.

Story: ConductionNL/shillinq#4308.
