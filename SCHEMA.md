# BoutikFlow — Data Schema

This document describes the data model of the app, **reverse-engineered from the frontend mock data**.
The backend has no domain tables yet: every Laravel controller only renders an Inertia page, and all
business data lives in in-memory Vue stores. Only the auth tables (`users`, `passkeys`, …) exist as migrations.

**Mock data sources**

| File                                                                                                                 | Holds                                                                   |
| -------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------- |
| [resources/js/components/boutikflow/types.ts](resources/js/components/boutikflow/types.ts)                           | TypeScript interfaces and enums                                         |
| [resources/js/components/boutikflow/useBoutikFlowStore.ts](resources/js/components/boutikflow/useBoutikFlowStore.ts) | Tenants, shops, leases, invoices, receipts, sequences, billing settings |
| [resources/js/components/boutikflow/zonesData.ts](resources/js/components/boutikflow/zonesData.ts)                   | Zones (complexes)                                                       |
| [resources/js/components/boutikflow/usersData.ts](resources/js/components/boutikflow/usersData.ts)                   | Staff users, roles, permissions                                         |
| [resources/js/components/boutikflow/operations.ts](resources/js/components/boutikflow/operations.ts)                 | Work orders                                                             |
| [resources/js/components/boutikflow/shopLogs.ts](resources/js/components/boutikflow/shopLogs.ts)                     | Issues (shop reports), comments, collector history                      |
| [resources/js/components/boutikflow/reminders.ts](resources/js/components/boutikflow/reminders.ts)                   | Reminder settings and reminder log                                      |
| [resources/js/components/boutikflow/ManagerExtras.vue](resources/js/components/boutikflow/ManagerExtras.vue)         | General settings (company, currency, grace days, late fee)              |

Reference date used by the mock data: `TODAY = 2026-12-09`. Currency: **FCFA** (integer amounts, no decimals).

---

## 1. Entity-relationship diagram

```mermaid
erDiagram
    ZONE ||--o{ SHOP : contains
    ZONE }o--|| USER : "rent collector"
    ZONE }o--o{ USER : "access (zone_user)"
    ZONE ||--o{ COLLECTOR_STINT : "history of"
    USER ||--o{ COLLECTOR_STINT : ""
    ROLE ||--o{ USER : has
    ROLE }o--o{ PERMISSION : "grants (permission_role)"

    USER ||--o| TENANT : "logs in as"
    TENANT ||--o{ LEASE : signs
    SHOP ||--o{ LEASE : "rented through"

    LEASE ||--o{ INVOICE : bills
    INVOICE ||--|{ INVOICE_ITEM : "line items"
    TENANT ||--o{ PAYMENT : makes
    PAYMENT ||--|{ RECEIPT : "split into"
    INVOICE ||--o{ RECEIPT : "paid by"
    INVOICE ||--o{ REMINDER : "chased by"

    SHOP ||--o{ WORK_ORDER : has
    WORK_ORDER ||--o{ CHECKLIST_ITEM : has
    SHOP ||--o{ ISSUE : has
    ISSUE ||--o{ ISSUE_COMMENT : has
    USER ||--o{ ISSUE : "reports / handles"
    USER ||--o{ NOTIFICATION : receives
```

---

## 2. Enums

