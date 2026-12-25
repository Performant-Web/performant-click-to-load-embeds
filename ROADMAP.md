# Roadmap

**Now: v0.1** (the free scope in SPEC §6, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** the provider registry with its three providers (`Providers`, F1) and the detector (`Detector`) first, because everything else calls them; then the placeholder (F3) and the render filters (F2); then the click (F5), local thumbnails (F4), the backfill and WP-CLI (F6), settings (F7) and status (F8). The test that records every request before a click (SPEC §5.1) comes with the first placeholder.

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §6 (in the Pro repo, once v0.1 ships).

**Then: v0.2** (SPEC §6 F9 to F11, the parity update in §4, §12 for behaviour). Mike, 2026-12-25: v0.2 issues do not wait for the v0.1 release; the planner files them once this is merged, and the same pickup rules apply.

**v0.2 build order:** `Sizing` and the new settings keys with their screen fields (F9) first, because `Placeholder` reads them; then `ThumbnailQuality` with the changes to `Thumbnails`, `Backfill` and `Cli` (`--refresh`) (F10); then `Builders\Elementor` and the *Page builders* switch (F11), after its open question in SPEC §13 is answered. Each ships with its §12 tests.

**After v0.2:** feedback from the first users, VideoObject microdata if Mike decides it (SPEC §11, 8), then the Pro candidates in SPEC §6 (in the Pro repo).
