## MODIFIED Requirements

### Requirement: Low-stock and spending-limit alerts use channels OpenRegister delivers on

The low-stock alert SHALL be sent on `nc-notification`. The spending-limit escalation SHALL be sent on `nc-notification` and `email`. Neither SHALL name a channel outside OpenRegister's list (`nc-notification`, `email`, `activity`, `webhook`, `talk`, `web-push`).

#### Scenario: The low-stock alert uses a delivered channel
@e2e exclude covered by tests/Unit/Settings/NotificationChannelsTest.php::testEveryRuleUsesAChannelOpenRegisterKnows (phpunit)

- GIVEN `InventoryReorderRule.lowStockAlert`
- WHEN its channels are read
- THEN they are all in OpenRegister's list

#### Scenario: The spending-limit escalation uses a delivered channel
@e2e exclude covered by tests/Unit/Settings/NotificationChannelsTest.php::testEveryRuleUsesAChannelOpenRegisterKnows (phpunit)

- GIVEN `InventoryReorderRule.spendingLimitExceeded`
- WHEN its channels are read
- THEN they are all in OpenRegister's list
