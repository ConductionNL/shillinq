# The BBV chart marks the posting role it can carry

The BBV chart marked only bank, receivables and payables, so a posting that needs another role was refused. Input VAT now books on the BCF claim (1150), the one account that clearly fits. Output VAT, revenue, advances, bank fees and the reinvestment reserve have no clearly fitting BBV account and stay refused by name; the seed records why in `_meta.unmarkedPostingRoles`, and a test checks that every unmarked role has a reason.

`BackfillPostingRoles` reads the seed, so existing BBV administrations get the same mark on their next repair run.

Story: ConductionNL/shillinq#4645
