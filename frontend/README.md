# frontend

This template should help get you started developing with Vue 3 in Vite.

## Recommended IDE Setup

[VS Code](https://code.visualstudio.com/) + [Vue (Official)](https://marketplace.visualstudio.com/items?itemName=Vue.volar) (and disable Vetur).

## Recommended Browser Setup

- Chromium-based browsers (Chrome, Edge, Brave, etc.):
  - [Vue.js devtools](https://chromewebstore.google.com/detail/vuejs-devtools/nhdogjmejiglipccpnnnanhbledajbpd)
  - [Turn on Custom Object Formatter in Chrome DevTools](http://bit.ly/object-formatters)
- Firefox:
  - [Vue.js devtools](https://addons.mozilla.org/en-US/firefox/addon/vue-js-devtools/)
  - [Turn on Custom Object Formatter in Firefox DevTools](https://fxdx.dev/firefox-devtools-custom-object-formatters/)

## Type Support for `.vue` Imports in TS

TypeScript cannot handle type information for `.vue` imports by default, so we replace the `tsc` CLI with `vue-tsc` for type checking. In editors, we need [Volar](https://marketplace.visualstudio.com/items?itemName=Vue.volar) to make the TypeScript language service aware of `.vue` types.

## Customize configuration

See [Vite Configuration Reference](https://vite.dev/config/).

## Project Setup

```sh
npm install
```

### Compile and Hot-Reload for Development

```sh
npm run dev
```

### Type-Check, Compile and Minify for Production

```sh
npm run build
```

## Marketplace Matched Items

Students can browse both matching directions at `/marketplace/matched-items`.
The page loads source groups in server order and deduplicates source IDs across
pages. Use Refresh to update the groups after listings change. The backend
contract and examples are in the [Marketplace matching API guide](../backend/MARKETPLACE_MATCHING_API.md).

Recommendation cards open the listing details modal. When the server enables
matched creation, Matching Items offers Request Item and Matching Wanted Posts
offers Offer Item. Both actions show the current source and target terms before
sending. Retry an uncertain submission with the same identifier from the
pending submission notice. After reloading the page, check Item Requests before
starting another attempt.

Item Requests at `/my-requests` includes Incoming and Outgoing Browse requests,
matched requests, and offers. Open a transaction to see its latest details and
permitted actions. A Wanted owner confirms an offer before the provider can
schedule. Completion records the provider's report after the scheduled meeting.
The existing Browse workflow and seller listing routes remain available. The
navigation bell opens recent Marketplace events and their authorized transaction
details.

Run `npm run type-check` and `npm run build-only` to verify the client.
Use isolated browser fixtures or a verified disposable database for testing.
Follow the rollout and migration checklist before enabling creation in a shared
environment. [Transaction API and rollout guide](../backend/MARKETPLACE_TRANSACTION_API.md)
