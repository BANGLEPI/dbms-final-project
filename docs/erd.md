# Relational Model (ERD, Crow's Foot)

*Figure 2. Relational Model of the Campus Room Booking System*

The logical/relational model with every table and column exactly as created in
`database/schema.sql` (8 tables, InnoDB, 3NF).

**Notation**

| Symbol | Meaning |
|---|---|
| `PK` | primary key |
| `FK` | foreign key (all use `ON DELETE RESTRICT`) |
| `UK` | unique key |
| `\|\|` | exactly one (mandatory) |
| `\|o` | zero or one (optional) |
| `o{` | zero or many |
| solid line | identifying relationship (the FK is part of the child's PK) |
| dashed line | non-identifying relationship |

**Cardinalities**

| Parent | Child | Cardinality | Foreign key |
|---|---|---|---|
| roles | users | 1 – N | `users.role_id` (NOT NULL) |
| departments | users | 1 – N | `users.department_id` (NOT NULL) |
| buildings | rooms | 1 – N | `rooms.building_id` (NOT NULL) |
| rooms | room_facilities | 1 – N (identifying) | `room_facilities.room_id` (part of PK) |
| facilities | room_facilities | 1 – N (identifying) | `room_facilities.facility_id` (part of PK) |
| rooms ↔ facilities | | **N – M** via `room_facilities` | composite PK `(room_id, facility_id)` |
| users | bookings | 1 – N (requester) | `bookings.user_id` (NOT NULL) |
| users | bookings | 0..1 – N (who cancelled, optional) | `bookings.cancelled_by` (NULL allowed) |
| rooms | bookings | 1 – N | `bookings.room_id` (NOT NULL) |

**Other constraints**: `CHECK (capacity > 0)`, `CHECK (quantity > 0)`,
`CHECK (attendees > 0)`, `CHECK (end_time > start_time)`,
`CHECK (start_time >= '08:00' AND end_time <= '17:00')`, `chk_bookings_cancel`
(a Cancelled booking must have `cancelled_by`, `cancelled_at` and `cancel_reason`; other
bookings must have none of them), and the composite index
`idx_bookings_room_date_status (room_id, booking_date, status)` used by the overlap check.

```mermaid
erDiagram
    roles ||..o{ users : "is assigned to"
    departments ||..o{ users : "has member"
    buildings ||..o{ rooms : "contains"
    rooms ||--o{ room_facilities : "has"
    facilities ||--o{ room_facilities : "is installed as"
    users ||..o{ bookings : "requests (user_id)"
    users |o..o{ bookings : "cancels (cancelled_by)"
    rooms ||..o{ bookings : "is booked in"

    roles {
        INT role_id PK
        VARCHAR(30) role_name UK
    }
    departments {
        INT department_id PK
        VARCHAR(100) department_name UK
    }
    users {
        INT user_id PK
        INT role_id FK
        INT department_id FK
        VARCHAR(20) campus_id UK
        VARCHAR(100) full_name
        VARCHAR(150) email UK
        VARCHAR(255) password_hash
        DATETIME created_at
    }
    buildings {
        INT building_id PK
        VARCHAR(100) building_name UK
        VARCHAR(150) location
    }
    rooms {
        INT room_id PK
        INT building_id FK
        VARCHAR(20) room_code UK
        VARCHAR(100) room_name
        ENUM room_type "Study Room | Classroom"
        TINYINT floor
        SMALLINT capacity "CHECK capacity > 0"
        BOOLEAN is_active "DEFAULT 1"
        VARCHAR inactive_reason "NULL, required when inactive"
    }
    facilities {
        INT facility_id PK
        VARCHAR(100) facility_name UK
    }
    room_facilities {
        INT room_id PK, FK
        INT facility_id PK, FK
        SMALLINT quantity "CHECK quantity > 0"
    }
    bookings {
        INT booking_id PK
        INT user_id FK "requester"
        INT room_id FK
        DATE booking_date
        TIME start_time
        TIME end_time "CHECK end_time > start_time"
        VARCHAR(255) purpose
        SMALLINT attendees "CHECK attendees > 0"
        ENUM status "Booked | Cancelled | Completed, DEFAULT Booked"
        DATETIME created_at
        INT cancelled_by FK "NULL, who cancelled"
        DATETIME cancelled_at "NULL"
        VARCHAR(255) cancel_reason "NULL"
    }
```

PNG export: [`images/erd.png`](images/erd.png)
