# Conceptual ER Diagram

*Figure 1. Conceptual ER Diagram of the Campus Room Booking System*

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

```mermaid
erDiagram
    ROLE ||--o{ USER : "is assigned to"
    DEPARTMENT ||--o{ USER : "has member"
    USER ||--o{ BOOKING : "requests"
    USER |o--o{ BOOKING : "cancels"
    BUILDING ||--o{ ROOM : "contains"
    ROOM ||--o{ BOOKING : "is booked in"
    ROOM }o--o{ FACILITY : "is equipped with"
```

PNG export: [`images/conceptual_erd.png`](images/conceptual_erd.png)