| Enum              | Values                                                                                       | Used by                                                                                    |
| ----------------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| `ShopStatus`      | `paid`, `due_soon`, `overdue`, `available`                                                   | `shops.status`                                                                             |
| `BillingCycle`    | `Monthly` (×1), `Quarterly` (×3), `Yearly` (×12)                                             | `leases.billing_cycle`                                                                     |
| `LeaseStatus`     | `Active`, `Ended` (stored). `Expiring Soon` is derived: active and `end_date` within 90 days | `leases.status`                                                                            |
| `InvoiceStatus`   | `Paid`, `Partial`, `Due Soon`, `Overdue`                                                     | `invoices.status`                                                                          |
| `PaymentMethod`   | `Cash`, `Mobile Money`, `Bank Transfer`                                                      | `receipts.payment_method`                                                                  |
| `OpType`          | `Repair`, `Maintenance`, `Cleaning`, `Inspection`, `Move-in`, `Move-out`, `Security`         | `work_orders.type`                                                                         |
| `Priority`        | `Low`, `Medium`, `High`, `Urgent`                                                            | `work_orders.priority`                                                                     |
| `OpStatus`        | `Open`, `Scheduled`, `In progress`, `Done`                                                   | `work_orders.status`                                                                       |
| `IssueCategory`   | `Plumbing`, `Electrical`, `Security`, `Cleanliness`, `Structural`, `Tenant complaint`        | `issues.category`                                                                          |
| `Severity`        | `Low`, `Medium`, `High`                                                                      | `issues.severity`                                                                          |
| `IssueStatus`     | `Open`, `In progress`, `Resolved`                                                            | `issues.status`                                                                            |
| `ReminderChannel` | `SMS`, `Email`, `WhatsApp`                                                                   | `reminders.channel`                                                                        |
| `ReminderLevel`   | `Friendly`, `Firm`, `Final notice`                                                           | `reminders.level`                                                                          |
| `UserRole` (UI)   | `manager`, `tenant`                                                                          | portal switch, derived from `users.role` (`Tenant` → tenant portal, otherwise manager app) |

---

## 3. Core entities

Column names below are given in `snake_case` (as they would be in Laravel migrations); the mock uses the
`camelCase` equivalent.

**Ids:** every table uses an auto-increment `unsignedBigInteger id` primary key (matching the existing `users.id`).
The mock's slug ids (`shop-a01`, `ten-techhub`, `lease-a01`, ...) are only seed references and are not stored,
except where a human-readable code is useful (`zones.slug`, `shops.code`, `invoices.invoice_number`, `receipts.receipt_number`).
All foreign keys are `unsignedBigInteger` and indexed.

### 3.1 `zones` (a.k.a. _complexes_)

A commercial building / site. The shops' `complexId` points here.

| Column       | Type            | Notes                                                                                                 |
| ------------ | --------------- | ----------------------------------------------------------------------------------------------------- |
| `id`         | PK              |                                                                                                       |
| `slug`       | string, unique  | `central-plaza`, `akwa-gallery` (the mock id)                                                         |
| `name`       | string          | `Central Market Plaza`                                                                                |
| `location`   | string          | District / neighbourhood (`district` in the older `Complex` type)                                     |
| `address`    | string          |                                                                                                       |
| `town`       | string          | `Douala`                                                                                              |
| `lat`, `lng` | decimal         | Used for the OpenStreetMap embed                                                                      |
| `manager_id` | FK → `users.id` | The rent collector responsible for this zone (one per zone). Access for other staff is in `zone_user` |

> The older `Complex` type also carries `blocks: string[]` (`['Block A']`); shops store their block as free text.

#### `zone_user` (who can see and work in a zone)

| Column    | Type            | Notes                                                                                                                                  |
| --------- | --------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `zone_id` | FK → `zones.id` |                                                                                                                                        |
| `user_id` | FK → `users.id` | Composite PK (`zone_id`, `user_id`). Administrators need no rows (they see all zones). A zone's `manager_id` must also have a row here |

**Mock rows: 2** — Central Market Plaza (manager `u2`), Akwa Commercial Gallery (manager `u1`).

### 3.2 `tenants`

A business renting one or more shops.

