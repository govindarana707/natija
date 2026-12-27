# B04.4 - Classes, Sections, Offerings and Cohorts

## Master management

Database-backed existing Classes & Sections page with projected reads, literal search, validated session filter, deterministic independent 15-row pagination, matching/total counts and empty states. Recent-session choices are bounded to 100. Models, design tokens, panel/table styles and authentication boundaries are reused.

Admin-only class/section creation and editing use separate scoped policies, strict input allowlists, NFC/trim/case/whitespace canonical master names and database uniqueness. Class display order respects the existing unsigned-smallint range. Official display spelling is retained. All writes serialize on the school singleton and revalidate the locked actor/version before writing a master and allowlisted audit event in one transaction. Referenced or archived masters are read-only through ordinary operations; no archive/delete/reopen or reference rewrite operation is added.

Master verification: 5 isolated MySQL functional/negative/atomicity tests passed / 88 assertions. Production Vite build passed. No development database writes, browser checks, seeding, migrations or schema changes. The framework policy regression remains explicit about newly approved mutation permissions; it does not grant a global Admin bypass.

## Offerings/cohorts

Next independent slice in this approved batch. Historical conversions, scope moves and closures require separately approved workflow rules and are not granted by master editing.
