# Compare monthly hosting costs before choosing an offer

Run `php bin/review-hosting-offer.php < monthly-budget.json` on a 64-bit review
machine. This offline calculator compares the same cohort using existing sc-dev
capacity and a dedicated gateway. It reads only standard input. It never loads
the application, saves a plan or authorizes a sale.

Model one full month of new paid websites at a single proposed rate. Count
purchased inbox slots once, including unused purchased slots. Exclude aliases,
forwarders, included legacy mailboxes, domains, free plans, trials and historical
receipts. The proposed add-on is 100 US cents per inbox per month, with the
same 1,024 MB quota as a purchased slot. Model the storage and backup costs of
that commitment even if today's inboxes are empty.

## Prepare the comparison

Record the date, quote sources, demand assumptions and allocation method
separately. Use whole USD cents for monthly costs over the **whole cohort**.
Supply every line explicitly. Enter zero only for a confirmed zero incremental
cost, never to stand in for a missing quote.

- In `operations_cents` enter shared workload expenses once. Include the RMS
  hosting cost, independent DNS, mail queue capacity, primary storage,
  separate backups, support time and expected collection fees. Exclude costs
  already covered by another line.
- In `sc_dev_cents` assign a positive share of the existing server bill to
  `allocation`. Enter only **new** non-traffic expense in `incremental` and
  extra bandwidth spend in `bandwidth`.
- In `dedicated_cents` enter a positive monthly gateway quote in `gateway`
  and traffic charges outside that quote in `bandwidth`. Use the same traffic
  estimate for both scenarios.

This synthetic example illustrates the arithmetic. Replace all observations
before using the comparison for a decision.

```json
{
  "version": 1,
  "currency": "USD",
  "paid_websites": 3,
  "paid_inboxes": 4,
  "website_cents": 1300,
  "operations_cents": {
    "rms_hosting": 1500,
    "independent_dns": 200,
    "mail_queues": 300,
    "storage": 400,
    "backups": 500,
    "support": 600,
    "payment_fees": 200
  },
  "sc_dev_cents": {"allocation": 503, "incremental": 100, "bandwidth": 200},
  "dedicated_cents": {"gateway": 1200, "bandwidth": 100}
}
```

## Read the result

Here the cohort brings in 4,300 cents. Existing capacity covers 4,000 cents
of new spending with 300 cents to spare. Including the 503-cent allocation
leaves a **203-cent shortfall**. A dedicated gateway would cost 5,000 cents.
The upgrade adds 1,000 cents of actual monthly spending and 497 cents to this
offer's fully allocated cost. The existing development bill continues.

Each balance is revenue less the indicated costs. Positive upgrade deltas
mean a higher cost. The break-even website rate covers the full cost left
after inbox revenue, rounded **up** to a whole cent per site (1,368 and 1,534
here). A zero floor means inbox revenue covers that scenario's costs. Reprice
fees at any revised rate and rerun for changed demand, traffic or staffing.
This calculation assumes fixed costs per scenario and excludes taxes, first
month adjustments, discounts, refunds and margin. It establishes neither
capacity nor operational readiness.

Input is limited to 8,192 bytes with unique fields. Provide 1–1,000,000 paid
sites, 0–10,000,000 purchased inboxes, a site rate of 1–1,000,000 cents and
at most 1,000,000,000 cents per expense. Exit 0 returns a comparison even
when costs exceed revenue. Invalid observations exit 2 without a partial
report. Command-line arguments exit 64. Keep private data out of all inputs.