| Column            | Type                    | Notes                                                                                                                               |
| ----------------- | ----------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `id`              | PK                      | Mock: `ten-maison-elegance` is the tenant shown in the portal                                                                       |
| `user_id`         | FK → `users.id`, unique | The tenant's login account. Created in the same transaction as the tenant; password, email, phone and access are managed in `users` |
| `business_name`   | string                  |                                                                                                                                     |
| `contact_name`    | string                  | Contact person; email and phone live on the linked `users` row                                                                      |
| `category`        | string                  | Trade, e.g. `Fine Jewelry`                                                                                                          |
| `joined_date`     | date                    |                                                                                                                                     |
| `avatar_initials` | string(2)               | Derived from business name on create                                                                                                |
| `accent_color`    | string (hex)            | UI colour                                                                                                                           |

**Mock rows: 14.** A tenant has no zone of its own: its zones are those of its leases (a tenant can rent in several zones).

### 3.3 `shops` (shop units)

| Column         | Type              | Notes                                                                                                                                                              |
| -------------- | ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `id`           | PK                |                                                                                                                                                                    |
| `code`         | string, unique    | `A-01`, `B-104` (upper-cased)                                                                                                                                      |
| `zone_id`      | FK → `zones.id`   | `complexId` in the mock. The zone name is read through this key                                                                                                    |
| `block`        | string            | `Block A`                                                                                                                                                          |
| `floor`        | string            | `Ground Floor`, `1st Floor · Gallery Wing`                                                                                                                         |
| `area_sqm`     | integer           |                                                                                                                                                                    |
| `monthly_rent` | integer (FCFA)    |                                                                                                                                                                    |
| `min_months`   | integer, nullable | Months payable up front before move-in (default 3)                                                                                                                 |
| `status`       | `ShopStatus`      | Stored for fast filtering; recomputed from the shop's unpaid invoices in the same transaction as every payment or invoice. `available` when it has no active lease |
| `amenities`    | json (string[])   | `['3-Phase Power', 'AC Pre-wired']`                                                                                                                                |

The current lease and tenant are **not stored on the shop**: the current lease is the one with this `shop_id` and
`status = Active` (at most one, enforced by the app). This avoids two sources of truth and a circular foreign key.

**Mock rows: 28** — 23 occupied, 5 available (A-05, A-09, A-12, B-05, B-08).

### 3.4 `leases` (shown in the UI as _Subscriptions_)

| Column             | Type              | Notes                                                                                           |
| ------------------ | ----------------- | ----------------------------------------------------------------------------------------------- |
| `id`               | PK                |                                                                                                 |
| `shop_id`          | FK → `shops.id`   | Zone and shop code are read through the shop                                                    |
| `tenant_id`        | FK → `tenants.id` |                                                                                                 |
| `monthly_rent`     | integer           | Negotiated; overwrites `shops.monthly_rent` on create                                           |
| `billing_cycle`    | `BillingCycle`    | Invoice amount = `monthly_rent × cycle months`                                                  |
| `start_date`       | date              |                                                                                                 |
| `end_date`         | date              | Default: start + 2 years                                                                        |
| `security_deposit` | integer           | Typically 2 × monthly rent                                                                      |
| `status`           | `LeaseStatus`     | `Active` or `Ended`. A shop can be re-let: the old lease becomes `Ended` and keeps its invoices |
| `ended_at`         | date, nullable    | Set when the lease ends (early or at expiry)                                                    |

"New this month" and `Expiring Soon` are derived from `start_date` / `end_date`, not stored.

**Mock rows: 23.**

### 3.5 `invoices`

| Column                       | Type                      | Notes                                                                                                              |
| ---------------------------- | ------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| `id`                         | PK                        |                                                                                                                    |
| `invoice_number`             | string, unique            | `INV-{year}-{sequence}` (mock next sequence: 1225); the year comes from the issue date                             |
| `lease_id`                   | FK → `leases.id`          | Shop, tenant and zone are read through the lease                                                                   |
| `period_start`, `period_end` | date                      | Billing period covered                                                                                             |
| `period_label`               | string                    | Display text: `December 2026 Rent`, `Q4 2026 Rent`, `2026 Rent`                                                    |
| `due_date`                   | date                      | Default: issue date + `billing.due_in_days` (10)                                                                   |
| `amount_due`                 | integer                   | Sum of items                                                                                                       |
| `amount_paid`                | integer                   | **Cached** total of this invoice's receipts; updated in the same transaction as each receipt, never edited by hand |
| `status`                     | `InvoiceStatus`           | Stored. Set on payment, and moved to `Overdue` by a daily scheduled job when `due_date` passes with a balance      |
| `created_by`                 | FK → `users.id`, nullable | `null` = automatic billing                                                                                         |
| `created_at`                 | timestamp                 |                                                                                                                    |

