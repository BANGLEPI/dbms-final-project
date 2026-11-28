#!/usr/bin/env python3
"""
Builds docs/erd.md, docs/conceptual_erd.md, docs/booking_status_flow.md and
docs/diagrams.html from the Mermaid sources in docs/src/*.mmd, so every
diagram exists in exactly one place.

    python3 docs/src/build_docs.py

PNG export (needs Node.js):
    cd docs
    npx -y @mermaid-js/mermaid-cli@11.17.1 -i src/erd.mmd -o images/erd.png -c src/mermaid-config.json -b white -s 3
    (same for conceptual_erd and booking_status_flow)
"""
import html
from pathlib import Path

SRC = Path(__file__).resolve().parent
DOCS = SRC.parent
MERMAID_CDN = "https://cdn.jsdelivr.net/npm/mermaid@11.17.2/dist/mermaid.min.js"

FIGURES = [
    {
        "key": "conceptual_erd",
        "figure": "Figure 1. Conceptual ER Diagram of the Campus Room Booking System",
        "md_title": "Conceptual ER Diagram",
        "text": """\
A high-level view of the data model: the seven entities and the relationships
between them, without attributes. It is drawn in Crow's Foot notation.

* A **Role** is assigned to many **Users**; every user has exactly one role.
* A **Department** has many **Users**; every user belongs to exactly one department.
* A **Building** contains many **Rooms**; every room is in exactly one building.
* A **Room** is equipped with many **Facilities** and a facility can be installed in
  many rooms: a **many-to-many (M:N)** relationship. In the relational model it is
  resolved by the associative table `room_facilities` (see Figure 2).
* A **User** *requests* many **Bookings**; every booking has exactly one requester.
* A **User** (the requester or an administrator) *cancels* many **Bookings**; a booking
  has **zero or one** canceller (optional, because only Cancelled bookings have one).
* A **Room** is booked in many **Bookings**; every booking is for exactly one room.
""",
    },
    {
        "key": "erd",
        "figure": "Figure 2. Relational Model of the Campus Room Booking System",
        "md_title": "Relational Model (ERD, Crow's Foot)",
        "text": """\
The logical/relational model with every table and column exactly as created in
`database/schema.sql` (8 tables, InnoDB, 3NF).

**Notation**

| Symbol | Meaning |
|---|---|
| `PK` | primary key |
| `FK` | foreign key (all use `ON DELETE RESTRICT`) |
| `UK` | unique key |
| `\\|\\|` | exactly one (mandatory) |
| `\\|o` | zero or one (optional) |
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
`CHECK (start_time >= '07:00' AND end_time <= '21:00')`, `chk_bookings_cancel`
(a Cancelled booking must have `cancelled_by`, `cancelled_at` and `cancel_reason`; other
bookings must have none of them), and the composite index
`idx_bookings_room_date_status (room_id, booking_date, status)` used by the overlap check.
""",
    },
    {
        "key": "booking_status_flow",
        "figure": "Figure 3. Booking Status Life Cycle",
        "md_title": "Booking Status Flow",
        "text": """\
Values of `bookings.status` (`ENUM('Booked','Cancelled','Completed')`) and the events
that change them. There is no approval step: a free room is booked immediately.

| From | To | Who / when | Rule |
|---|---|---|---|
| – | Booked | requester books a free room; the booking transaction finds no overlapping Booked booking | rules 1, 2, 3, 7 |
| Booked | Cancelled | requester cancels their own booking, with a reason, at least 24 hours before the start | rule 5 |
| Booked | Cancelled | administrator cancels any booking, with a reason, any time before the start | |
| Booked | Completed | end time has passed (UPDATE on dashboard load) | rule 6 |

Cancelled and Completed are final states. If the room is already booked for an
overlapping time, the transaction is rolled back and no row is saved at all.
""",
    },
]


def main() -> None:
    sections = []
    for fig in FIGURES:
        code = (SRC / f"{fig['key']}.mmd").read_text().rstrip() + "\n"
        md = (
            f"# {fig['md_title']}\n\n"
            f"*{fig['figure']}*\n\n"
            f"{fig['text']}\n"
            f"```mermaid\n{code}```\n\n"
            f"PNG export: [`images/{fig['key']}.png`](images/{fig['key']}.png)\n"
        )
        (DOCS / f"{fig['key']}.md").write_text(md)

        sections.append(
            f'<section class="figure" id="{fig["key"]}">\n'
            f'  <div class="diagram"><pre class="mermaid">\n{html.escape(code)}</pre></div>\n'
            f'  <p class="caption">{html.escape(fig["figure"])}</p>\n'
            f"</section>"
        )

    page = f"""<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Campus Room Booking – Diagrams</title>
<style>
  body {{ background:#fff; color:#111; margin:0; font-family: Arial, Helvetica, sans-serif; }}
  header {{ max-width:1500px; margin:0 auto; padding:32px 24px 8px; }}
  header h1 {{ font-size:22px; margin:0 0 4px; }}
  header p {{ margin:0; color:#555; font-size:14px; }}
  nav a {{ margin-right:16px; font-size:14px; color:#1e3a5f; }}
  .figure {{ max-width:1500px; margin:0 auto; padding:40px 24px 56px; border-bottom:1px solid #e5e5e5; page-break-after:always; }}
  .diagram {{ display:flex; justify-content:center; overflow-x:auto; }}
  .diagram svg {{ max-width:100%; height:auto; }}
  #erd .diagram svg {{ min-width:1200px; }}
  .caption {{ text-align:center; font-size:17px; font-weight:bold; margin:20px 0 0; }}
  @media print {{ header nav {{ display:none; }} .figure {{ border:0; }} }}
</style>
</head>
<body>
<header>
  <h1>Campus Room Booking System – Data Model Diagrams</h1>
  <p>Generated from docs/src/*.mmd (the same sources as the .md files and PNG exports).</p>
  <nav><a href="#conceptual_erd">Figure 1</a><a href="#erd">Figure 2</a><a href="#booking_status_flow">Figure 3</a></nav>
</header>
{chr(10).join(sections)}
<script src="{MERMAID_CDN}"></script>
<script>
  mermaid.initialize({{
    startOnLoad: true,
    theme: 'neutral',
    themeVariables: {{ fontFamily: 'Arial, Helvetica, sans-serif', fontSize: '16px' }},
    er: {{ useMaxWidth: false, diagramPadding: 30 }},
    state: {{ useMaxWidth: false }}
  }});
</script>
</body>
</html>
"""
    (DOCS / "diagrams.html").write_text(page)
    print("Built erd.md, conceptual_erd.md, booking_status_flow.md, diagrams.html")


if __name__ == "__main__":
    main()
