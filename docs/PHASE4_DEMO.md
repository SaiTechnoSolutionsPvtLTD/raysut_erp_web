# RMSC ERP — Phase 4 Demo Script

1. **Seed Demo Data**: Run `php artisan db:seed --class=Phase4DemoSeeder` to load promotions, expiry batches, vessels, and harbor requisitions.
2. **Promotions Master (`/promotions`)**: Verify 3 active promos (`PROMO-SPIRITS-10`, `PROMO-BEER-B6G1`, `PROMO-BUNDLE-3`) covering percent, buy-X-get-Y, and bundles.
3. **POS Terminal (`/pos/terminal`)**: Open shift on `CNT-MCT-01` with float 50.000 OMR.
4. **Cart Scan & Automatic Discounts**: Add 1x Johnnie Walker (`SKU-JW-BLK-750` @ 18.500) and 6x Heineken (`SKU-HEIN-CAN-330` @ 12.000).
5. **Real-Time Savings Banner**: See 10% discount (-1.850 OMR) and 1 complimentary Heineken can automatically added to cart lines.
6. **Checkout & Savings Receipt**: Complete checkout (Grand Total: 30.083 OMR incl. 5% VAT on discounted subtotal); open receipt (`/pos/receipt/{id}`) showing `Promotion Savings: -OMR 1.850`.
7. **Shift Summary Reconcile (`/shifts/{id}`)**: Print shift summary showing total promotion discounts granted across the session.
8. **Expiry Dashboard (`/expiry-management`)**: Review 6 batches (1 EXPIRED @ -5 days, 2 CRITICAL @ 10 & 25 days, 2 WARNING @ 60 & 85 days, 1 OK @ 200 days).
9. **Actionable Expiry Promotion**: Click "Create discount promotion" on `BATCH-EXP-P10` -> opens modal prefilled with `PERCENT_OFF` and batch expiry date.
10. **Harbor Requisitions (`/harbor/requisitions`)**: View approved requisition `HRQ-SLH-2026-00001` for vessel *MV Raysut Glory* (Agent: *Gulf Maritime Shipping*).
11. **Issue to Vessel**: Click "Issue to vessel" -> creates Sales Order with channel `HARBOR` reserving bonded stock in `WH-SLH-BOND`.
12. **Delivery & Duty-Free Invoice (`/wholesale/delivery-notes` & `/wholesale/invoices`)**: Dispatch delivery note and post invoice with zero-rated VAT (`vat_total = 0.000`, `grand_total = 70.000 OMR`).
13. **Lifecycle Synchronization**: Requisition status transitions from `APPROVED` -> `ISSUED` -> `INVOICED`.
