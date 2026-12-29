# Tasks

- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [x] Define the template `statement-profit-and-loss-statement` in shillinq's register configuration
  - [x] Stamp `resultSection` on result lines, with unit tests
  - [x] The template as a seed object of the `report-templates` register, with a test on its slug, sections and filters
- [ ] Parity test: old profit and loss statement code against the template on a fixture
  - [ ] Waits on openregister#21469 (tree filter) and #21482 (sumexpr in the schema), and on #4283 for `postingDate`
- [ ] Point the screen, route, exports and schedules at the engine
  - [ ] Waits on openregister#21500 (a widget reads a comparison block of a section)
- [ ] Remove the old classes, routes and tests
