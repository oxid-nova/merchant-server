# Changelog

All changes of `oxid-nova/merchant-server` that ship. Versions follow semantic versioning.

## 0.2.0 — 2026-12-21

On `oxid-nova/merchant-sdk` 0.2.0, for a platform with the catalog module (kernel 0.7.0, domain 0.1.0).

- `GET /products/<sku>` shows a product of the platform catalog as JSON. The application reads it through
  the SDK at each request and keeps no copy. A SKU that the platform does not have is a 404.
- The module `acme/state-log` declares the scope `catalog:read`. The API client of the module needs it:
  `client:create … --scope=plugins:read --scope=catalog:read`.

## 0.1.0 — 2026-12-18

First release. An example merchant application (tier 3) on `oxid-nova/merchant-sdk` 0.1.0.

- One merchant module, `acme/state-log` (`modules/state-log`): it subscribes to `plugin.state_changed@1`, reads
  the name of the plugin through the public API and writes each change into its own table.
- HTTP interface: `POST /platform/events/<module>` (event endpoint of the SDK), `GET /state-changes` (the
  newest 500 changes), `GET /health`. A failure is the status 500 and a log line; it does not end the worker.
- Own PostgreSQL database; own container image `oxid-nova/merchant-server:<version>` on FrankenPHP in worker
  mode, with mutual TLS. `deploy/compose.yaml` runs the application and its database.
