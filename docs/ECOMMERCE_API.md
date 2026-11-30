# RMSC ERP - E-Commerce API Specification

The RMSC ERP E-Commerce API enables external storefronts (e-commerce websites, mobile applications, phone orders, and marketplace connectors) to synchronize products and securely submit online sales orders directly into the ERP.

---

## 1. Authentication

All requests to the E-Commerce API must be authenticated using an API key passed in the `Authorization` header as a Bearer token:

```http
Authorization: Bearer <YOUR_API_KEY>
```

- API keys are 40-character secret tokens generated from the RMSC ERP admin portal (**Harbor, Grocery & E-Commerce &rarr; Online Orders &rarr; API Keys**).
- Keys are hashed with SHA-256 before storage in `ecommerce_api_keys`. Only the prefix is visible in the ERP.
- Inactive or revoked keys return `401 Unauthorized`.

---

## 2. Base URL & Rate Limiting

- **Base URL**: `https://<erp-domain>/api/v1/ecommerce`
- **Rate Limit**: **60 requests per minute** per client/key (`throttle:60,1`). Exceeding this limit returns HTTP `429 Too Many Requests`.

---

## 3. Endpoints

### 3.1 Create Online Order
Submits a new customer online order. Prices and VAT are determined dynamically by the ERP master data and RETAIL pricing tier. Storefront-passed prices are ignored.

- **Method**: `POST`
- **Endpoint**: `/api/v1/ecommerce/orders`
- **Idempotency Rule**: If `source` and `external_ref` are provided and an order with the same combination already exists, the ERP does **not** create a duplicate; it returns the existing order with HTTP `200 OK`. Newly created orders return HTTP `201 Created`.

#### Request Headers
```http
Content-Type: application/json
Authorization: Bearer <YOUR_API_KEY>
```

#### Request Payload
```json
{
  "source": "WEB",
  "external_ref": "WOO-10829",
  "customer_name": "Salim Al-Busaidi",
  "customer_phone": "+968 9123 4567",
  "customer_email": "salim@example.om",
  "delivery_method": "DELIVERY",
  "delivery_address": "Way 2145, Villa 42, Al Ghubrah North",
  "city": "Muscat",
  "delivery_notes": "Ring bell at back gate",
  "payment_method": "PREPAID",
  "payment_status": "PAID",
  "delivery_fee": 1.500,
  "items": [
    {
      "sku_code": "GROC-BREAD-01",
      "quantity": 2
    },
    {
      "barcode": "6291002003001",
      "quantity": 1
    }
  ]
}
```

#### Field Specifications
| Field | Type | Required | Description |
|---|---|---|---|
| `source` | String | Yes | Order channel: `WEB`, `APP`, `MARKETPLACE`, `PHONE`, `WHATSAPP`. |
| `external_ref` | String | No | External storefront order ID (e.g., `WOO-10829`, `SHOP-902`). Used for idempotency. |
| `customer_name` | String | Yes | Customer full name. |
| `customer_phone` | String | Yes | Contact phone number. |
| `customer_email` | String | No | Customer email address. |
| `delivery_method` | String | Yes | `DELIVERY` or `PICKUP`. |
| `delivery_address` | String | Conditional | Required when `delivery_method` is `DELIVERY`. Optional for `PICKUP`. |
| `city` | String | No | Destination city / wilayat (e.g., `Muscat`, `Salalah`). |
| `delivery_notes` | String | No | Driver instructions or notes. |
| `payment_method` | String | Yes | `COD` (Cash on delivery), `PREPAID`, `CARD_ON_DELIVERY`. |
| `payment_status` | String | No | `PAID` (accepted for `PREPAID` orders) or `PENDING`. |
| `delivery_fee` | Decimal | No | Delivery fee in OMR (0.000 to 100.000). Taxed at 5% VAT. |
| `items` | Array | Yes | Array of ordered items (minimum 1 item). |
| `items[].sku_code` | String | Conditional | Product SKU (or `barcode` or `product_id`). |
| `items[].barcode` | String | Conditional | Product barcode. |
| `items[].quantity` | Decimal | Yes | Quantity requested (must be > 0). |

#### Success Response (`201 Created` or `200 OK`)
```json
{
  "success": true,
  "order_no": "ONL-2026-000001",
  "status": "NEW",
  "status_label": "New",
  "payment_status": "PAID",
  "source": "WEB",
  "external_ref": "WOO-10829",
  "items": [
    {
      "sku_code": "GROC-BREAD-01",
      "product_name": "Whole Wheat Bread 600g",
      "quantity": 2.0,
      "unit_price": 0.800,
      "vat_rate": 0.0,
      "vat_amount": 0.000,
      "line_total": 1.600
    },
    {
      "sku_code": "GROC-JUICE-01",
      "product_name": "Fresh Orange Juice 1L",
      "quantity": 1.0,
      "unit_price": 2.000,
      "vat_rate": 5.0,
      "vat_amount": 0.100,
      "line_total": 2.100
    }
  ],
  "totals": {
    "subtotal": 3.600,
    "delivery_fee": 1.500,
    "vat_total": 0.175,
    "grand_total": 5.275
  },
  "delivery": {
    "method": "DELIVERY",
    "address": "Way 2145, Villa 42, Al Ghubrah North",
    "city": "Muscat",
    "notes": "Ring bell at back gate"
  },
  "created_at": "2026-11-28T06:30:00.000000Z"
}
```