Unique (`lease_id`, `period_start`) prevents billing a lease twice for the same period. `days_late` is derived from `due_date` and today, not stored.

#### `invoice_items` (embedded `items[]` in the mock)

| Column        | Type                         | Notes                                                      |
| ------------- | ---------------------------- | ---------------------------------------------------------- |
| `invoice_id`  | FK → `invoices.id` (cascade) |                                                            |
| `description` | string                       | `Monthly Base Rent — Shop A-07`, `Common Area Maintenance` |
| `amount`      | integer                      |                                                            |

**Mock rows: 17 invoices** (4 Overdue, 3 Partial, 1 Due Soon, 9 Paid), 2 items each.

### 3.6 `payments` and `receipts`

A **payment** is what the tenant actually handed over. It is split over open invoices, oldest due date first
(see `allocatePayment`), and each part becomes one **receipt** (one receipt per invoice).

#### `payments`

| Column           | Type                      | Notes                                                          |
| ---------------- | ------------------------- | -------------------------------------------------------------- |
| `id`             | PK                        |                                                                |
| `tenant_id`      | FK → `tenants.id`         |                                                                |
| `amount`         | integer                   | Total handed over; equals the sum of its receipts              |
| `payment_method` | `PaymentMethod`           |                                                                |
| `reference_id`   | string                    | Bank / MoMo ref, or generated `BF-xxxxxx`                      |
| `payer_phone`    | string, nullable          | Mobile Money only                                              |
| `paid_at`        | datetime                  |                                                                |
| `recorded_by`    | FK → `users.id`, nullable | `null` = tenant self-pay (shown as `BoutikFlow Auto-Clearing`) |

#### `receipts`

| Column                                                     | Type                      | Notes                                                                                         |
| ---------------------------------------------------------- | ------------------------- | --------------------------------------------------------------------------------------------- |
| `id`                                                       | PK                        |                                                                                               |
| `receipt_number`                                           | string, unique            | `REC-{year}-{sequence:04}` (mock next sequence: 842), zero-padded so the format never changes |
| `payment_id`                                               | FK → `payments.id`        |                                                                                               |
| `invoice_id`                                               | FK → `invoices.id`        |                                                                                               |
| `invoice_number`, `shop_code`, `zone_name`                 | string                    | _Snapshot_ at payment time (receipts are legal documents and must not change later)           |
| `tenant_business_name`, `tenant_contact_name`              | string                    | _Snapshot_ at payment time                                                                    |
| `period_label`                                             | string                    | Copied from invoice                                                                           |
| `amount_paid`                                              | integer                   | Capped at the invoice balance                                                                 |
| `previous_balance`                                         | integer                   | Balance before this payment                                                                   |
| `remaining_balance`                                        | integer                   | Balance after this payment                                                                    |
| `payment_method`, `reference_id`, `payer_phone`, `paid_at` |                           | Copied from the payment (the receipt prints them)                                             |
| `issued_by`                                                | FK → `users.id`, nullable | `null` = tenant self-pay                                                                      |

Invariant: `invoices.amount_paid` = sum of its receipts' `amount_paid`.

**Mock rows: 6 receipts.** Note: 9 mock invoices show money paid but have no receipt (inv-101, 103, 104, 106, 108, 112, 115, 116, 117); the seeder must create them so the invariant holds.

---

## 4. Staff & access control

