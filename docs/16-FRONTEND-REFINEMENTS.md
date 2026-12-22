# F15 — Frontend refinements

F15.1: dashboard Enter Marks/Generate Result and pending-work actions now link to
existing marks-entry/results previews (verification uses `#review`). No placeholder
modal triggers remain on those actions. Focused dashboard tests and Pint passed.
Frontend freeze remains pending; no browser or visual checks performed.

F15.2: pending work now names configured Social Studies; activities use Anita's
Class 10 Social Studies and Sita's Class 9 Mathematics assignments without claiming
saved marks. Assignment/examination fixtures and illustrative aggregate counts are
unchanged. Cross-fixture Node checks, dashboard/unit tests and Pint passed.

F15.3: replaced the two invalid single-byte middle dots with UTF-8 middle dots in
the shared admin layout and sessions preview note. Text/layout are unchanged.
Strict UTF-8 decoding, regression tests, focused route tests and Pint passed.

F15.4: validated Administrator success reveals an explicit Admin Dashboard Preview
link, matching Teacher success. Input changes/page exit hide both links. Preview
routes remain restricted and no authenticated session is created. Focused login/
dashboard tests, Node state checks, syntax, Pint and build passed.

F16 closeout: owner acceptance now authorizes frontend freeze, superseding the F15
pending-freeze note. Final checks passed: 50 Laravel tests / 390 assertions, 62 Node
tests, build, Pint, 91 PHP / 60 JS/MJS syntax checks, UTF-8, diff and all 21 preview
route restrictions. No browser/visual verification performed. See the F16 handoff;
backend implementation remains unstarted.
