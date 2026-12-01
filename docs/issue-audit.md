# StayEase issue checklist audit

This checklist maps the supplied “StayEase Homestay System – Issue & Improvement Tracking” to the local implementation. “Implemented” means the route or validation is present in the code; use the browser and a safe test record before describing a workflow as fully accepted.

| No. | Finding | Current handling |
|---|---|---|
| 1 | The source only says “Unknown issues (01–04)” and gives no four descriptions. | **Unresolved source detail.** The actual reported defects cannot be identified from that document. Browser observations are recorded separately below and are not treated as the four original reports. |
| 2 | Guest count stops at 8. | The home search now uses the maximum capacity of active homestays (with a minimum list of 8). The booking flow validates against the selected homestay's actual capacity. |
| 3 | Homestay photos cannot be opened. | Photos on the homestay detail page open a keyboard-accessible image dialog with next/previous controls. |
| 4 | Total amount is cramped together. | Booking review displays `Total: RM 1,440.00` style formatting. |
| 5 | Draft continuation skips dates. | Draft continuation opens the booking date/calendar flow and restores saved stay details in the URL. |
| 6 | Booking details are incomplete. | Details include customer contact, homestay address, guest count, dates/times, nights, price, discounts, total and special requests. |
| 7 | Payment details are incomplete. | The detail screen shows payment and booking references, method, paid date, status, amount, customer phone and stay dates/times. |
| 8 | No receipt after successful payment. | Successful simulated payment now opens a downloadable PDF receipt. It is a local coursework payment simulation, not a real card charge. |
| 9 | Cancellation and paid booking rules need definition. | Per the user decision: customers may cancel only future bookings with no completed payment, with a reason. Paid bookings are not self-cancelled; staff records eligible refunds with a required reason. |
| 10 | Reviews may be hidden without a reason. | Hiding requires a reason and records who/when/why in moderation history. Genuine negative reviews should remain visible. |
| 11 | Back to dates returns to the property page. | Review step returns to the booking calendar with selected property, dates and guests restored. |
| 12 | Invoice and receipt purposes are mixed. | A PDF receipt is generated after payment. The existing “Invoices” area remains a completed-stay payment document; it is not a pre-payment billing workflow. A separate pre-payment invoice is not implemented. |
| 13 | Check-in/check-out time is missing. | Staff can set each property's times; booking detail and PDF receipt display them. |
| 14 | Malaysian phone format is not checked. | Registration, staff customer forms and profile updates accept `01…` or `+60…`, reject letters and save normalized `+60…` form. This checks format, not whether a number is active. |
| 15 | Locations are typed inconsistently. | Homestay form has state and state-filtered city selections plus a custom area field. |
| 16 | Refunds lack clear reasons/history. | Staff must enter a reason and an amount no greater than the remaining balance. Partial refunds are cumulative and each transaction is separately logged with staff and time. |

## Home page observations from browser

These are observations from the visible home page, not the missing original descriptions for issue 1:

1. The hero shows `01 — 04` even though there are no visible slide controls. It may imply a carousel that users cannot operate.
2. The search panel overlaps the bottom edge of the hero image. The title remains visible, but the overlap can look like a layout collision.
3. The home guest selector offers counts based on the largest active listing, not the selected listing; the chosen property later validates its own capacity.
4. Four featured cards are shown. The homepage is populated and scrolls to more sections, but only four appear in that featured row.

The original issue list does not say which four items were intended, so these observations should be confirmed with the teammate who wrote the list before calling them the reported defects.

## Local verification limits

The application uses XAMPP/MariaDB and session-based accounts. PHP syntax and local route rendering can be checked here; a full customer-to-staff transaction should use a clearly labelled test booking and remove only that test record afterward. Do not claim a real payment gateway was tested: payment entry is simulated.
