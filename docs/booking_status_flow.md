# Booking Status Flow

*Figure 3. Booking Status Life Cycle*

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

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Booked : Requester books a free room<br/>(transaction finds no overlap)
    Booked --> Cancelled : Requester cancels, with a reason,<br/>at least 24 h before the start
    Booked --> Cancelled : Administrator cancels, with a reason,<br/>any time before the start
    Booked --> Completed : End time has passed<br/>(auto-update on dashboard load)
    Cancelled --> [*]
    Completed --> [*]

    note left of Booked
        Room already booked for an overlapping time:
        transaction is rolled back, nothing is saved
    end note
```

PNG export: [`images/booking_status_flow.png`](images/booking_status_flow.png)