### 4.1 `users` (all accounts: staff, zone managers, tenants) — staff mock in `usersData.ts`

| Column         | Type                | Notes                                                                                  |
| -------------- | ------------------- | -------------------------------------------------------------------------------------- |
| `id`           | PK                  | Mock: `u1`, `u2`, `u4`, `u7`                                                           |
| `name`         | string              |                                                                                        |
| `title`        | string              | Job title, e.g. `Leasing Officer`                                                      |
| `email`        | string, unique      |                                                                                        |
| `phone`        | string, unique      |                                                                                        |
| `role_id`      | FK → `roles.id`     | One role per user: a staff role or `Tenant` (see 4.2). Replaces the mock's text `role` |
| `active`       | boolean             | Access switch: an inactive user cannot log in (staff and tenants)                      |
| `last_seen_at` | timestamp, nullable | `last` in the mock                                                                     |
| `created_at`   | timestamp           | `joined` in the mock                                                                   |

Also keeps the existing login columns (`password`, `email_verified_at`, two-factor fields, `remember_token`).
`title` is empty for tenants. A user with the `Tenant` role must have exactly one `tenants` row.

**Mock rows: 4.** `u1` (Marc-Antoine Ekoto, Administrator) is the default signed-in user.

**Scoping rule:** `Administrator` sees everything. Any other staff user sees only the zones listed for them in
`zone_user`, plus the shops, leases, invoices, receipts and tenants (through their leases) of those zones. A staff user
with no `zone_user` rows sees nothing. A `Tenant` sees only their own data, found through `tenants.user_id`.

### 4.2 `roles` and `permissions`

| Role             | Manage shops | Manage leases | Record payments | View reports | Manage users |
| ---------------- | :----------: | :-----------: | :-------------: | :----------: | :----------: |
| Administrator    |      ✓       |       ✓       |        ✓        |      ✓       |      ✓       |
| Property Manager |      ✓       |       ✓       |        ✓        |      ✓       |              |
| Accountant       |              |               |        ✓        |      ✓       |              |
| Viewer           |              |               |                 |      ✓       |              |
| Tenant           |              |               |                 |              |              |

Permissions say _what_ a user can do; `zone_user` says _where_ (all permissions apply only inside the user's zones,
except for Administrators). There is no separate `Zone Manager` role: a Property Manager (or any staff user) becomes a
zone's rent collector through `zones.manager_id`.
`Tenant` has no staff permissions: it gets the tenant portal only.

Tables:

| Table             | Columns                                                                                                             |
| ----------------- | ------------------------------------------------------------------------------------------------------------------- |
| `roles`           | `id`, `name` (unique), `description`, `color` (seeded: Administrator, Property Manager, Accountant, Viewer, Tenant) |
| `permissions`     | `id`, `name` (unique)                                                                                               |
| `permission_role` | `role_id` → `roles.id`, `permission_id` → `permissions.id` (composite PK)                                           |
| `users`           | `role_id` → `roles.id`                                                                                              |

One role per user. If an account ever needs several roles, replace `users.role_id` with a `role_user` pivot table.

### 4.3 `collector_stints` — history of who collected rent in a zone

| Column      | Type            | Notes                      |
| ----------- | --------------- | -------------------------- |
| `zone_id`   | FK → `zones.id` |                            |
| `user_id`   | FK → `users.id` |                            |
| `from_date` | date            |                            |
| `to_date`   | date, nullable  | `null` = current collector |

Appended whenever a zone's manager changes.

---

## 5. Operations & issues

### 5.1 `work_orders`

