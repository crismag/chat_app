# Design system

The interface is standardised on **Material Dashboard PRO** as recorded in
[`crismag/development_design_systems/material-dashboard-pro`](https://github.com/crismag/development_design_systems/tree/main/material-dashboard-pro).
That folder is the reference for how a component should look and when to use it.
This page says where each one lives here, and which values differ on purpose.

The reference is plain HTML and CSS. Nothing is imported from it: its tokens and
component rules are restated in this application's own names, so there is no
runtime dependency on that repository and none on MUI.

## Where things live

| File | Holds |
| --- | --- |
| `web_app/src/styles/tokens.css` | Type, space, shape, motion, and the Light and Dark palettes |
| `web_app/src/styles/themes.css` | The eight named appearances, colours only |
| `web_app/src/styles/ui.css` | Shared components as global classes |
| `web_app/src/shared/layout/` | The shell: docked navigation, bar, breadcrumbs, phone navigation |

A component stylesheet uses `var(--…)` and does not invent a colour, a radius or
a duration.

## Components

| Material Dashboard PRO | Here | Used on |
| --- | --- | --- |
| Sidenav, and its mini form | `Sidenav.tsx` | Every screen from 1200px. Mini on Reflect, which has three columns of its own |
| Navbar with breadcrumbs | `AppShell.tsx`, `Breadcrumbs.tsx` | Above every docked page |
| Button, gradient | `.btn .btn-primary` | The one action a card or page is about |
| Button, outlined | `.btn .btn-secondary` | The action beside it |
| Button, text | `.btn .btn-ghost` | Tertiary actions |
| Input | `.input`, `.textarea`, `.label`, `.hint` | Every form |
| Tabs | `.segmented-tabs` > `.segmented-tab` | Notes, Messages, Community, Profile, the Reflections view switch |
| Card | `.card`, and the page modules' own cards | Everything that holds content |
| Badge | `.badge`, `.badge-*` | Visibility, authorship, sections |
| AuthCard | `AuthPage.module.css` | Sign in, create account, password reset |
| Gradient icon tile | `ChatLetters`, Intro | The four letters |
| Menu | `ActionMenu`, `ProfileMenu`, `InfoMenu` | Everywhere |

`.segmented-tab` is marked current by `aria-selected`, `aria-pressed` or
`aria-current="page"`. There is no class for it, so a tab cannot look chosen
without also saying so.

## Three layouts

| Window | Navigation |
| --- | --- |
| 1200px and up (`DOCKED_QUERY`) | Floating panel at the side, slim bar with breadcrumbs above the page |
| 860px to 1199px | A row of links in the header |
| Below 860px | A bar along the bottom |

The shell renders the docked panel or the header's links, never both.

## Appearances

Light and Dark are Material Dashboard PRO's own two. Light is what somebody who
has chosen nothing gets. The other eight are still there as colour choices: same
components, same shapes, same type, different palette. A new theme must restate
every colour token and nothing else; the gradient on buttons is derived from its
accent.

## Where a value differs from the reference

| Reference | Here | Why |
| --- | --- | --- |
| Body text `#737373` | `#666666` | 4.35:1 on the grey canvas, under the 4.5:1 that small text needs |
| Dark accent `#344767` | Fill only; links, rings and lines use `#a9bfe6` | The slate is nearly invisible as a line on `#1d1d1d` |
| Pink is the brand accent | Pink is Heart's colour | The four section colours are the product's structure, so no single one can also mean "press this" |
| Warning and success as text | Darker amber and green | The originals are about 2.5:1 on white |
| Alerts as white on a gradient | Tinted panel, coloured text | White on the success and warning gradients fails contrast |
| Material Icons font | The existing inline SVG set | Works offline, and an icon never shows as its own name while a font loads |
| Buttons 32px and 40px | Same with a pointer; 44px and 48px on a phone | A thumb is not a pointer |
| One typeface | Inter, and a serif for a quoted Bible passage only | Scripture should not look like something the reader or the assistant wrote |

Inter is bundled from `@fontsource-variable/inter`, not fetched from Google.