#### cURL Example
```bash
curl -X POST https://erp.rmsc.om/api/v1/ecommerce/orders \
  -H "Authorization: Bearer a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9t0" \
  -H "Content-Type: application/json" \
  -d '{
    "source": "WEB",
    "external_ref": "WOO-10829",
    "customer_name": "Salim Al-Busaidi",
    "customer_phone": "+968 9123 4567",
    "delivery_method": "DELIVERY",
    "delivery_address": "Way 2145, Villa 42",
    "city": "Muscat",
    "payment_method": "COD",
    "delivery_fee": 1.000,
    "items": [
      { "sku_code": "GROC-BREAD-01", "quantity": 2 }
    ]
  }'
```

---

### 3.2 Get Online Order Details & Timeline
Fetches order status, payment status, full timeline logs, and items.

- **Method**: `GET`
- **Endpoint**: `/api/v1/ecommerce/orders/{order_no}`

#### Response (`200 OK`)
```json
{
  "success": true,
  "order_no": "ONL-2026-000001",
  "status": "NEW",
  "status_label": "New",
  "payment_status": "PAID",
  "payment_method": "PREPAID",
  "source": "WEB",
  "external_ref": "WOO-10829",
  "customer": {
    "name": "Salim Al-Busaidi",
    "phone": "+968 9123 4567",
    "email": "salim@example.om"
  },
  "delivery": {
    "method": "DELIVERY",
    "address": "Way 2145, Villa 42, Al Ghubrah North",
    "city": "Muscat",
    "notes": "Ring bell at back gate"
  },
  "timeline": [
    {
      "from_status": null,
      "to_status": "NEW",
      "note": "Order placed via WEB (Ref: WOO-10829)",
      "created_at": "2026-11-28T06:30:00.000000Z"
    }
  ],
  "items": [ ... ],
  "totals": {
    "subtotal": 3.600,
    "delivery_fee": 1.500,
    "vat_total": 0.175,
    "grand_total": 5.275
  },
  "timestamps": {
    "placed_at": "2026-11-28T06:30:00.000000Z",
    "confirmed_at": null,
    "dispatched_at": null,
    "delivered_at": null,
    "cancelled_at": null
  }
}
```

#### cURL Example
```bash
curl -X GET https://erp.rmsc.om/api/v1/ecommerce/orders/ONL-2026-000001 \
  -H "Authorization: Bearer a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9t0"
```

---

### 3.3 Cancel Online Order
Cancels an order if it is in `NEW` status.

- **Method**: `POST`
- **Endpoint**: `/api/v1/ecommerce/orders/{order_no}/cancel`

#### Request Payload
```json
{
  "reason": "Customer requested cancellation before fulfillment"
}
```

#### Success Response (`200 OK`)
```json
{
  "success": true,
  "message": "Order 'ONL-2026-000001' has been cancelled.",
  "order_no": "ONL-2026-000001",
  "status": "CANCELLED",
  "status_label": "Cancelled",
  "cancelled_at": "2026-11-28T06:45:00.000000Z",
  "cancel_reason": "Customer requested cancellation before fulfillment"
}
```

#### cURL Example
```bash
curl -X POST https://erp.rmsc.om/api/v1/ecommerce/orders/ONL-2026-000001/cancel \
  -H "Authorization: Bearer a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9t0" \
  -H "Content-Type: application/json" \
  -d '{"reason": "Customer requested cancellation"}'
```

---

### 3.4 Products Catalog Feed
Lists all active, e-commerce sellable products with their current ERP retail prices, VAT rates, and total sellable available stock.

- **Method**: `GET`
- **Endpoint**: `/api/v1/ecommerce/products`
- **Query Parameters**:
  - `search`: Filter by product name, SKU, or barcode.
  - `page`: Page number (paginated at 50 products per page).

#### Success Response (`200 OK`)
```json
{
  "success": true,
  "data": [
    {
      "sku": "GROC-BREAD-01",
      "name": "Whole Wheat Bread 600g",
      "barcode": "6291001002003",
      "price": 0.800,
      "vat_rate": 0.0,
      "available_qty": 150.0
    },
    {
      "sku": "GROC-JUICE-01",
      "name": "Fresh Orange Juice 1L",
      "barcode": "6291002003001",
      "price": 2.000,
      "vat_rate": 5.0,
      "available_qty": 42.0
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 50,
    "total": 128,
    "last_page": 3
  }
}
```

#### cURL Example
```bash
curl -X GET "https://erp.rmsc.om/api/v1/ecommerce/products?search=juice&page=1" \
  -H "Authorization: Bearer a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9t0"
```

---

## 4. Error Responses

All error responses return a standardized JSON structure with appropriate HTTP status codes:

### 401 Unauthorized
```json
{
  "success": false,
  "message": "Unauthorized: Invalid or inactive API key."
}
```

### 422 Unprocessable Entity (Validation & Line-Item Stock Errors)
```json
{
  "success": false,
  "message": "Validation failed",
  "errors": {
    "delivery_address": [
      "Delivery address is required for DELIVERY orders."
    ],
    "items.0": [
      "Insufficient sellable stock for 'Fresh Orange Juice 1L' (SKU: GROC-JUICE-01). Available: 2, Requested: 10."
    ],
    "items.1": [
      "Product 'Scotch Whisky 750ml' cannot be sold on the ecommerce channel."
    ]
  }
}
```

### 404 Not Found
```json
{
  "success": false,
  "message": "Online order 'ONL-2026-999999' not found."
}
```
