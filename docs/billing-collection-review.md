# Review a collection that stopped

The collection sweep checks the saved invoice and order under the settlement locks. A payment timestamp, a paid order or any recorded payment against the invoice stops the overdue notice and admission of a new billing suspension. This includes a partial payment. A payment record alone cannot establish the balance.

1. In **Admin → Alerts**, open **Payment review**. Use **Review collection events** to open the filtered audit history. Full administrator access is required.
2. In **Event details**, match **Operator alert ID** to this alert. Check the invoice number, customer, service, amount and currency against the authorized settlement records. If any reference is missing or the outcome is unknown, keep the case open for reconciliation. Avoid requesting a second payment.
3. Follow the authorized billing procedure for any correction. Check the next sweep and any independent service holds before resolving the alert. An alert decision leaves the ledger and service unchanged.

The first conflict for an invoice records one internal alert with a matching audit entry in the same transaction. Repeated sweeps check the ledger again without creating more alerts or sending the alert by email. A prior review is a record of the first conflict, so check the current invoice before acting. Once the conflicting evidence has been reconciled, the ordinary due date and grace rules apply.

This check runs before a new decision. It cannot retract a previously delivered notice or stop a suspension job already admitted. Check those separately. The sweep makes no provider request, refund or settlement.
