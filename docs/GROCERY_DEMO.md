# RMSC ERP – Offline Grocery Billing Walkthrough Guide

This document provides a complete, 12-step end-to-end demonstration script for the **Offline Grocery Billing Channel** (walk-in counters, in-store checkout, and A4 tax invoicing) in Raysut Marketing & Supply Co LLC (RMSC) ERP.

---

## 1. Setup & Seeder Execution

Before starting the walkthrough, seed the offline grocery demonstration dataset:

```bash
php artisan db:seed --class=GroceryDemoSeeder
```

> [!NOTE]
> The seeder verifies that `Product::count() <= 300` before running to protect existing imported master data. To force execution in populated environments, set `DEMO_SEED_FORCE=1`.

### Seeded Credentials & Master Data

| Role | Username | Password | Default Branch | Notes |
| :--- | :--- | :--- | :--- | :--- |
| **Grocery Cashier** | `cashier_grc` | `password` | `BR-GRC` | Pre-assigned open shift on `CNT-GRC-01` with OMR 50.000 float |
| **Super Admin** | `admin` | `password` | Any | Full access across all modules & supervisor approvals |

- **Branch**: `BR-GRC` ("Muscat Grocery Mart", Branch Type: `GROCERY`)
- **Warehouse**: `WH-GRC-MAIN` ("Muscat Grocery Central Warehouse", Channel: `GROCERY`, Duty-Paid `MAIN`)
- **Counter**: `CNT-GRC-01` ("Grocery Checkout 1", Channel: `GROCERY`)
- **Pricing & Tax**: RETAIL tier, Oman VAT (Zero-Rated 0% and Standard 5%)

---

## 2. Step-by-Step Demo Script

### Step 1: Login as Grocery Cashier
- **URL**: `/login`
- **Action**: Enter username `cashier_grc` and password `password`. Click **Sign In**.
- **Expected Outcome**: Redirected to POS terminal / dashboard with active branch `BR-GRC` ("Muscat Grocery Mart").

---

### Step 2: Open the Grocery Billing Terminal
- **URL**: `/pos/terminal`
- **Expected Outcome**:
  - Page header displays **"Grocery Billing Terminal"** with a distinct green **"Grocery"** channel pill.
  - Subtitle states **"Calculated Oman VAT • Grocery Items"**.
  - Stock Location badge shows **"Stock location: Muscat Grocery Central Warehouse"**.
  - Active shift badge displays **"SHIFT #... OPEN"** with green pulsing indicator, Counter **"CNT-GRC-01 - Grocery Checkout 1"**, and Opening Float **"OMR 50.000"**.
  - Product catalog displays only grocery-sellable items (Staples, Dairy, Beverages, Snacks, Household). Liquor and permit-restricted items are excluded.

---

### Step 3: Scan Zero-Rated Grocery Basket
- **Action**: Search or barcode scan zero-rated essential food items:
  - Barcode `6291000000001` (Basmati Rice Premium 5kg @ OMR 4.500)
  - Barcode `6291000000002` (All-Purpose Wheat Flour 2kg @ OMR 0.900)
  - Barcode `6291000000005` (Fresh White Sliced Bread 400g @ OMR 0.450)
- **Expected Outcome**:
  - Line items appear in cart with a `0%` VAT badge.
  - Basket Subtotal: **OMR 5.850**, VAT: **OMR 0.000**, Total: **OMR 5.850**.

---

### Step 4: Scan Standard 5% VAT Items
- **Action**: Add standard-rated items to the current cart:
  - Barcode `6291000000013` (Pure Orange Juice 1L @ OMR 1.250)
  - Barcode `6291000000019` (Milk Chocolate Bar 100g @ OMR 0.950)
- **Expected Outcome**:
  - Zero-rated lines maintain 0% tax.
  - Standard items calculate 5% VAT: `(1.250 + 0.950) × 5% = OMR 0.110`.
  - Dynamic Oman VAT sub-box updates to **OMR 0.110**. Basket Grand Total: **OMR 8.160**.

---

### Step 5: Test Buy 3 Get 1 Free Promotion
- **Action**: Add 4 units of Sparkling Cola Can 330ml (Barcode `6291000000015` @ OMR 0.300 each).
- **Expected Outcome**:
  - The `PROMO-BUY3GET1` promotion triggers automatically.
  - 1 free unit discount is applied (**-OMR 0.300**).
  - Payable amount for the 4 cans: 3 × 0.300 = **OMR 0.900** + 5% VAT (**OMR 0.045**) = **OMR 0.945**.

