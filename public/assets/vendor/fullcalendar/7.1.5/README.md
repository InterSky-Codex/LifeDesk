# FullCalendar Standard

- Package: `fullcalendar`
- Version: `7.1.5`
- Source tarball: https://registry.npmjs.org/fullcalendar/-/fullcalendar-7.1.5.tgz
- Registry integrity: `sha512-xWxQ6Mn2GhiwY663/dinfeUTMq7066tJfEdKy5Dxw8UoC1g/Dp3x6bnMapHrX4MaOgxyUsXEdUvMFB6PbZlHpg==`
- License: MIT. See [LICENSE.md](./LICENSE.md). Copyright (c) 2026 Adam Shaw.
- Peer dependency declared by the package: `temporal-polyfill` `^1.0.7`.

## Included assets

- `all/global.js`
- `skeleton.css`
- `themes/classic/global.js`
- `themes/classic/theme.css`
- `themes/classic/palette.css`

Load `all/global.js` before `themes/classic/global.js`. The standard global bundle contains its browser runtime, including native Temporal support with an internal fallback. Inspection found no external imports, `require()` calls, or `temporal-polyfill` runtime reference in the bundle, so this vendored script-tag distribution does not need a separate polyfill file.

Only the FullCalendar Standard bundle and the Classic theme are included. No Premium or Scheduler assets are present.