| Column                       | Type                      | Notes                                                        |
| ---------------------------- | ------------------------- | ------------------------------------------------------------ |
| `id`                         | PK                        |                                                              |
| `shop_id`                    | FK → `shops.id`           |                                                              |
| `type`                       | `OpType`                  |                                                              |
| `title`, `notes`             | string / text             |                                                              |
| `priority`                   | `Priority`                |                                                              |
| `status`                     | `OpStatus`                | `Scheduled` if `scheduled_for` is in the future, else `Open` |
| `vendor`                     | string                    | `Hydro Services`, `In-house`, …                              |
| `scheduled_for`              | date                      | Late = not Done and before today                             |
| `cost`                       | integer                   |                                                              |
| `created_by`                 | FK → `users.id`, nullable |                                                              |
| `created_at`, `completed_at` | date                      |                                                              |

#### `work_order_checklist_items` (embedded `checklist[]`)

`work_order_id`, `label`, `done (bool)`. Templates exist for `Move-in`, `Move-out` and `Inspection` (5 items each).

**Mock rows: 7** (seeded from the first shops).

### 5.2 `issues` (shop reports)

| Column              | Type                      | Notes                                             |
| ------------------- | ------------------------- | ------------------------------------------------- |
| `id`                | PK                        |                                                   |
| `shop_id`           | FK → `shops.id`           |                                                   |
| `title`, `detail`   | string / text             |                                                   |
| `category`          | `IssueCategory`           |                                                   |
| `severity`          | `Severity`                |                                                   |
| `status`            | `IssueStatus`             |                                                   |
| `reported_by`       | FK → `users.id`           |                                                   |
| `assigned_to`       | FK → `users.id`, nullable | Defaults to the zone manager                      |
| `at`, `resolved_at` | date                      |                                                   |
| `photos`            | json (string[])           | Compressed data URLs → should become file storage |

#### `issue_comments`

`id`, `issue_id`, `user_id` (FK → `users.id`), `text`, `internal (bool)` — internal notes are hidden from the tenant, `created_at`.

Mock: 0–3 sample issues per shop, generated deterministically when the shop is opened.

---

## 6. Reminders

### 6.1 `reminders` (reminder log)

| Column                                       | Type                      | Notes                                              |
| -------------------------------------------- | ------------------------- | -------------------------------------------------- |
| `id`                                         | PK                        |                                                    |
| `invoice_id`                                 | FK → `invoices.id`        | Tenant, shop and zone are read through the invoice |
| `invoice_number`, `shop_code`, `tenant_name` | string                    | _Snapshot_ at send time                            |
| `channel`                                    | `ReminderChannel`         | One row per channel sent                           |
| `level`                                      | `ReminderLevel`           | Chosen from `days_late` unless forced              |
| `message`                                    | text                      | Rendered template                                  |
| `amount`                                     | integer                   | Balance at send time                               |
| `sent_at`                                    | date                      |                                                    |
| `sent_by`                                    | FK → `users.id`, nullable | `null` = automatic reminder                        |

Empty in the mock (delivery is simulated).

### 6.2 Reminder settings (singleton)

| Key                                             | Mock value                                                                                      |
| ----------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| `auto`                                          | `false`                                                                                         |
| `friendly_after` / `firm_after` / `final_after` | `1` / `7` / `15` days late                                                                      |
| `channels`                                      | `['SMS', 'Email']`                                                                              |
| `templates`                                     | One per level, placeholders `{tenant}`, `{shop}`, `{period}`, `{days}`, `{amount}`, `{invoice}` |

### 6.3 `notifications` (Laravel built-in table)

In-app notifications for every user, staff and tenants alike. Replaces the mock's computed notifications
(`mobile/notifications.ts`, `TopNavBar.vue`), whose read state was only kept in memory.
Create with `php artisan make:notifications-table`.

| Column                             | Type                | Notes                                                                                           |
| ---------------------------------- | ------------------- | ----------------------------------------------------------------------------------------------- |
| `id`                               | uuid PK             |                                                                                                 |
| `type`                             | string              | Notification class, e.g. `InvoiceOverdue`                                                       |
| `notifiable_type`, `notifiable_id` | morphs              | The recipient: always a `users` row                                                             |
| `data`                             | json                | `title`, `detail`, `tone` (`red` / `orange` / `green`), `screen` and `id` of the record to open |
| `read_at`                          | timestamp, nullable | `null` = unread                                                                                 |
| `created_at`, `updated_at`         | timestamps          |                                                                                                 |

