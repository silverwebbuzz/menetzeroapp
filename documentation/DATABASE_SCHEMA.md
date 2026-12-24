# Database schema

76 tables, as of the 2026-12-17 baseline (first squashed 2026-09-03). The authoritative definition is
`database/schema/mysql-schema.sql`, dumped from the live database.

## How migrations work here

The 89 migrations that built the schema were squashed into that schema file on
2026-09-03, and the `migrations` table was emptied at the same time. They remain
in git history (commit `9f3f9aa` and earlier) if you ever need to read one.

`database/migrations/` now holds **one** file: `2026_09_03_000000_baseline_schema.php`.
It does nothing. It exists so the `migrations` table has a row marking the
baseline.

**From here on, every schema change is a new migration dated after the baseline.**
Never edit `mysql-schema.sql` to make a change — regenerate it (`php artisan
schema:dump`) only when squashing again, which should be rare.

### Regenerated 2026-12-17

The 2026-09-03 file could not be loaded into an empty database:
`client_subscriptions.active_company_key` was a STORED generated column built
from `company_id`, which also has an `ON DELETE CASCADE` foreign key, and
MariaDB refuses that pair on a fresh load. Migration
`2026_12_17_000001_make_client_subscriptions_active_key_virtual` made the
column VIRTUAL (same unique rule, cascade kept), and the baseline was
regenerated from the live database afterwards.

The file now ends with the `migrations` rows up to that point, so a fresh
`migrate` loads the schema and runs only what came later. When regenerating
from a phpMyAdmin export, keep structure and the `migrations` rows only:
never another table's data.

### Why the squash was necessary

Seven migrations had been deleted from the repo while their rows stayed in the
`migrations` table. As a result 29 tables — including `emission_factors`,
`subscription_plans`, `user_company_roles` and `permissions` — had no creating
migration at all, and the schema could not be rebuilt from the repository.

## Three login tables

This is the single most common source of bugs in this codebase. There is no
one "user" table:

| Table | Guard | Who |
|---|---|---|
| `users` | `web` | Workspace accounts |
| `consultants` | `consultant` | Agency logins — **own email and password**, not a `users` row |
| `admins` | `admin` | Super admin, at `/admin/login` |

`consultants.agency_company_id` is `nullOnDelete`, so deleting an agency company
does **not** remove its consultant login. `OrganisationDeletionService` deletes
it explicitly; anything else touching deletion must do the same.

Password resets need `password_reset_tokens`, `admin_password_reset_tokens` and
`consultant_password_reset_tokens` — one per guard, wired in `config/auth.php`.

## Where emissions data actually lives

```
companies → locations → measurements → measurement_data
```

`measurements` hangs off `location_id`, **not** `company_id`. Use
`Company::measurements()` (a `hasManyThrough`) to count real activity.

`carbon_emissions` and `carbon_calculations` are **legacy and empty** — nothing
writes to them. Admin screens used to count `carbon_emissions`, which is why
every company showed "0 emission entries" and read as dormant. Fixed
2026-09-03. Do not add new reads of those two tables; they are kept only so
existing relations resolve.

## Tables that look unused but are not

Each of these is referenced only through its Eloquent model, so a grep for the
table name returns nothing. Do not drop them:

| Table | Used by |
|---|---|
| `usage_tracking` | `UsageTrackingService` |
| `feature_flags` | `FeatureFlagService` |
| `company_invitations` | `StaffManagementController` |
| `emission_factor_selection_rules` | Admin emission management UI |
| `admin_password_reset_tokens`, `consultant_password_reset_tokens` | `config/auth.php` |

Before dropping any table, search for its **model class**, not just its name.

## Removed on 2026-09-03

Eleven empty, unreferenced tables were dropped, and their models deleted:

- `document_uploads`, `document_templates`, `document_processing_logs`,
  `document_usage_trackings` — an abandoned feature, no model or route
- `facilities` and the sector tables `agriculture_data`, `energy_data`,
  `industrial_data`, `transport_data`, `waste_data` — superseded by
  `measurement_data`; models existed but nothing ever queried them
- `emission_factor_update_log` — no model, no references

## Table groups

**Identity & access** — `users`, `consultants`, `admins`, `companies`,
`user_company_roles`, `company_custom_roles`, `company_custom_role_permissions`,
`permissions`, `role_templates`, `role_template_permissions`,
`company_invitations`, `user_active_context`, `sessions`, the three
`*_password_reset_tokens`

**Emissions** — `measurements`, `measurement_data`, `measurement_audit_trail`,
`locations`, `location_emission_boundaries`, `emission_sources_master`,
`emission_factors`, `emission_source_form_fields`, `emission_gwp_values`,
`emission_unit_conversions`, `emission_factor_selection_rules`,
`emission_industry_labels`, `master_industry_categories`

