# SMS provider errors fail a reminder, not the run

A provider that throws on send marks that reminder `failed` with a reason and the run goes on with the next appointment; the channel stays active. A failed reminder inside the channel's window is tried again until the channel's `retryCount` is used.

Story: ConductionNL/shillinq#4557