Index: (`notifiable_type`, `notifiable_id`, `read_at`) for the unread badge.

**Events and recipients**

| Event                                         | Recipients                                                           | Tone           |
| --------------------------------------------- | -------------------------------------------------------------------- | -------------- |
| Payment recorded (receipt issued)             | The tenant, and managers of the zone                                 | green          |
| Invoice issued / generated                    | The tenant                                                           | orange         |
| Invoice due within 7 days (scheduled job)     | The tenant, and managers of the zone                                 | orange         |
| Invoice overdue (scheduled job)               | The tenant, and managers of the zone                                 | red            |
| Reminder sent                                 | The tenant                                                           | orange         |
| Lease created / expiring soon (scheduled job) | The tenant, and managers of the zone                                 | green / orange |
| Issue reported / commented / status changed   | Assignee, zone managers, and the tenant (internal comments excluded) | orange         |
| Work order assigned / due / completed         | Assignee and zone managers                                           | orange         |
| Zone manager changed                          | Old and new manager                                                  | orange         |

Rules:

- Store the target (`screen`, `id`) in `data`, not a copy of the record, so the link always opens current data.
- Scheduled-job events must skip records already notified (check `data->id` and `type`), otherwise the same invoice notifies every day.
- Delivery is by the `database` channel; `mail` and SMS channels can be added per notification class later (same mechanism as reminders).

---

### 6.4 `activity_logs` (audit trail)

Operations on shops and zones are recorded here by `App\Services\ActivityLogService::record()`, called from the controllers: shop and zone created/updated, work orders (`work_order.*`), invoices (`invoice.created`), payments and receipts (`payment.recorded`, `receipt.issued`). Sign-ins, profile and user changes are deliberately not logged. Rows are only added, never edited.

| Column                       | Type               | Notes                                                                         |
| ---------------------------- | ------------------ | ----------------------------------------------------------------------------- |
| `id`                         | bigint PK          |                                                                               |
| `user_id`                    | FK users, nullable | who did it (null = system, or the account was deleted)                        |
| `action`                     | string, indexed    | machine name, e.g. `shop.created`, `auth.login`, `work_order.updated`         |
| `description`                | string             | readable sentence, tags stripped                                              |
| `subject_type`, `subject_id` | nullable morph     | what it was done to (shop, zone, work order, user)                            |
| `properties`                 | json, nullable     | changed fields as `{field: {from, to}}`; passwords and codes are never stored |
| `ip_address`, `user_agent`   | nullable           |                                                                               |
| `created_at`                 | timestamp, indexed |                                                                               |

## 7. Settings (singletons)

Stored in a `settings` table (`key` string PK, `value` json), read through a cached helper. The reminder settings in 6.2
and the keys below all live there. The two counters are not settings: keep them in a `sequences` table
(`name` PK, `year`, `next_value`), incremented under a row lock so numbers are never duplicated.

| Group                         | Key                   | Mock value                                                                       |
| ----------------------------- | --------------------- | -------------------------------------------------------------------------------- |
| Billing                       | `auto`                | `true` — auto-generate invoices for each lease without one in the current period |
| Billing                       | `due_in_days`         | `10`                                                                             |
| Sequences (`sequences` table) | `invoice` / `receipt` | `1225` / `842`                                                                   |
| General                       | `company`             | `BoutikFlow Property Management`                                                 |
| General                       | `currency`            | `FCFA` (or `USD`)                                                                |
| General                       | `grace`               | `5` days                                                                         |
| General                       | `penalty`             | `2` % late fee                                                                   |
| General                       | `remind`, `sms`       | `true`, `false`                                                                  |

---

## 8. Business rules encoded in the mock

