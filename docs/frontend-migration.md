# Frontend migration

The client portal is a set of jQuery pages. Replace one widget at a time on the live page. Do not rewrite the portal in one release.

## What to ship first

Put `<positions-table>` on the positions page, next to the old table if needed. The custom element loads `GET /api/accounts/{id}/positions`, renders with `textContent`, and listens for `position.updated`. Removing the tag closes the socket and stops the poll. The jQuery page only places the tag.

The tag is the easy part. The caller still changes: the old widget asked `positions.php?login=`. The new one needs a Sanctum token and the internal `trading_accounts.id`. Keep that mapping in the host page until the portal session can supply both.

Leave `positions.php` up until that page is cut over. A per-page switch keeps live clients working.

## Why a custom element

The host stays jQuery. Adding a tag does not introduce a second framework. Shadow DOM keeps `#positions` selectors and the old table CSS off the new widget while both are on the page. The cost is that portal CSS does not style the widget until a design system exists, so the element carries its own styles.

`comment` is untrusted. The widget clones static `<template>` markup and writes every cell with `textContent`. The shadow tree also keeps that markup out of the portal's selectors.

A later React tree can mount inside the same element. The page keeps the tag. Replacing the tag with a React root is a page edit.

## What waits

The rest of the portal, a shared design system, shared session state across widgets, and removing jQuery. One custom element per widget is the right split while pages are still independent. Once many widgets must share session state or one design system, revisit that split.

Rejected for this first slice: a plain module with `mount()` (the host must start and stop it, and the table shares the page DOM) and React now (a second runtime inside the jQuery portal).