**Reporting & disclosure** — `reports`, `company_disclosures`,
`company_reporting_settings`, `base_year_restatements`, `structural_changes`,
`material_sustainability_topics`, `climate_risks`, `climate_opportunities`,
`sustainability_risks`, `transition_actions`, `reduction_targets`,
`esg_kpi_snapshots`, `esg_sustainability_targets`, `stakeholder_engagements`,
`supply_chain_suppliers`, `hris_kpi_import_logs`

**Billing** — `subscription_plans`, `client_subscriptions`, `plan_feature_rows`,
`client_payment_transactions`, `client_billing_methods`, `invoices`,
`payment_gateways`, `subscription_coupons`, `subscription_coupon_redemptions`,
`usage_tracking`, `feature_flags`, `scope3_addons`,
`admin_package_assignments`

**Consultant / agency** — `consultant_subscriptions`,
`consultant_client_engagements`, `consultant_subscription_addons`,
`consultant_documents`, `consultant_intro_requests`,
`consultant_public_inquiries`, `consultant_orders`

**AI bill reading** (added 2026-12-17, not in the baseline dump) —
`bill_uploads` keeps every uploaded bill: the file path on the private disk,
what the model read (`extraction`, never overwritten), the reviewer's
corrections (`reviewed_data`), the scope/CO2e result, tokens and cost. The
extraction/reviewed pairs are the test set for comparing models later, so do
not prune it. `bill_test_links` are the no-login `/bill_test/{token}` links,
managed with `php artisan bill-test:link`; deleting one keeps its uploads.
`smart_input_leads` (added 2026-12-18) are visitors who verified their email on
the public `/smart-inputs` demo; one row per email, so the two-bill allowance
cannot be reset by signing up again. Their bills are `bill_uploads` rows with
`smart_input_lead_id` set. **`removed_by_uploader_at` is not a delete**: it
only hides the bill from the visitor, who agreed on sign-up that it is kept;
the bill still counts towards their allowance.
In-app bills (added 2026-12-19, `/bills`) have `company_id` set. Approving one
writes ordinary `measurement_data` rows (`additional_data.import_source =
bill_upload`, the bill copied into `supporting_docs`); `saved_entry_ids` and
`saved_at` record them, and a saved bill cannot be saved again. Bills read per
subscription term are counted from `bill_uploads` against
`config('bills.allowances')`; `bill_top_ups` adds bought or granted packs
(`php artisan bills:grant`), each valid to its `expires_at`. Bill rows are kept
when a company is deleted (`company_id` is nulled); its top-ups are deleted.

**Abu Dhabi EAD MRV** (added 2026-12-22, `/reports/ead-mrv`) — `ead_facilities`
is one row per Abu Dhabi location (unique `location_id`) holding what EAD's
workbook asks that `locations` does not: permit and licence numbers,
coordinates, sector, products (JSON), contacts (JSON), methane yes/no and
optional typed explanations. Emissions are never stored there; they are read
from `measurement_data` (Scope 1, CO2 + CH4 at AR5, calendar year) each time;
an entry saved from a bill is placed in the calendar year by the invoice period
in its `additional_data`, not by its measurement. The evidence list and ZIP pack
read the entries' `supporting_docs`; nothing extra is stored.
`ead_facilities.mrv` (added 2026-12-24) is JSON holding the operator's own
statements for sheets 3d1 to 4J: per-stream tier and uncertainty keyed by
`source|fuel|unit` (not by F01, which moves), instruments, data gaps, roles,
QA procedures, mitigation measures. Null until saved; the approval data hash
ignores it while empty.
`ead_template_uploads` holds the blank EAD workbook each company uploads,
because EAD marks it confidential and it is not shipped with the app; the
export fills that copy. Both cascade with the company, and the template files
are deleted with it (`OrganisationDeletionService::collectFiles`).
`ead_approvals` (added 2026-12-23) is the operator's sign-off on one site's
workbook for one year, by emailed link: managed clients usually have no login.
Only `token_hash` is stored, never the token. `workbook_path` is the exact file
the approver saw; `data_hash` fingerprints the inputs, so an approval shows as
out of date once the data changes. Sending again sets earlier pending rows to
`cancelled`. Cascades with the company and location; files go with the company.
`ead_full_mrv_addons` (added 2026-12-24) is the paid Full MRV add-on: one row
per site and calendar year (unique `location_id, year`). Sites at or above
25,000 t need it before the workbook, evidence pack, approval or verifier link;
below the threshold it only decides whether a saved full MRV goes into the
workbook. `source` is `purchase`, `consultant_purchase` (then `paid_by_company_id`
is the agency) or `admin_grant`. `payment_transaction_id` is unique but has no
foreign key, like `bill_top_ups`. Enterprise (`config('ead.full_mrv.included_plan_codes')`)
has it without a row.
`ead_verifier_links` (added 2026-12-24) are read-only links for a verifier to one
site and year; only `token_hash` is stored. `ead_verifier_link_events` logs each
view and download. Both cascade with the company and location.

**Site & infrastructure** — `site_pages`, `site_settings`, `email_templates`,
`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`