- **Shop status sync** — after each payment: no unpaid invoice → `paid`; any unpaid `Overdue` → `overdue`; else `due_soon`. A shop with no tenant is `available`.
- **Invoice status** — fully paid → `Paid`; partly paid and late → `Overdue`; partly paid, not late → `Partial`; new with future due date → `Due Soon`.
- **Renting a shop** (`createLease`) — optionally creates the tenant, creates the lease (2-year term), sets the shop's rent and status, and issues an initial invoice for `months_upfront × monthly_rent`.
- **Period labels** — Monthly `December 2026 Rent`, Quarterly `Q4 2026 Rent`, Yearly `2026 Rent`. A lease is "to bill" if it has no invoice with that label or due date in the current period.
- **Moving a shop to another zone** — only `shops.zone_id` changes. Leases, invoices and tenants follow through their joins; receipts keep their snapshot of the old zone name.
- **Re-letting a shop** — the previous lease is set to `Ended` before a new `Active` lease is created.

## 9. Derived data (computed, not stored)

| View                                                                 | Built from                                                                                                     |
| -------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| KPIs (occupancy, collection rate, arrears, active tenants)           | shops, invoices, leases                                                                                        |
| Priority debtors                                                     | Overdue / Partial invoices, sorted by `days_late` then balance                                                 |
| Agenda events (`overdue`, `due`, `paid`, `lease_end`, `lease_start`) | invoices, receipts, leases                                                                                     |
| Activity feed (`payment`, `lease`, `overdue`, `due`)                 | receipts, leases, invoices                                                                                     |
| Notifications (mock only)                                            | unpaid invoices due within 7 days or overdue + last 3 receipts; in the real app these are stored rows, see 6.3 |
| 12-month collected vs billed chart                                   | receipts by `paid_at`, invoices by `due_date`                                                                  |
| User activity, recent tenant sign-ins                                | Pure UI mock, no underlying data                                                                               |

---

## 10. Existing database tables (Laravel migrations)

| Table                                                        | Columns                                                                                                                                                                                                           |
| ------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users`                                                      | `id`, `name`, `email` (unique), `phone` (string 20, nullable, unique), `email_verified_at`, `password`, `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `remember_token`, timestamps |
| `passkeys`                                                   | `id`, `user_id` → users (cascade), `name`, `credential_id` (unique), `credential` (json), `last_used_at`, timestamps                                                                                              |
| `password_reset_tokens`                                      | `email` (PK), `token`, `created_at`                                                                                                                                                                               |
| `sessions`                                                   | `id` (PK), `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`                                                                                                                                      |
| `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | Laravel framework tables                                                                                                                                                                                          |

To persist the mock domain, add to `users`: `role_id`, `title`, `active`, `last_seen_at` (see 4.1). Tenants link to
their login via `tenants.user_id`; creating a tenant must also create its `users` row (same transaction). Today the
portal is hard-wired to `ten-maison-elegance`. Also add the `notifications` table (6.3), `settings` and `sequences` (7).

## 11. Notes for the migration to a real database

- The mock repeats many fields (`shop_code`, `zone_name`, `tenant_id` on invoices and leases). The schema drops them and reads them through joins. Only receipts and reminders keep snapshots (legal documents / history).
- `days_late`, "new this month" and `Expiring Soon` are computed from dates. `invoices.status` is stored, but a daily scheduled job must move unpaid past-due invoices to `Overdue` (and update the shop status).
- `shops.status` stays stored for fast filtering, but must be updated in the same transaction as payments and invoices.
- `invoices.amount_paid` is a cached sum of receipts; update it in the same transaction as the receipt.
- Seed data must be consistent: every paid amount needs a receipt, and no invoice may fall due before its lease starts (mock inv-103 does).
- Amounts are whole FCFA: use `unsignedBigInteger`, not floats.
- Invoice / receipt numbers need an atomic sequence (DB sequence or locked counter row).
