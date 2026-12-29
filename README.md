<div align="center">

<a href="https://github.com/Kwelie-com/accounting"><img src="https://raw.githubusercontent.com/Kwelie-com/accounting/main/public/css/kwelie_logo.png" alt="KWELIE" width="160"/></a>

# KWELIE Bank

**Bank accounts, statement imports, and reconciliation for KWELIE.**

[![Version](https://img.shields.io/badge/version-1.12-blue.svg)](https://github.com/Kwelie-com/Bank/tags)
[![License](https://img.shields.io/badge/License-AGPL--3.0-blue.svg)](./LICENSE)
[![Part of KWELIE](https://img.shields.io/badge/part%20of-KWELIE-0F5C46.svg)](https://github.com/Kwelie-com/accounting)

</div>

## About

The Bank module adds full bank-account management to the
[KWELIE accounting system](https://github.com/Kwelie-com/accounting): import
statements, reconcile transactions against them, and keep your cash accounts
truthful. Its entire management surface is also declared to the
[AIChat](https://github.com/Kwelie-com/AIChat) assistant, so anything you can
do in the module (except statement imports) can be done conversationally —
each action gated by the matching Bank role behind a confirmation card.

## Features

- **Bank accounts** — manage accounts, with the parent account and
  unallocated/suspense account configured under
  **Administrator → Settings → Bank**.
- **Statement imports** — import bank statements (OFX + AI).
- **Reconciliation** — reconcile, split, un-reconcile, and delete
  unreconciled transactions.
- **Bank statements** — generate statements for any account.
- **AI-driven management** — add/delete accounts, reconcile, split, and more
  from AIChat, each behind a role-checked confirmation card.
- **Document attachments** — attach receipts and proof-of-payment files to
  bank journal entries via the core document store.

## Installation

1. Copy this folder into your KWELIE instance's `private/modules/Bank/`.
2. Activate the module under **Administrator → Module Manager**.
3. Set the parent + unallocated/suspense accounts under
   **Administrator → Settings → Bank**.

## Links

- [KWELIE accounting system (core)](https://github.com/Kwelie-com/accounting)
- [Kwelie-com organization](https://github.com/Kwelie-com)
- [kwelie.com](https://kwelie.com) — managed hosting for KWELIE

## License

AGPL-3.0 — see [LICENSE](./LICENSE). The KWELIE name and logo are trademarks
of Kwelie-com.