---

### Step 6: Verify Liquor & Restricted Item Rejection Guard
- **Action**: Type `SKU-JW-BLK-750` or `5000267014005` (Johnnie Walker Black Label) into the terminal barcode/search input.
- **Expected Outcome**:
  - Search returns no matching grocery items.
  - Direct checkout attempt is intercepted and blocked with exception:
    `Product '...' cannot be sold on the grocery channel.`
  - Permits, quotas, and liquor restrictions are completely omitted from the grocery UI.

---

### Step 7: B2B Walk-in Customer Tax Invoice Details
- **Action**: In the cart summary section, expand **Buyer Details (Optional Tax Invoice)**:
  - Enter **Buyer Name**: `Muscat Food & Catering Services LLC`
  - Enter **Buyer VAT Registration No**: `OM119988776`
- **Expected Outcome**:
  - The buyer name and VAT ID are captured on the retail sale record (`buyer_name`, `buyer_vat_no`).

---

### Step 8: Complete Payment & Receipt Popup
- **Action**:
  - Select **Cash** as payment method.
  - Enter Tendered Amount: `OMR 15.000`.
  - Click **Complete Sale**.
- **Expected Outcome**:
  - Change due is calculated accurately in OMR.
  - Sale successfully completes and modal appears showing:
    - Receipt Number (e.g. `RS-GRC-20261129-0001`).
    - Action buttons: **Print 80mm Receipt** and **Print A4 Tax Invoice**.

---

### Step 9: View & Print Full A4 Tax Invoice
- **URL**: Click **Print A4 Tax Invoice** or navigate to `/pos/sales/{id}/invoice`.
- **Expected Outcome**:
  - A4 portrait print layout titled **TAX INVOICE**.
  - Company letterhead displaying company name, address, VAT ID, and branch name (`BR-GRC`).
  - Cashier line showing cashier's full name (`full_name`).
  - Buyer section displaying `Muscat Food & Catering Services LLC` and VAT No `OM119988776`.
  - Clean table distinguishing 0% and 5% VAT line items.
  - Amount in words displayed via `AmountInWords` in OMR.
  - Cash tendered and change returned breakdown.

---

### Step 10: Supervisor Sale Voiding & Stock Reversal
- **Action**:
  - Navigate to `/pos/sales/{id}` or use terminal void action.
  - Enter void reason: `Customer cancelled transaction at counter`.
  - Authenticate with supervisor / Super Admin credentials (`admin`).
- **Expected Outcome**:
  - Sale status changes to `VOIDED`.
  - Deduction is reversed back into `WH-GRC-MAIN` inventory via `SALES_RETAIL_VOID` stock ledger entry.
  - Associated promotion usage is marked voided.
  - Void watermark appears across the A4 invoice.

---

### Step 11: Cashier Shift Reconciliation & Closure
- **URL**: `/branch-operations/shifts`
- **Action**: Click on the active shift for `CNT-GRC-01` and click **Close Shift**:
  - Enter physical cash counted in drawer (Float + Net Cash Sales).
  - Submit shift closing report.
- **Expected Outcome**:
  - System verifies expected cash vs counted cash and records any cash variance.
  - Shift status transitions to `CLOSED`.
  - Counter `CNT-GRC-01` is released for the next session.

---

### Step 12: Admin Category Channel Configuration
- **URL**: `/master-data/category-channels` (as `admin`)
- **Expected Outcome**:
  - Matrix table displaying all product categories.
  - `Grocery Staples`, `Dairy & Eggs`, `Snacks & Confectionery`, `Non-Alcoholic Beverages`, and `Household` have the **Grocery** toggle active (green).
  - Toggling an inactive category immediately grants or removes grocery terminal visibility in real time.
  - When `ECOMMERCE_ENABLED=false`, the "Online" column is completely hidden from view.

---

## 3. Dedicated MySQL Database Smoke Test

To verify schema parity and database integrity against MySQL:

### In PowerShell (Windows):
```powershell
$env:DB_CONNECTION="mysql"
$env:DB_DATABASE="rmsc_erp"
php artisan test --filter=GrocerySchemaSmokeTest
Remove-Item Env:DB_CONNECTION
Remove-Item Env:DB_DATABASE
```

### In Bash / Linux:
```bash
DB_CONNECTION=mysql DB_DATABASE=rmsc_erp php artisan test --filter=GrocerySchemaSmokeTest
```
